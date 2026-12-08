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

namespace local_chronifycompliance\learner;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\grading;
use local_chronifycompliance\data\datasets\overdue;
use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\local\required;
use local_chronifycompliance\report\profile_fields;
use local_chronifycompliance\report\risk_score;

/**
 * One person across every course, for the learner report: who they are, the courses they learn in and teach, where
 * they stand, and the problems from checks in their courses. Reads the plugin's own tables only, plus the person's
 * user record. Each tab adds its part through the other classes of this namespace.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class person {
    /** @var string Status: completed. */
    public const COMPLETED = 'completed';
    /** @var string Status: a required course past its due date. */
    public const OVERDUE = 'overdue';
    /** @var string Status: high risk score. */
    public const AT_RISK = 'atrisk';
    /** @var string Status: nothing done yet. */
    public const NOT_STARTED = 'notstarted';
    /** @var string Status: in progress. */
    public const IN_PROGRESS = 'inprogress';
    /** @var string Teaching status: submissions wait for a grade. */
    public const NEEDS_GRADING = 'needsgrading';
    /** @var string Teaching status: nothing waits. */
    public const UP_TO_DATE = 'uptodate';
    /** @var int Days without activity after which a reminder is suggested. */
    public const IDLE_DAYS = 14;
    /** @var int Most problems listed. */
    public const MAX_PROBLEMS = 10;

    /** @var \stdClass The user record. */
    public \stdClass $user;
    /** @var array|null Learning courses, see learning(). */
    private ?array $learning = null;
    /** @var array|null Teaching courses, see teaching(). */
    private ?array $teaching = null;

    /**
     * Constructor.
     *
     * @param int $userid
     */
    public function __construct(int $userid) {
        $this->user = \core_user::get_user($userid, '*', MUST_EXIST);
        // A program manager or teacher sees this person in their own courses only; leaders and the person's advisor
        // see every course.
        $scope = \local_chronifycompliance\local\scope::for_user();
        if (!$scope->site && !in_array((int) $userid, $scope->people, true)) {
            $this->allowed = array_flip($scope->course_ids() ?? []);
        }
    }

    /** @var array|null Course id => true for the courses the viewer may see of this person, null for all. */
    private ?array $allowed = null;

    /**
     * Keep the rows about courses the viewer may see (rows with no course, such as site badges, stay).
     *
     * @param array $rows Objects with courseid, or keyed by course id when $keyed
     * @param bool $keyed
     * @return array
     */
    public function mine(array $rows, bool $keyed = false): array {
        if ($this->allowed === null) {
            return $rows;
        }
        return array_filter($rows, function ($row, $key) use ($keyed) {
            $courseid = $keyed ? (int) $key : (int) ($row->courseid ?? 0);
            return $courseid === 0 || isset($this->allowed[$courseid]);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Who they are: account, last access and the profile fields that have a value.
     *
     * @return \stdClass suspended, timecreated, lastaccess, fields (label, value)
     */
    public function profile(): \stdClass {
        global $DB;
        $pass = dataset::get_complete_pass('people');
        $fields = [];
        $all = profile_fields::get_fields();
        $rows = $DB->get_records(people::TABLE_FIELDS, ['pass' => $pass, 'userid' => $this->user->id], 'id', 'id, field, value');
        foreach ($rows as $row) {
            if (isset($all[$row->field]) && trim((string) $row->value) !== '') {
                $fields[$row->field] = ['label' => $all[$row->field]['label'],
                    'value' => profile_fields::label_value($row->field, $row->value)];
            }
        }
        $order = array_flip(array_keys($all));
        uksort($fields, fn($a, $b) => $order[$a] <=> $order[$b]);
        return (object) [
            'suspended' => (bool) $this->user->suspended,
            'timecreated' => (int) $this->user->timecreated,
            'lastaccess' => (int) $this->user->lastaccess,
            'fields' => array_values($fields),
        ];
    }

    /**
     * Courses they learn in: every enrolment from the progress dataset, without the courses they teach.
     *
     * @return \stdClass[] Keyed by course id: courseid, fullname, category, required, progress, risk, band (LOW when the
     *     label was dismissed), reasons, parts, dismissed, finishby, nextcmid, nextmins, due, timeenrolled,
     *     timecompleted, lastactivity, status, overdue (days)
     */
    public function learning(): array {
        global $DB;
        if ($this->learning !== null) {
            return $this->learning;
        }
        $rows = $DB->get_records_sql(
            "SELECT p.courseid, p.progress, p.risk, p.reasons, p.parts, p.dismissed, p.finishby, p.nextcmid, p.nextmins,
                    p.timeenrolled, p.timecompleted, p.lastactivity, p.lastaccess,
                    c.fullname, cc.name AS category
               FROM {" . progress::TABLE . "} p
               JOIN {course} c ON c.id = p.courseid
          LEFT JOIN {course_categories} cc ON cc.id = c.category
              WHERE p.pass = :pass AND p.userid = :userid",
            ['pass' => dataset::get_complete_pass('progress'), 'userid' => $this->user->id]
        );
        $teaching = $this->teaching();
        $due = $DB->get_records_select_menu(
            overdue::TABLE,
            'pass = :pass AND userid = :userid AND kind = :kind',
            ['pass' => dataset::get_complete_pass('overdue'), 'userid' => $this->user->id, 'kind' => overdue::KIND_REQUIRED],
            '',
            'courseid, due'
        );
        $rows = $this->mine($rows, true);
        $required = required::get();
        $risk = new risk_score();
        $now = time();
        $out = [];
        foreach ($rows as $row) {
            $courseid = (int) $row->courseid;
            if (isset($teaching[$courseid])) {
                continue;
            }
            $c = (object) [
                'courseid' => $courseid,
                'fullname' => format_string($row->fullname, true, ['context' => \context_system::instance()]),
                'category' => $row->category === null ? '' : format_string(
                    $row->category,
                    true,
                    ['context' => \context_system::instance()]
                ),
                'required' => isset($required[$courseid]),
                'progress' => (int) round((float) $row->progress),
                'risk' => $row->risk === null ? null : (int) $row->risk,
                'band' => $row->risk === null ? '' : ((int) $row->dismissed ? risk_score::LOW
                    : $risk->band((int) $row->risk)),
                'reasons' => (int) $row->dismissed ? [] : array_values(array_filter(explode(',', (string) $row->reasons))),
                'parts' => (string) $row->parts,
                'dismissed' => (int) $row->dismissed === 1,
                'finishby' => (int) $row->finishby,
                'nextcmid' => (int) $row->nextcmid,
                'nextmins' => (int) $row->nextmins,
                'due' => (int) ($due[$courseid] ?? 0),
                'timeenrolled' => (int) $row->timeenrolled,
                'timecompleted' => (int) $row->timecompleted,
                'lastactivity' => max((int) $row->lastactivity, (int) $row->lastaccess),
            ];
            $c->overdue = !$c->timecompleted && $c->due && $c->due < $now ? (int) floor(($now - $c->due) / DAYSECS) : 0;
            $c->status = self::status($c, $now);
            $out[$courseid] = $c;
        }
        uasort($out, fn($a, $b) => [self::rank($a->status), $a->fullname] <=> [self::rank($b->status), $b->fullname]);
        return $this->learning = $out;
    }

    /**
     * Status of a learning course.
     *
     * @param \stdClass $c
     * @param int $now
     * @return string
     */
    public static function status(\stdClass $c, int $now): string {
        if ($c->timecompleted) {
            return self::COMPLETED;
        }
        if ($c->due && $c->due < $now) {
            return self::OVERDUE;
        }
        if ($c->band === risk_score::HIGH) {
            return self::AT_RISK;
        }
        if (!$c->progress && !$c->lastactivity) {
            return self::NOT_STARTED;
        }
        return self::IN_PROGRESS;
    }

    /**
     * Order of statuses in the table: what needs a look first.
     *
     * @param string $status
     * @return int
     */
    private static function rank(string $status): int {
        return array_search($status, [self::OVERDUE, self::AT_RISK, self::IN_PROGRESS, self::NOT_STARTED, self::COMPLETED,
            self::NEEDS_GRADING, self::UP_TO_DATE], true);
    }

    /**
     * Courses they teach (teacher or non editing teacher), from the grading dataset.
     *
     * @return \stdClass[] Keyed by course id: courseid, fullname, category, learners, waiting, oldest, lastaccess, status
     */
    public function teaching(): array {
        global $DB;
        if ($this->teaching !== null) {
            return $this->teaching;
        }
        $pass = dataset::get_complete_pass('grading');
        $rows = $DB->get_records_sql(
            "SELECT t.courseid, t.learners, t.lastaccess, c.fullname, cc.name AS category,
                    (SELECT COALESCE(SUM(w.waiting), 0) FROM {" . grading::TABLE . "} w
                      WHERE w.pass = :pass2 AND w.courseid = t.courseid) AS waiting,
                    (SELECT MIN(w.oldest) FROM {" . grading::TABLE . "} w
                      WHERE w.pass = :pass3 AND w.courseid = t.courseid AND w.oldest > 0) AS oldest
               FROM {" . grading::TABLE_TEACHER . "} t
               JOIN {course} c ON c.id = t.courseid
          LEFT JOIN {course_categories} cc ON cc.id = c.category
              WHERE t.pass = :pass AND t.teacherid = :userid",
            ['pass' => $pass, 'pass2' => $pass, 'pass3' => $pass, 'userid' => $this->user->id]
        );
        $rows = $this->mine($rows, true);
        $out = [];
        foreach ($rows as $row) {
            $waiting = (int) $row->waiting;
            $out[(int) $row->courseid] = (object) [
                'courseid' => (int) $row->courseid,
                'fullname' => format_string($row->fullname, true, ['context' => \context_system::instance()]),
                'category' => $row->category === null ? '' : format_string(
                    $row->category,
                    true,
                    ['context' => \context_system::instance()]
                ),
                'learners' => (int) $row->learners,
                'waiting' => $waiting,
                'oldest' => (int) $row->oldest,
                'lastaccess' => (int) $row->lastaccess,
                'status' => $waiting ? self::NEEDS_GRADING : self::UP_TO_DATE,
            ];
        }
        uasort($out, fn($a, $b) => [-$a->waiting, $a->fullname] <=> [-$b->waiting, $b->fullname]);
        return $this->teaching = $out;
    }

    /**
     * Open critical problems and warnings from checks in the courses they learn in or teach, most severe first.
     *
     * @return finding[]
     */
    public function problems(): array {
        global $DB;
        $courseids = array_merge(array_keys($this->learning()), array_keys($this->teaching()));
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $records = $DB->get_records_select(
            'local_chronifycompliance_finding',
            "courseid {$insql} AND status = :open AND severity >= :warning",
            $params + ['open' => finding::STATUS_OPEN, 'warning' => base_check::SEVERITY_WARNING],
            'severity DESC, timecreated DESC',
            '*',
            0,
            self::MAX_PROBLEMS
        );
        return array_values(array_map(fn($r) => finding::from_record($r), $records));
    }

    /**
     * The numbers at the top of Summary.
     *
     * @return \stdClass learning, teaching, completed, overdue, highest (risk or null), highestcourse, band (the highest
     *     risk band of open courses, '' when none), bandcount (courses in that band), bandcourse (its course when one)
     */
    public function numbers(): \stdClass {
        $learning = $this->learning();
        $highest = null;
        $highestcourse = '';
        $bands = [];
        foreach ($learning as $c) {
            if (!$c->timecompleted && $c->risk !== null && ($highest === null || $c->risk > $highest)) {
                $highest = $c->risk;
                $highestcourse = $c->fullname;
            }
            if (!$c->timecompleted && $c->band !== '') {
                $bands[$c->band][] = $c->fullname;
            }
        }
        $band = '';
        foreach ([risk_score::HIGH, risk_score::MEDIUM, risk_score::LOW] as $b) {
            if (isset($bands[$b])) {
                $band = $b;
                break;
            }
        }
        return (object) [
            'learning' => count($learning),
            'teaching' => count($this->teaching()),
            'completed' => count(array_filter($learning, fn($c) => $c->status === self::COMPLETED)),
            'overdue' => count(array_filter($learning, fn($c) => $c->status === self::OVERDUE)),
            'highest' => $highest,
            'highestcourse' => $highestcourse,
            'band' => $band,
            'bandcount' => $band === '' ? 0 : count($bands[$band]),
            'bandcourse' => $band !== '' && count($bands[$band]) === 1 ? $bands[$band][0] : '',
        ];
    }

    /**
     * The headline: how many courses they completed, and overdue required training.
     *
     * @return string
     */
    public function headline(): string {
        $component = 'local_chronifycompliance';
        $n = $this->numbers();
        $a = (object) ['name' => fullname($this->user), 'done' => $n->completed, 'total' => $n->learning,
            'overdue' => $n->overdue, 'teaching' => $n->teaching];
        if (!$n->learning) {
            $key = $n->teaching === 1 ? 'learnerreport:headline:teacheronlyone' : 'learnerreport:headline:teacheronly';
            return get_string($n->teaching ? $key : 'learnerreport:headline:none', $component, $a);
        }
        $text = get_string('learnerreport:headline', $component, $a);
        if ($n->overdue) {
            $text .= ' ' . get_string(
                $n->overdue === 1 ? 'learnerreport:headline:overdueone' : 'learnerreport:headline:overdue',
                $component,
                $a
            );
        }
        return $text;
    }

    /**
     * The course that most needs a look: an overdue one, else the highest risk not completed, else none.
     *
     * @return \stdClass|null
     */
    public function focus(): ?\stdClass {
        $open = array_filter($this->learning(), fn($c) => !$c->timecompleted);
        if (!$open) {
            return null;
        }
        usort($open, fn($a, $b) => [-$a->overdue, -(int) $a->risk] <=> [-$b->overdue, -(int) $b->risk]);
        $first = reset($open);
        return $first->overdue || $first->band !== risk_score::LOW ? $first : null;
    }

    /**
     * Where they stand, in one or two sentences.
     *
     * @return string
     */
    public function standing(): string {
        $component = 'local_chronifycompliance';
        $learning = $this->learning();
        if (!$learning) {
            return get_string('learnerreport:stand:nolearning', $component);
        }
        $focus = $this->focus();
        if (!$focus) {
            $open = array_filter($learning, fn($c) => !$c->timecompleted);
            return get_string($open ? 'learnerreport:stand:ontrack' : 'learnerreport:stand:alldone', $component);
        }
        $others = array_filter($learning, fn($c) => $c->courseid !== $focus->courseid && in_array(
            $c->status,
            [self::OVERDUE, self::AT_RISK],
            true
        ));
        $a = (object) ['course' => $focus->fullname, 'days' => $focus->overdue, 'progress' => $focus->progress,
            'others' => count($others)];
        $key = $focus->overdue ? ($focus->required ? 'learnerreport:stand:overduerequired' : 'learnerreport:stand:overdue')
            : 'learnerreport:stand:atrisk';
        return get_string($key, $component, $a) . ' ' . get_string($others ? 'learnerreport:stand:others'
            : 'learnerreport:stand:restfine', $component, $a);
    }

    /**
     * What would help with the course that most needs a look, with its time and pace.
     *
     * @return string Empty when nothing needs doing.
     */
    public function help(): string {
        $component = 'local_chronifycompliance';
        $focus = $this->focus();
        if (!$focus) {
            return get_string('learnerreport:help:nothing', $component);
        }
        $time = time_data::course((int) $this->user->id, $focus->courseid);
        $a = (object) ['course' => $focus->fullname, 'progress' => $focus->progress,
            'time' => \local_chronifycompliance\report\base_report::active_time($time->seconds ?? 0, $time->est),
            'days' => $focus->lastactivity ? (int) floor((time() - $focus->lastactivity) / DAYSECS) : 0];
        if ($time->pace === \local_chronifycompliance\data\datasets\usertime::PACE_SLOW) {
            return get_string('learnerreport:help:slow', $component, $a);
        }
        if (!$focus->progress && !$focus->lastactivity) {
            return get_string('learnerreport:help:notstarted', $component, $a);
        }
        if ($a->days >= self::IDLE_DAYS) {
            return get_string('learnerreport:help:idle', $component, $a);
        }
        return get_string('learnerreport:help:keepgoing', $component, $a);
    }
}
