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

use local_chronifycompliance\data\row_dataset;

/**
 * Assignments: the latest submitted attempt of each learner in each assignment, with its due date, whether it came in
 * late, whether it waits to be graded, and when and by whom it was graded. Then one row per assignment with the
 * teacher who grades it most (or a teacher of the course). A snapshot of the submissions table, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignments extends row_dataset {
    /** @var string Submissions. */
    public const TABLE = 'local_chronifycompliance_asub';
    /** @var string Assignments. */
    public const TABLE_ITEM = 'local_chronifycompliance_aitem';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'assignments';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => ['graderid']],
            self::TABLE_ITEM => ['user' => null, 'others' => ['teacherid']],
        ];
    }

    /**
     * Read submitted latest attempts after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT s.id AS rowkey, s.assignment, s.userid, s.timemodified AS timesubmitted, a.course, a.duedate,
                       cm.id AS cmid, uf.extensionduedate, g.grade, g.timemodified AS gradetime, g.grader
                  FROM {assign_submission} s
                  JOIN {assign} a ON a.id = s.assignment
                  JOIN {modules} m ON m.name = 'assign'
                  JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = a.id
             LEFT JOIN {assign_user_flags} uf ON uf.assignment = s.assignment AND uf.userid = s.userid
             LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid
                       AND g.attemptnumber = s.attemptnumber
                 WHERE s.id > :after AND s.latest = 1 AND s.status = :submitted AND s.userid > 0
              ORDER BY s.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after, 'submitted' => 'submitted'], 0, $limit));
    }

    /**
     * Rows of a batch.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $rows = [];
        foreach ($records as $r) {
            $due = (int) $r->extensionduedate > 0 ? (int) $r->extensionduedate : (int) $r->duedate;
            $submitted = (int) $r->timesubmitted;
            $graded = $r->grade !== null && (float) $r->grade >= 0 && (int) $r->gradetime > $submitted;
            $rows[] = [
                'assignid' => (int) $r->assignment,
                'cmid' => (int) $r->cmid,
                'courseid' => (int) $r->course,
                'userid' => (int) $r->userid,
                'timesubmitted' => $submitted,
                'duedate' => $due,
                'late' => (int) ($due > 0 && $submitted > $due),
                'waiting' => (int) !$graded,
                'timegraded' => $graded ? (int) $r->gradetime : 0,
                'graderid' => $graded ? max(0, (int) $r->grader) : 0,
            ];
        }
        return [self::TABLE => $rows];
    }

    /**
     * One row per assignment, with the teacher who grades it most or else a teacher of the course.
     */
    protected function finish_pass(): void {
        global $DB;
        $pass = ['pass' => $this->pass];
        $items = $DB->get_records_sql(
            "SELECT s.assignid, MIN(s.cmid) AS cmid, MIN(s.courseid) AS courseid, a.name
               FROM {" . self::TABLE . "} s
               JOIN {assign} a ON a.id = s.assignid
              WHERE s.pass = :pass
           GROUP BY s.assignid, a.name",
            $pass
        );
        if (!$items) {
            return;
        }
        $graders = [];
        $counts = $DB->get_recordset_sql(
            "SELECT assignid, graderid, COUNT(1) AS n FROM {" . self::TABLE . "}
              WHERE pass = :pass AND graderid > 0 GROUP BY assignid, graderid",
            $pass
        );
        foreach ($counts as $c) {
            if (!isset($graders[$c->assignid]) || $c->n > $graders[$c->assignid][1]) {
                $graders[$c->assignid] = [(int) $c->graderid, (int) $c->n];
            }
        }
        $counts->close();
        $teachers = $DB->get_records_sql_menu(
            "SELECT ctx.instanceid, MIN(ra.userid)
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid AND r.archetype = :archetype
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
              WHERE ctx.instanceid IN (SELECT DISTINCT courseid FROM {" . self::TABLE . "} WHERE pass = :pass)
           GROUP BY ctx.instanceid",
            ['archetype' => 'editingteacher', 'level' => CONTEXT_COURSE] + $pass
        );
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'pass' => $this->pass,
                'assignid' => (int) $item->assignid,
                'cmid' => (int) $item->cmid,
                'courseid' => (int) $item->courseid,
                'name' => \core_text::substr((string) $item->name, 0, 1333),
                'teacherid' => $graders[$item->assignid][0] ?? (int) ($teachers[$item->courseid] ?? 0),
            ];
        }
        $DB->insert_records(self::TABLE_ITEM, $rows);
    }

    /**
     * Waiting submissions today, all of them and those older than a week.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $params = ['pass' => $this->pass, 'week' => time() - 7 * DAYSECS];
        return [
            'waiting' => $DB->count_records(self::TABLE, ['pass' => $this->pass, 'waiting' => 1]),
            'waitingweek' => $DB->count_records_select(
                self::TABLE,
                'pass = :pass AND waiting = 1 AND timesubmitted < :week',
                $params
            ),
        ];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {assign_submission}');
    }
}
