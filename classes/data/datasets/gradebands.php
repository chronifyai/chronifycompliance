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
 * Grade bands: every final course grade as a letter from the course's grade letters (A to F), with its percent and
 * whether it met the grade to pass, and every learner who withdrew (enrolment ended or suspended before completion)
 * without a final grade. A snapshot read course by course. No user ids: one row per grade.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradebands extends row_dataset {
    /** @var string Grades and withdrawals. */
    public const TABLE = 'local_chronifycompliance_gband';
    /** @var string[] Bands, in order; W is withdrawn. */
    public const BANDS = ['A', 'B', 'C', 'D', 'F', 'W'];
    /** @var string Withdrawn. */
    public const WITHDRAWN = 'W';
    /** @var array Default letters when a letter of the course is not A to F: lowest percent => band. */
    private const DEFAULT_LETTERS = [90 => 'A', 80 => 'B', 70 => 'C', 60 => 'D', 0 => 'F'];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'gradebands';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [self::TABLE => ['user' => null, 'others' => []]];
    }

    /**
     * A few courses at a time.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 20;
    }

    /**
     * Read courses after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_select(
            'course',
            'id > :after AND id <> :site',
            ['after' => $after, 'site' => SITEID],
            'id',
            'id AS rowkey, id',
            0,
            $limit
        ));
    }

    /**
     * Band of a percent with the letters of a course.
     *
     * @param float $percent
     * @param array $letters Lowest percent => letter, highest first, as grade_get_letters() gives them.
     * @return string A to F.
     */
    public static function band(float $percent, array $letters): string {
        foreach ($letters as $boundary => $letter) {
            if ($percent >= (float) $boundary - 0.00001) {
                $first = \core_text::strtoupper(\core_text::substr(trim((string) $letter), 0, 1));
                if (in_array($first, ['A', 'B', 'C', 'D', 'F'], true)) {
                    return $first;
                }
                if ($first === 'E') {
                    return 'F';
                }
                break;
            }
        }
        foreach (self::DEFAULT_LETTERS as $boundary => $band) {
            if ($percent >= $boundary) {
                return $band;
            }
        }
        return 'F';
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $courseids = array_map(fn($r) => (int) $r->id, $records);
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = [];
        $graded = [];
        $letters = [];
        $rs = $DB->get_recordset_sql(
            "SELECT gg.id, gi.courseid, gg.userid, gg.finalgrade, gi.grademin, gi.grademax, gi.gradepass,
                    COALESCE(gg.timemodified, gg.timecreated, 0) AS timemodified
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid AND gi.itemtype = :course
               JOIN {user} u ON u.id = gg.userid AND u.deleted = 0
              WHERE gi.courseid {$insql} AND gg.finalgrade IS NOT NULL",
            $params + ['course' => 'course']
        );
        foreach ($rs as $r) {
            $range = (float) $r->grademax - (float) $r->grademin;
            if ($range <= 0) {
                continue;
            }
            $courseid = (int) $r->courseid;
            $letters[$courseid] ??= grade_get_letters(\context_course::instance($courseid));
            $percent = max(0, min(100, ((float) $r->finalgrade - (float) $r->grademin) / $range * 100));
            $pass = (float) $r->gradepass > 0
                ? ((float) $r->gradepass - (float) $r->grademin) / $range * 100 : grades::DEFAULT_PASS;
            $rows[] = ['courseid' => $courseid, 'band' => self::band($percent, $letters[$courseid]),
                'percent' => round($percent, 2), 'passed' => (int) (round($percent, 2) >= round($pass, 2)),
                'timemodified' => (int) $r->timemodified];
            $graded[$courseid . '-' . $r->userid] = true;
        }
        $rs->close();

        // Learners whose enrolment ended or was suspended before they completed, without a final grade.
        $rs = $DB->get_recordset_sql(
            "SELECT e.courseid, ue.userid,
                    MAX(CASE WHEN ue.status = 1 THEN ue.timemodified ELSE ue.timeend END) AS timeleft
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
               JOIN {user} u ON u.id = ue.userid AND u.deleted = 0
               JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = :level
               JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = ue.userid
               JOIN {role} r ON r.id = ra.roleid AND r.archetype = :archetype
          LEFT JOIN {course_completions} cc ON cc.course = e.courseid AND cc.userid = ue.userid AND cc.timecompleted > 0
              WHERE e.courseid {$insql} AND (ue.status = 1 OR (ue.timeend > 0 AND ue.timeend < :now)) AND cc.id IS NULL
                AND NOT EXISTS (SELECT 1 FROM {user_enrolments} ue2 JOIN {enrol} e2 ON e2.id = ue2.enrolid
                                 WHERE e2.courseid = e.courseid AND ue2.userid = ue.userid AND ue2.status = 0
                                   AND e2.status = 0 AND (ue2.timeend = 0 OR ue2.timeend >= :now2))
           GROUP BY e.courseid, ue.userid",
            $params + ['level' => CONTEXT_COURSE, 'archetype' => 'student', 'now' => time(), 'now2' => time()]
        );
        foreach ($rs as $r) {
            if (!isset($graded[$r->courseid . '-' . $r->userid])) {
                $rows[] = ['courseid' => (int) $r->courseid, 'band' => self::WITHDRAWN, 'percent' => 0, 'passed' => 0,
                    'timemodified' => (int) $r->timeleft];
            }
        }
        $rs->close();
        return [self::TABLE => $rows];
    }

    /**
     * Grades, and grades in D, F or withdrawn, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        return [
            'grades' => $DB->count_records(self::TABLE, ['pass' => $this->pass]),
            'low' => $DB->count_records_select(self::TABLE, "pass = :pass AND band IN ('D', 'F', 'W')", ['pass' => $this->pass]),
        ];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {course}');
    }
}
