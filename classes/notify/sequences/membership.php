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

namespace local_chronifycompliance\notify\sequences;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\local\activehours;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;

/**
 * Who is in which sequence. A person is in one sequence per course at a time and leaves when the reason is gone: they
 * opened the course or the activity (moved), finished the course (completed), the last step went out a week ago (end)
 * or the sequence was turned off for the course (off). Someone who reached the end does not join the same sequence again
 * for the same start. Rows stay 90 days after a person leaves, for Who moved after each step.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class membership {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_seqin';
    /** @var int Days a row stays after the person left. */
    public const KEEP_DAYS = 90;
    /** @var int Days after the last step a person leaves at the end. */
    public const END_DAYS = 7;
    /** @var string They did what the sequence asked. */
    public const MOVED = 'moved';
    /** @var string They finished the course. */
    public const COMPLETED = 'completed';
    /** @var string Every step went out and they did not move. */
    public const END = 'end';
    /** @var string Turned off for the course or the site. */
    public const OFF = 'off';

    /** @var sequence[]|null */
    private static ?array $all = null;

    /**
     * The sequences, most urgent first: a person due soon is in Due soon even when also stuck.
     *
     * @return sequence[] Keyed by key.
     */
    public static function sequences(): array {
        if (self::$all === null) {
            self::$all = [];
            foreach ([new duesoon(), new stuck(), new notstarted()] as $s) {
                self::$all[$s->get_key()] = $s;
            }
        }
        return self::$all;
    }

    /**
     * The sequences in the order screens list them: Not started, Stuck, Due soon.
     *
     * @return sequence[] Keyed by key.
     */
    public static function listed(): array {
        $all = self::sequences();
        return ['notstarted' => $all['notstarted'], 'stuck' => $all['stuck'], 'duesoon' => $all['duesoon']];
    }

    /**
     * One sequence.
     *
     * @param string $key
     * @return sequence|null
     */
    public static function get(string $key): ?sequence {
        return self::sequences()[$key] ?? null;
    }

    /**
     * Courses a sequence is on in (while it is on).
     *
     * @param sequence $s
     * @return int[]
     */
    public static function courses(sequence $s): array {
        $rule = registry::rule($s);
        return $rule->enabled ? array_values(array_map('intval', (array) ($rule->settings['courses'] ?? []))) : [];
    }

    /**
     * Turn a sequence on or off in one course.
     *
     * @param sequence $s
     * @param int $courseid
     * @param bool $on
     */
    public static function set_course(sequence $s, int $courseid, bool $on): void {
        $rule = registry::rule($s);
        $courses = array_map('intval', (array) ($rule->settings['courses'] ?? []));
        $courses = array_values(array_diff($courses, [$courseid]));
        if ($on) {
            $courses[] = $courseid;
        }
        registry::save($s, ['settings' => ['courses' => $courses] + $rule->settings]);
    }

    /**
     * Whether a sequence is on in a course (the sequence itself may still be off).
     *
     * @param sequence $s
     * @param int $courseid
     * @return bool
     */
    public static function course_on(sequence $s, int $courseid): bool {
        return in_array($courseid, array_map('intval', (array) (registry::rule($s)->settings['courses'] ?? [])), true);
    }

    /**
     * People in a sequence now.
     *
     * @param string $key
     * @param int $courseid 0 for every course.
     * @return \stdClass[]
     */
    public static function active(string $key, int $courseid = 0): array {
        global $DB;
        $params = ['seqkey' => $key, 'timestopped' => 0];
        if ($courseid) {
            $params['courseid'] = $courseid;
        }
        return $DB->get_records(self::TABLE, $params, 'timejoined, id');
    }

    /**
     * Bring membership up to date: who joins, who moves to the next step, who leaves and why.
     *
     * @param int $now
     * @return array joined, left
     */
    public static function sync(int $now): array {
        global $DB;
        $result = ['joined' => 0, 'left' => 0];
        $on = sequence::site_on();
        $rows = $DB->get_records(self::TABLE, ['timestopped' => 0]);
        $current = [];
        foreach ($rows as $row) {
            $current[$row->userid . '-' . $row->courseid] = $row;
        }
        $wanted = [];
        foreach (self::sequences() as $key => $s) {
            $courses = $on ? self::courses($s) : [];
            foreach ($s->candidates($courses, $now) as $id => $c) {
                $wanted[$id] ??= ['key' => $key] + $c;
            }
        }
        $hours = activehours::usual_hours(array_map(fn($w) => $w['userid'], $wanted));
        $steplist = [];
        $courselist = [];
        foreach (self::sequences() as $key => $s) {
            $steplist[$key] = array_values(registry::rule($s)->settings['steps']);
            $courselist[$key] = array_flip(self::courses($s));
        }
        $completed = self::completed(array_keys($current), $wanted);
        foreach ($current as $id => $row) {
            $w = $wanted[$id] ?? null;
            $s = self::get($row->seqkey);
            $steps = $steplist[$row->seqkey] ?? [];
            $reason = null;
            if (!$s || !$on || !isset($courselist[$row->seqkey][(int) $row->courseid])) {
                $reason = self::OFF;
            } else if (isset($completed[$id])) {
                $reason = self::COMPLETED;
            } else if (!$w || $w['key'] !== $row->seqkey || $w['anchor'] !== (int) $row->anchor) {
                $reason = self::MOVED;
            } else if (
                $steps && (int) $row->step >= count($steps) && $s->step_time(end($steps), $s->start(
                    $steps,
                    (int) $row->anchor,
                    (int) $row->timejoined
                )) + self::END_DAYS * DAYSECS <= $now
            ) {
                $reason = self::END;
            }
            if ($reason) {
                $DB->update_record(self::TABLE, (object) ['id' => $row->id, 'timestopped' => $now, 'reason' => $reason]);
                $result['left']++;
                unset($current[$id]);
                continue;
            }
            $hour = $hours[(int) $row->userid] ?? sequence::DEFAULT_HOUR;
            $step = $s->reached($steps, $s->start($steps, (int) $row->anchor, (int) $row->timejoined), $hour, $now);
            $facts = json_encode($w['facts']);
            if ($step !== (int) $row->step || $facts !== $row->facts) {
                $DB->update_record(self::TABLE, (object) ['id' => $row->id, 'step' => $step, 'facts' => $facts,
                    'timestep' => $step !== (int) $row->step ? $now : $row->timestep]);
            }
        }
        // Who reached the end of a sequence does not join it again for the same start.
        $ended = [];
        $recent = $DB->get_recordset_select(
            self::TABLE,
            'timestopped > 0 AND reason = :end',
            ['end' => self::END],
            '',
            'id, seqkey, userid, courseid, anchor'
        );
        foreach ($recent as $row) {
            $ended[$row->seqkey . '|' . $row->userid . '-' . $row->courseid . '|' . $row->anchor] = true;
        }
        $recent->close();
        $new = [];
        foreach ($wanted as $id => $w) {
            if (isset($current[$id]) || isset($ended[$w['key'] . '|' . $id . '|' . $w['anchor']])) {
                continue;
            }
            $s = self::get($w['key']);
            $steps = $steplist[$w['key']];
            $hour = $hours[$w['userid']] ?? sequence::DEFAULT_HOUR;
            $new[] = (object) ['seqkey' => $w['key'], 'courseid' => $w['courseid'], 'userid' => $w['userid'],
                'anchor' => $w['anchor'], 'step' => $s->reached($steps, $s->start($steps, $w['anchor'], $now), $hour, $now),
                'facts' => json_encode($w['facts']), 'timejoined' => $now, 'timestep' => $now, 'timestopped' => 0,
                'reason' => ''];
        }
        if ($new) {
            $DB->insert_records(self::TABLE, $new);
            $result['joined'] = count($new);
        }
        return $result;
    }

    /**
     * Members who finished their course.
     *
     * @param string[] $ids "userid-courseid"
     * @param array $wanted Candidates (those are not finished).
     * @return array "userid-courseid" => true
     */
    private static function completed(array $ids, array $wanted): array {
        global $DB;
        $ids = array_values(array_diff($ids, array_keys($wanted)));
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $userids = array_unique(array_map(fn($i) => (int) explode('-', $i)[0], $chunk));
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $rows = $DB->get_records_select(
                'local_chronifycompliance_progress',
                "pass = :pass AND userid {$insql} AND timecompleted > 0",
                $params + ['pass' => dataset::get_complete_pass('progress')],
                '',
                'id, userid, courseid'
            );
            foreach ($rows as $row) {
                $out[$row->userid . '-' . $row->courseid] = true;
            }
        }
        return array_intersect_key($out, array_flip($ids));
    }

    /**
     * Leave out the teachers of each course.
     *
     * @param array $candidates "userid-courseid" => candidate
     * @return array
     */
    public static function without_teachers(array $candidates): array {
        global $DB;
        if (!$candidates) {
            return [];
        }
        $teachers = $DB->get_records_select_menu(
            'local_chronifycompliance_gteacher',
            'pass = :pass',
            ['pass' => dataset::get_complete_pass('grading')],
            '',
            "id, " . $DB->sql_concat('teacherid', "'-'", 'courseid')
        );
        return array_diff_key($candidates, array_flip($teachers));
    }

    /**
     * An activity's name.
     *
     * @param int $cmid
     * @return string
     */
    public static function cm_name(int $cmid): string {
        global $DB;
        if (!$cmid) {
            return '';
        }
        static $names = [];
        if (!array_key_exists($cmid, $names)) {
            $cm = $DB->get_record('course_modules', ['id' => $cmid], 'id, course');
            $names[$cmid] = '';
            if ($cm) {
                $info = get_fast_modinfo((int) $cm->course, -1);
                $names[$cmid] = isset($info->cms[$cmid]) ? format_string($info->cms[$cmid]->name) : '';
            }
        }
        return $names[$cmid];
    }

    /**
     * Figures for the Sequences tab: people in each now, sent in 7 days, moved after a nudge and stopped at the end
     * (the last 30 days), and who moved after each step.
     *
     * @param int $now
     * @return array key => in, sent, moved, ended, reached, bystep (step => moved)
     */
    public static function stats(int $now): array {
        global $DB;
        $out = [];
        foreach (self::sequences() as $key => $s) {
            $sent = (int) $DB->get_field_sql(
                'SELECT COALESCE(SUM(sent), 0) FROM {local_chronifycompliance_nlog}
                  WHERE notification = :n AND timecreated >= :since',
                ['n' => $s->get_id(), 'since' => $now - 7 * DAYSECS]
            );
            $in = $DB->count_records(self::TABLE, ['seqkey' => $key, 'timestopped' => 0]);
            $left = $DB->get_records_select(
                self::TABLE,
                'seqkey = :k AND timestopped >= :since AND step > 0',
                ['k' => $key, 'since' => $now - 30 * DAYSECS],
                '',
                'id, step, reason'
            );
            $bystep = [];
            $moved = 0;
            $ended = 0;
            foreach ($left as $row) {
                if (in_array($row->reason, [self::MOVED, self::COMPLETED], true)) {
                    $moved++;
                    $bystep[(int) $row->step] = ($bystep[(int) $row->step] ?? 0) + 1;
                } else if ($row->reason === self::END) {
                    $ended++;
                }
            }
            $out[$key] = ['in' => $in, 'sent' => $sent, 'moved' => $moved, 'ended' => $ended,
                'reached' => $moved + $ended, 'bystep' => $bystep];
        }
        return $out;
    }

    /**
     * Who is in each sequence in one course, for the Training tab.
     *
     * @param int $courseid
     * @return array key => \stdClass[] (userid, step, timejoined)
     */
    public static function for_course(int $courseid): array {
        $out = [];
        foreach (array_keys(self::sequences()) as $key) {
            $out[$key] = self::active($key, $courseid);
        }
        return $out;
    }

    /**
     * Run every sequence: membership, then the steps that fell due, through the sender.
     *
     * @param int|null $now
     * @return array key => sent
     */
    public static function run(?int $now = null): array {
        $now ??= time();
        self::sync($now);
        $out = [];
        foreach (self::sequences() as $key => $s) {
            $out[$key] = sender::run($s, $now)['sent'];
        }
        return $out;
    }

    /**
     * Forget what the tests set.
     */
    public static function reset(): void {
        self::$all = null;
    }
}
