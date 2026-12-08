<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_chronifycompliance\content;

use local_chronifycompliance\course\summary;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\cmtime;
use local_chronifycompliance\data\datasets\quizzes;
use local_chronifycompliance\fix\label_dismiss;

/**
 * Content findings of a course, worst first: dead ends, content that will cause trouble, questions to review,
 * content most skip and slow activities. Worked out by the nightly task note_content from the plugin's own tables
 * (drop off points, module views, time per activity, quiz questions, course changes, check findings) and kept in the
 * content table, which holds no user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finder {
    /** @var string Table of findings. */
    public const TABLE = 'local_chronifycompliance_content';
    /** @var string Learners cannot get past an activity whose completion has a problem. */
    public const DEADEND = 'deadend';
    /** @var string More learners leave the course at an activity than before. */
    public const TROUBLE = 'trouble';
    /** @var string A quiz question most get wrong, or that does not separate strong from weak learners. */
    public const QUESTION = 'question';
    /** @var string Most learners who reach an activity do not open it. */
    public const SKIPPED = 'skipped';
    /** @var string An activity takes far longer than the ones around it. */
    public const SLOW = 'slow';
    /** @var string[] Kinds, worst first. */
    public const KINDS = [self::DEADEND, self::TROUBLE, self::QUESTION, self::SKIPPED, self::SLOW];
    /** @var int Learners a share needs before it counts. */
    public const MIN_LEARNERS = 10;
    /** @var int Days in the recent window (after the 7 days a learner needs to count as gone). */
    public const RECENT_DAYS = 14;
    /** @var int Days in the window before it. */
    public const BEFORE_DAYS = 28;
    /** @var int Days without activity after which a learner who stopped counts as gone. */
    public const GONE_DAYS = 7;
    /** @var int Percent points the leave rate must rise. */
    public const RISE = 10;
    /** @var int Percent who leave before it counts as trouble. */
    public const LEAVE = 20;
    /** @var int Percent of learners who reach an activity and do not open it. */
    public const SKIP = 50;
    /** @var float Times the neighbours' median for a slow activity. */
    public const SLOW_TIMES = 3.0;
    /** @var int Percent wrong for a question most get wrong. */
    public const WRONG = 80;
    /** @var int Separation (times 100) under which a question tells little. */
    public const SEPARATES = 10;

    /**
     * Work out the findings of a course and keep them in place of the old ones.
     *
     * @param \stdClass $course
     * @param int|null $now
     * @return int Findings kept.
     */
    public static function note(\stdClass $course, ?int $now = null): int {
        global $DB;
        $now ??= time();
        $id = (int) $course->id;
        $rows = array_merge(
            self::deadends($course, $now),
            self::trouble($course, $now),
            self::questions($id),
            self::skipped($course),
            self::slow($course)
        );
        // A finding seen before keeps the time it was first found, for the timeline and notifications.
        $seen = [];
        foreach ($DB->get_records(self::TABLE, ['courseid' => $id], '', 'id, kind, itemid, timecreated') as $old) {
            $seen[self::key($old->kind, (int) $old->itemid)] = (int) $old->timecreated;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['courseid' => $id]);
        foreach ($rows as $row) {
            $row['courseid'] = $id;
            $row['timecreated'] = $seen[self::key($row['kind'], (int) $row['itemid'])] ?? $now;
            $row['facts'] = json_encode($row['facts'] ?? []);
            $DB->insert_record(self::TABLE, $row);
        }
        $transaction->allow_commit();
        self::recheck_dismissals($id, $rows, $now);
        return count($rows);
    }

    /**
     * The key of a finding for dismissals: the course module (or question) and its kind.
     *
     * @param string $kind
     * @param int $itemid
     * @return int
     */
    public static function key(string $kind, int $itemid): int {
        return $itemid * 10 + (int) array_search($kind, self::KINDS, true);
    }

    /**
     * A dismissed finding comes back when its number gets worse.
     *
     * @param int $courseid
     * @param array[] $rows The findings just kept.
     * @param int $now
     */
    private static function recheck_dismissals(int $courseid, array $rows, int $now): void {
        global $DB;
        $current = [];
        foreach ($rows as $row) {
            $current[self::key($row['kind'], (int) $row['itemid'])] = (float) $row['value'];
        }
        $open = $DB->get_records(label_dismiss::TABLE, ['kind' => label_dismiss::KIND_CONTENT, 'courseid' => $courseid,
            'timeended' => 0]);
        foreach ($open as $d) {
            [, $value] = array_pad(explode(',', (string) $d->reasons), 2, '0');
            if (isset($current[(int) $d->itemid]) && self::worse($current[(int) $d->itemid], (float) $value, (int) $d->itemid)) {
                $DB->set_field(label_dismiss::TABLE, 'timeended', $now, ['id' => $d->id]);
            }
        }
    }

    /**
     * Whether a finding's number got worse than when it was dismissed (a lower separation is worse; else higher).
     *
     * @param float $now
     * @param float $then
     * @param int $key
     * @return bool
     */
    private static function worse(float $now, float $then, int $key): bool {
        $kind = self::KINDS[$key % 10] ?? '';
        if ($kind === self::QUESTION && $then < 1) {
            // A separation: lower is worse.
            return $now < $then - 0.05;
        }
        return $now > $then * 1.1 + 1;
    }

    /**
     * Dead ends: learners stopped before an activity whose completion has an open problem from the checks.
     *
     * @param \stdClass $course
     * @param int $now
     * @return array[]
     */
    private static function deadends(\stdClass $course, int $now): array {
        $stuck = summary::stuck((int) $course->id, $now)['steps'];
        if (!$stuck) {
            return [];
        }
        $bycm = [];
        foreach (\local_chronifycompliance\local\finding_store::get_course_findings((int) $course->id) as $finding) {
            if ($finding->cmid && !isset($bycm[(int) $finding->cmid])) {
                $bycm[(int) $finding->cmid] = $finding;
            }
        }
        $out = [];
        foreach ($stuck as $step) {
            $finding = $bycm[$step['cmid']] ?? null;
            if (!$finding) {
                continue;
            }
            $out[] = ['kind' => self::DEADEND, 'cmid' => $step['cmid'], 'itemid' => $step['cmid'], 'name' => $step['name'],
                'value' => $step['count'], 'base' => 0, 'learners' => $step['count'],
                'facts' => ['finding' => (int) $finding->id, 'problem' => $finding->get_message()]];
        }
        return $out;
    }

    /**
     * Content that will cause trouble: more learners who reach an activity leave the course there than before, the
     * last 14 days against the 28 days before, or after a change to the activity against before it.
     *
     * @param \stdClass $course
     * @param int $now
     * @return array[]
     */
    private static function trouble(\stdClass $course, int $now): array {
        global $DB;
        $id = (int) $course->id;
        $pass = dataset::get_complete_pass('dropoff');
        $steps = $DB->get_records(
            'local_chronifycompliance_dropstep',
            ['pass' => $pass, 'courseid' => $id],
            'position',
            'position, cmid, name'
        );
        if (!$steps) {
            return [];
        }
        $gone = $now - self::GONE_DAYS * DAYSECS;
        $earliest = $gone - (self::RECENT_DAYS + self::BEFORE_DAYS) * DAYSECS;
        $changes = $DB->get_records_select(
            'local_chronifycompliance_cchange',
            "courseid = :courseid AND target = 'module' AND action = 'updated' AND timecreated >= :from",
            ['courseid' => $id, 'from' => $earliest],
            'timecreated DESC',
            'id, cmid, userid, timecreated'
        );
        $changed = [];
        foreach ($changes as $c) {
            $changed[(int) $c->cmid] ??= $c;
        }
        // When each learner first reached each activity, and where they stopped.
        $first = $DB->get_recordset_sql(
            "SELECT m.id, m.userid, m.cmid, m.timefirst, d.furthest, d.lastseen
               FROM {local_chronifycompliance_modview} m
               JOIN {local_chronifycompliance_dropuser} d ON d.pass = :pass AND d.courseid = m.courseid AND d.userid = m.userid
              WHERE m.courseid = :courseid AND m.timefirst >= :from AND m.timefirst < :gone AND d.furthest < d.steps",
            ['pass' => $pass, 'courseid' => $id, 'from' => $earliest, 'gone' => $gone]
        );
        $position = [];
        foreach ($steps as $step) {
            $position[(int) $step->cmid] = (int) $step->position;
        }
        $counts = [];
        foreach ($first as $r) {
            $cmid = (int) $r->cmid;
            if (!isset($position[$cmid])) {
                continue;
            }
            $split = isset($changed[$cmid]) ? (int) $changed[$cmid]->timecreated : $gone - self::RECENT_DAYS * DAYSECS;
            $side = (int) $r->timefirst >= $split ? 'recent' : 'before';
            $left = (int) $r->furthest === $position[$cmid] && (int) $r->lastseen < $gone;
            $counts[$cmid][$side]['reached'] = ($counts[$cmid][$side]['reached'] ?? 0) + 1;
            $counts[$cmid][$side]['left'] = ($counts[$cmid][$side]['left'] ?? 0) + ($left ? 1 : 0);
        }
        $first->close();
        $out = [];
        foreach ($steps as $step) {
            $cmid = (int) $step->cmid;
            $recent = $counts[$cmid]['recent'] ?? ['reached' => 0, 'left' => 0];
            $before = $counts[$cmid]['before'] ?? ['reached' => 0, 'left' => 0];
            if ($recent['reached'] < self::MIN_LEARNERS || $before['reached'] < self::MIN_LEARNERS) {
                continue;
            }
            $rate = (int) round($recent['left'] / $recent['reached'] * 100);
            $then = (int) round($before['left'] / $before['reached'] * 100);
            if ($rate < self::LEAVE || $rate < $then + self::RISE) {
                continue;
            }
            $facts = ['then' => $then];
            if (isset($changed[$cmid])) {
                $facts += ['changed' => (int) $changed[$cmid]->timecreated, 'by' => (int) $changed[$cmid]->userid];
            }
            $out[] = ['kind' => self::TROUBLE, 'cmid' => $cmid, 'itemid' => $cmid, 'name' => (string) $step->name,
                'value' => $rate, 'base' => $then, 'learners' => $recent['left'], 'facts' => $facts];
        }
        return $out;
    }

    /**
     * Questions to review: most get them wrong, stronger learners get them wrong more often, or they do not separate.
     *
     * @param int $courseid
     * @return array[]
     */
    private static function questions(int $courseid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT q.id, q.questionid, q.name, q.attempts, q.correct, q.discrim, i.name AS quiz, i.cmid
               FROM {" . quizzes::TABLE_QUESTION . "} q
               JOIN {" . quizzes::TABLE_ITEM . "} i ON i.pass = q.pass AND i.quizid = q.quizid
              WHERE q.pass = :pass AND q.courseid = :courseid AND q.attempts >= :min",
            ['pass' => dataset::get_complete_pass('quizzes'), 'courseid' => $courseid, 'min' => quizzes::MIN_JUDGED]
        );
        $out = [];
        foreach ($rows as $row) {
            $wrong = 100 - (int) round((int) $row->correct / max(1, (int) $row->attempts) * 100);
            $discrim = $row->discrim === null ? null : (int) $row->discrim;
            if ($wrong >= self::WRONG) {
                $type = 'wrong';
                $value = $wrong;
            } else if ($discrim !== null && $discrim < 0) {
                $type = 'reversed';
                $value = $discrim / 100;
            } else if ($discrim !== null && $discrim < self::SEPARATES) {
                $type = 'flat';
                $value = $discrim / 100;
            } else {
                continue;
            }
            $out[] = ['kind' => self::QUESTION, 'cmid' => (int) $row->cmid, 'itemid' => (int) $row->questionid,
                'name' => (string) $row->name, 'value' => $value, 'base' => $wrong, 'learners' => 0,
                'facts' => ['type' => $type, 'quiz' => (string) $row->quiz]];
        }
        $order = ['wrong' => 0, 'reversed' => 1, 'flat' => 2];
        usort($out, fn($a, $b) => [$order[$a['facts']['type']], -$a['base']] <=> [$order[$b['facts']['type']], -$b['base']]);
        return $out;
    }

    /**
     * Content most skip: activities not needed for completion that most learners who reached them never opened.
     * Reached: the learner opened this activity or one after it in course order.
     *
     * @param \stdClass $course
     * @return array[]
     */
    private static function skipped(\stdClass $course): array {
        global $DB;
        $modinfo = get_fast_modinfo($course);
        $order = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->modname !== 'label' && !$cm->deletioninprogress) {
                $order[(int) $cm->id] = count($order);
            }
        }
        if (!$order) {
            return [];
        }
        $furthest = [];
        $viewers = [];
        $views = $DB->get_recordset('local_chronifycompliance_modview', ['courseid' => $course->id], '', 'id, userid, cmid');
        foreach ($views as $v) {
            $cmid = (int) $v->cmid;
            if (!isset($order[$cmid])) {
                continue;
            }
            $viewers[$cmid] = ($viewers[$cmid] ?? 0) + 1;
            $furthest[(int) $v->userid] = max($furthest[(int) $v->userid] ?? -1, $order[$cmid]);
        }
        $views->close();
        // Learners whose furthest activity is at each place, then how many reached each place or beyond.
        $at = array_count_values($furthest);
        $reached = [];
        $sum = 0;
        for ($i = count($order) - 1; $i >= 0; $i--) {
            $sum += $at[$i] ?? 0;
            $reached[$i] = $sum;
        }
        $required = self::required_cmids($course);
        $out = [];
        foreach ($order as $cmid => $i) {
            $cm = $modinfo->cms[$cmid];
            if (isset($required[$cmid]) || $reached[$i] < self::MIN_LEARNERS) {
                continue;
            }
            $skip = (int) round((1 - ($viewers[$cmid] ?? 0) / $reached[$i]) * 100);
            if ($skip < self::SKIP) {
                continue;
            }
            $out[] = ['kind' => self::SKIPPED, 'cmid' => $cmid, 'itemid' => $cmid, 'name' => $cm->get_name(),
                'value' => $skip, 'base' => $reached[$i], 'learners' => 0,
                'facts' => ['modname' => $cm->modname, 'opened' => 100 - $skip]];
        }
        usort($out, fn($a, $b) => $b['value'] <=> $a['value']);
        return $out;
    }

    /**
     * Activities the course completion needs: those in its activity criteria, else every activity with completion.
     *
     * @param \stdClass $course
     * @return array Course module id => true
     */
    private static function required_cmids(\stdClass $course): array {
        global $DB;
        $criteria = $DB->get_fieldset_select(
            'course_completion_criteria',
            'moduleinstance',
            'course = :course AND criteriatype = :type',
            ['course' => $course->id, 'type' => COMPLETION_CRITERIA_TYPE_ACTIVITY]
        );
        if ($criteria) {
            return array_fill_keys(array_map('intval', $criteria), true);
        }
        $out = [];
        foreach (get_fast_modinfo($course)->get_cms() as $cm) {
            if ($cm->completion != COMPLETION_TRACKING_NONE) {
                $out[(int) $cm->id] = true;
            }
        }
        return $out;
    }

    /**
     * Slow activities: the median time is over three times the median of the activities before and after it.
     *
     * @param \stdClass $course
     * @return array[]
     */
    private static function slow(\stdClass $course): array {
        global $DB;
        $times = $DB->get_records_menu(cmtime::TABLE, ['pass' => dataset::get_complete_pass('cmtime'),
            'courseid' => $course->id], '', 'cmid, median');
        $modinfo = get_fast_modinfo($course);
        $list = [];
        foreach ($modinfo->get_cms() as $cm) {
            if (!empty($times[$cm->id])) {
                $list[] = [(int) $cm->id, (int) $times[$cm->id], $cm->get_name()];
            }
        }
        $out = [];
        foreach ($list as $i => [$cmid, $median, $name]) {
            $around = array_filter([$list[$i - 1][1] ?? null, $list[$i + 1][1] ?? null]);
            if (!$around) {
                continue;
            }
            $neighbours = array_sum($around) / count($around);
            if ($neighbours <= 0 || $median < self::SLOW_TIMES * $neighbours) {
                continue;
            }
            $out[] = ['kind' => self::SLOW, 'cmid' => $cmid, 'itemid' => $cmid, 'name' => $name,
                'value' => round($median / $neighbours, 1), 'base' => (int) round($neighbours), 'learners' => 0,
                'facts' => ['median' => $median]];
        }
        usort($out, fn($a, $b) => $b['value'] <=> $a['value']);
        return $out;
    }
}
