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
 * Attendance: past sessions of the Attendance activity (mod_attendance) with whether attendance was taken, and how
 * each learner was marked in each session: present, late, excused or absent. Read only when the activity is installed.
 * A snapshot read course by course. Remarks are never copied.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attendance extends row_dataset {
    /** @var string Past sessions. */
    public const TABLE_SESSION = 'local_chronifycompliance_attsess';
    /** @var string Marks of learners. */
    public const TABLE = 'local_chronifycompliance_attlog';
    /** @var string Learners of each course with a mark. */
    public const TABLE_USER = 'local_chronifycompliance_attuser';
    /** @var int Attendance rate below which a learner shows as low, percent. */
    public const DEFAULT_THRESHOLD = 80;
    /** @var string Kind: present. */
    public const PRESENT = 'present';
    /** @var string Kind: late. */
    public const LATE = 'late';
    /** @var string Kind: excused. */
    public const EXCUSED = 'excused';
    /** @var string Kind: absent. */
    public const ABSENT = 'absent';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'attendance';
    }

    /**
     * Whether the Attendance activity is installed.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        global $DB;
        $dbman = $DB->get_manager();
        foreach (['attendance', 'attendance_sessions', 'attendance_log', 'attendance_statuses'] as $table) {
            if (!$dbman->table_exists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Rate below which a learner shows as low, percent.
     *
     * @return int
     */
    public static function threshold(): int {
        $value = (int) get_config('local_chronifycompliance', 'attendancethreshold');
        return $value > 0 && $value <= 100 ? $value : self::DEFAULT_THRESHOLD;
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE_SESSION => ['user' => null, 'others' => []],
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_USER => ['user' => 'userid', 'others' => []],
        ];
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
     * Read courses with an Attendance activity after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        if (!self::is_installed()) {
            return [];
        }
        return array_values($DB->get_records_sql(
            "SELECT DISTINCT course AS rowkey, course AS id FROM {attendance} WHERE course > :after ORDER BY course",
            ['after' => $after],
            0,
            $limit
        ));
    }

    /**
     * Kind of a status of the activity: excused by its acronym E, absent when it gives no grade, late by its acronym L.
     *
     * @param string $acronym
     * @param float $grade
     * @return string
     */
    public static function kind(string $acronym, float $grade): string {
        $acronym = \core_text::strtoupper(trim($acronym));
        if ($acronym === 'E') {
            return self::EXCUSED;
        }
        if ($grade <= 0) {
            return self::ABSENT;
        }
        return $acronym === 'L' ? self::LATE : self::PRESENT;
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $courseids = array_map(fn($r) => (int) $r->id, $records);
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $now = time();
        $sessions = [];
        $rs = $DB->get_recordset_sql(
            "SELECT s.id, a.course, cm.id AS cmid, s.sessdate, s.lasttaken
               FROM {attendance_sessions} s
               JOIN {attendance} a ON a.id = s.attendanceid
               JOIN {modules} m ON m.name = 'attendance'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = a.id AND cm.deletioninprogress = 0
              WHERE a.course {$insql} AND s.sessdate <= :now",
            $params + ['now' => $now]
        );
        foreach ($rs as $r) {
            $sessions[] = ['courseid' => (int) $r->course, 'cmid' => (int) $r->cmid, 'sessdate' => (int) $r->sessdate,
                'taken' => (int) ((int) $r->lasttaken > 0)];
        }
        $rs->close();

        $marks = [];
        $users = [];
        $rs = $DB->get_recordset_sql(
            "SELECT l.id, a.course, l.studentid, s.sessdate, st.acronym, st.grade
               FROM {attendance_log} l
               JOIN {attendance_sessions} s ON s.id = l.sessionid
               JOIN {attendance} a ON a.id = s.attendanceid
               JOIN {attendance_statuses} st ON st.id = l.statusid
               JOIN {user} u ON u.id = l.studentid AND u.deleted = 0
              WHERE a.course {$insql} AND s.sessdate <= :now",
            $params + ['now' => $now]
        );
        foreach ($rs as $r) {
            $marks[] = ['courseid' => (int) $r->course, 'userid' => (int) $r->studentid, 'sessdate' => (int) $r->sessdate,
                'kind' => self::kind((string) $r->acronym, (float) $r->grade)];
            $key = $r->course . '-' . $r->studentid;
            $users[$key] = ['courseid' => (int) $r->course, 'userid' => (int) $r->studentid,
                'lastsession' => max((int) $r->sessdate, $users[$key]['lastsession'] ?? 0)];
        }
        $rs->close();
        return [self::TABLE_SESSION => $sessions, self::TABLE => $marks, self::TABLE_USER => array_values($users)];
    }

    /**
     * Past sessions and those not taken, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $params = ['pass' => $this->pass];
        return [
            'sessions' => $DB->count_records(self::TABLE_SESSION, $params),
            'nottaken' => $DB->count_records(self::TABLE_SESSION, $params + ['taken' => 0]),
        ];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return self::is_installed() ? (int) $DB->get_field_sql('SELECT MAX(course) FROM {attendance}') : 0;
    }
}
