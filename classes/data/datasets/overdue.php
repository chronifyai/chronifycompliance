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

namespace local_chronifycompliance\data\datasets;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\row_dataset;
use local_chronifycompliance\local\required;

/**
 * Overdue training: for each required course (set on the Required training page), every person enrolled in it or in
 * its cohort, when it is due, whether and when they finished, and how far they got. Then the renewals in
 * Certifications that have lapsed or lapse within 14 days. A snapshot read course by course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overdue extends row_dataset {
    /** @var string People and their required courses. */
    public const TABLE = 'local_chronifycompliance_odue';
    /** @var string Kind: a required course. */
    public const KIND_REQUIRED = 'required';
    /** @var string Kind: a renewal from Certifications. */
    public const KIND_RENEWAL = 'renewal';
    /** @var int Days ahead a renewal is read. */
    public const SOON_DAYS = 14;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'overdue';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [self::TABLE => ['user' => 'userid', 'others' => []]];
    }

    /**
     * One course at a time: a course can have many people.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 1;
    }

    /**
     * Read required courses after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $ids = array_values(array_filter(array_keys(required::get()), fn($id) => $id > $after));
        if (!$ids) {
            return [];
        }
        sort($ids);
        [$insql, $params] = $DB->get_in_or_equal(array_slice($ids, 0, $limit), SQL_PARAMS_NAMED);
        return array_values($DB->get_records_select('course', "id {$insql}", $params, 'id', 'id AS rowkey, id, fullname'));
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $rules = required::get();
        $rows = [];
        foreach ($records as $course) {
            $courseid = (int) $course->id;
            $rule = $rules[$courseid] ?? null;
            if (!$rule) {
                continue;
            }
            $teachers = array_flip(grading::teachers([$courseid])[$courseid] ?? []);

            // People enrolled, from their first active enrolment.
            $people = $DB->get_records_sql_menu(
                "SELECT ue.userid, MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
                   JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
                  WHERE e.courseid = :course AND ue.status = 0
               GROUP BY ue.userid",
                ['course' => $courseid]
            );
            // Members of the cohort who must take it, from when they joined.
            if ($rule['cohortid']) {
                $members = $DB->get_records_sql_menu(
                    "SELECT cm.userid, cm.timeadded FROM {cohort_members} cm
                       JOIN {user} u ON u.id = cm.userid AND u.deleted = 0 AND u.suspended = 0
                      WHERE cm.cohortid = :cohort",
                    ['cohort' => $rule['cohortid']]
                );
                foreach ($members as $userid => $time) {
                    $people[$userid] ??= $time;
                }
            }
            $people = array_diff_key($people, $teachers);
            if (!$people) {
                continue;
            }

            $done = $DB->get_records_select_menu(
                'course_completions',
                'course = :course AND timecompleted > 0',
                ['course' => $courseid],
                '',
                'userid, timecompleted'
            );
            $tracked = $DB->count_records_select(
                'course_modules',
                'course = :course AND completion > 0 AND deletioninprogress = 0',
                ['course' => $courseid]
            );
            $activities = $tracked ? $DB->get_records_sql_menu(
                "SELECT cmc.userid, COUNT(1)
                   FROM {course_modules_completion} cmc
                   JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid AND cm.completion > 0 AND cm.deletioninprogress = 0
                  WHERE cm.course = :course AND cmc.completionstate IN (1, 2)
               GROUP BY cmc.userid",
                ['course' => $courseid]
            ) : [];
            $access = $DB->get_records_select_menu(
                'user_lastaccess',
                'courseid = :course',
                ['course' => $courseid],
                '',
                'userid, timeaccess'
            );
            $name = \core_text::substr((string) $course->fullname, 0, 1333);
            foreach ($people as $userid => $start) {
                $completed = (int) ($done[$userid] ?? 0);
                $progress = $completed ? 100 : ($tracked ? (int) floor(100 * ($activities[$userid] ?? 0) / $tracked) : 0);
                $rows[] = ['courseid' => $courseid, 'userid' => (int) $userid, 'kind' => self::KIND_REQUIRED, 'name' => $name,
                    'due' => required::due($rule, (int) $start), 'timecompleted' => $completed, 'progress' => min(100, $progress),
                    'lastaccess' => (int) ($access[$userid] ?? 0)];
            }
        }
        return [self::TABLE => $rows];
    }

    /**
     * Add the renewals that lapsed or lapse soon, from the last complete pass of Certifications.
     */
    protected function finish_pass(): void {
        global $DB;
        $certpass = dataset::get_complete_pass('certifications');
        if (!$certpass) {
            return;
        }
        $rs = $DB->get_recordset_select(
            certifications::TABLE,
            'pass = :pass AND expires > 0 AND expires <= :soon',
            ['pass' => $certpass, 'soon' => time() + self::SOON_DAYS * DAYSECS],
            '',
            'id, courseid, userid, name, timecompleted, expires'
        );
        $rows = [];
        foreach ($rs as $r) {
            $rows[] = ['pass' => $this->pass, 'courseid' => (int) $r->courseid, 'userid' => (int) $r->userid,
                'kind' => self::KIND_RENEWAL, 'name' => $r->name, 'due' => (int) $r->expires,
                'timecompleted' => (int) $r->timecompleted, 'progress' => -1, 'lastaccess' => 0];
            if (count($rows) >= 1000) {
                $DB->insert_records(self::TABLE, $rows);
                $rows = [];
            }
        }
        $rs->close();
        $DB->insert_records(self::TABLE, $rows);
    }

    /**
     * Condition for a row that is overdue today.
     *
     * @param string $alias
     * @param int $now
     * @return string
     */
    public static function overdue_sql(string $alias, int $now): string {
        return "({$alias}.due < {$now} AND ({$alias}.kind = '" . self::KIND_RENEWAL . "' OR {$alias}.timecompleted = 0))";
    }

    /**
     * People overdue today, for the change since last week.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        return ['overdue' => $DB->count_records_sql(
            "SELECT COUNT(DISTINCT o.userid) FROM {" . self::TABLE . "} o
              WHERE o.pass = :pass AND " . self::overdue_sql('o', time()),
            ['pass' => $this->pass]
        )];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        $ids = array_keys(required::get());
        return $ids ? max($ids) : 0;
    }
}
