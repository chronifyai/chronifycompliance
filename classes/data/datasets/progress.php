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
use local_chronifycompliance\report\risk_score;

/**
 * Course progress: one row per active enrolment (learner and course) with enrolment and completion dates, activities
 * done out of those with completion tracking, progress, last access to the course, last activity and the risk score.
 * A snapshot of active enrolments, read by user enrolment id, for the Course progress report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress extends dataset {
    /** @var string One row per learner and course. */
    public const TABLE = 'local_chronifycompliance_progress';
    /** @var int Rows per batch: each batch reads completion and access for its learners and courses. */
    private const MAX_BATCH = 1000;
    /** @var int[] Activity completion states that count as done (COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS). */
    private const DONE_STATES = [1, 2];

    /** @var array Course facts of the current refresh, by course id: activities tracked, start and end dates. */
    private array $courses = [];
    /** @var risk_score|null Risk score with the settings of the current refresh. */
    private ?risk_score $risk = null;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'progress';
    }

    /**
     * Read the whole source on each refresh.
     *
     * @return bool
     */
    public function is_snapshot(): bool {
        return true;
    }

    /**
     * Batches stay small: each one reads completions and course access for its rows.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return self::MAX_BATCH;
    }

    /**
     * Read active enrolments of learners who are not deleted, after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT ue.id AS rowkey, ue.userid, e.courseid, ue.timestart, ue.timecreated
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                  JOIN {user} u ON u.id = ue.userid
                 WHERE ue.id > :after AND ue.status = :active AND e.status = :enabled AND e.courseid <> :siteid
                       AND (ue.timeend = 0 OR ue.timeend > :now) AND u.deleted = 0
              ORDER BY ue.id";
        $params = ['after' => $after, 'active' => ENROL_USER_ACTIVE, 'enabled' => ENROL_INSTANCE_ENABLED,
            'siteid' => SITEID, 'now' => time()];
        return array_values($DB->get_records_sql($sql, $params, 0, $limit));
    }

    /**
     * Store a batch: one row per learner and course, with completion, access and the risk score.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        if (!$rows) {
            return;
        }
        $this->risk ??= new risk_score();
        $now = time();

        // One row per learner and course: a second enrolment in the same course keeps the earlier date.
        $pairs = [];
        foreach ($rows as $row) {
            $key = $row->userid . '/' . $row->courseid;
            $enrolled = (int) $row->timestart > 0 ? (int) $row->timestart : (int) $row->timecreated;
            if (!isset($pairs[$key]) || $enrolled < $pairs[$key]['timeenrolled']) {
                $pairs[$key] = ['userid' => (int) $row->userid, 'courseid' => (int) $row->courseid, 'timeenrolled' => $enrolled];
            }
        }
        $userids = array_unique(array_column($pairs, 'userid'));
        $courseids = array_unique(array_column($pairs, 'courseid'));
        $this->load_courses($courseids);
        [$usql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        [$csql, $cparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');

        $completed = [];
        $records = $DB->get_recordset_select(
            'course_completions',
            "userid {$usql} AND course {$csql} AND timecompleted > 0",
            $uparams + $cparams,
            '',
            'id, userid, course, timecompleted'
        );
        foreach ($records as $r) {
            $completed[$r->userid . '/' . $r->course] = (int) $r->timecompleted;
        }
        $records->close();

        $done = [];
        $records = $DB->get_recordset_sql(
            "SELECT cmc.userid, cm.course,
                    SUM(CASE WHEN cmc.completionstate IN (:complete, :pass) THEN 1 ELSE 0 END) AS done,
                    MAX(cmc.timemodified) AS lastactivity
               FROM {course_modules_completion} cmc
               JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
              WHERE cmc.userid {$usql} AND cm.course {$csql} AND cm.completion > 0 AND cm.deletioninprogress = 0
           GROUP BY cmc.userid, cm.course",
            $uparams + $cparams + ['complete' => self::DONE_STATES[0], 'pass' => self::DONE_STATES[1]]
        );
        foreach ($records as $r) {
            $done[$r->userid . '/' . $r->course] = [(int) $r->done, (int) $r->lastactivity];
        }
        $records->close();

        $access = [];
        $records = $DB->get_recordset_select(
            'user_lastaccess',
            "userid {$usql} AND courseid {$csql}",
            $uparams + $cparams,
            '',
            'id, userid, courseid, timeaccess'
        );
        foreach ($records as $r) {
            $access[$r->userid . '/' . $r->courseid] = (int) $r->timeaccess;
        }
        $records->close();

        // Learners whose other enrolment in the course came in an earlier batch.
        $existing = [];
        $records = $DB->get_recordset_select(
            self::TABLE,
            "pass = :pass AND userid {$usql} AND courseid {$csql}",
            ['pass' => $this->pass] + $uparams + $cparams,
            '',
            'id, userid, courseid, timeenrolled'
        );
        foreach ($records as $r) {
            $existing[$r->userid . '/' . $r->courseid] = $r;
        }
        $records->close();

        $insert = [];
        foreach ($pairs as $key => $pair) {
            if (isset($existing[$key])) {
                if ($pair['timeenrolled'] < (int) $existing[$key]->timeenrolled) {
                    $DB->set_field(self::TABLE, 'timeenrolled', $pair['timeenrolled'], ['id' => $existing[$key]->id]);
                }
                continue;
            }
            $course = $this->courses[$pair['courseid']];
            [$count, $lastactivity] = $done[$key] ?? [0, 0];
            $count = min($count, $course['total']);
            $timecompleted = $completed[$key] ?? 0;
            if ($timecompleted) {
                $percent = 100;
            } else if ($course['total'] > 0) {
                $percent = (int) min(99, floor($count * 100 / $course['total']));
            } else {
                $percent = 0;
            }
            $row = (object) ($pair + [
                'pass' => $this->pass,
                'timecompleted' => $timecompleted,
                'done' => $count,
                'total' => $course['total'],
                'progress' => $percent,
                'lastaccess' => $access[$key] ?? 0,
                'lastactivity' => $lastactivity,
                'startdate' => $course['startdate'],
                'enddate' => $course['enddate'],
            ]);
            $row->risk = $this->risk->score($row, $now);
            unset($row->startdate, $row->enddate);
            $insert[] = $row;
        }
        if ($insert) {
            $DB->insert_records(self::TABLE, $insert);
        }
    }

    /**
     * Load the facts of courses not seen yet in this refresh.
     *
     * @param int[] $courseids
     */
    private function load_courses(array $courseids): void {
        global $DB;
        $missing = array_values(array_diff($courseids, array_keys($this->courses)));
        if (!$missing) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($missing, SQL_PARAMS_NAMED);
        $courses = $DB->get_records_select('course', "id {$insql}", $params, '', 'id, startdate, enddate');
        $totals = $DB->get_records_sql_menu(
            "SELECT course, COUNT(1) FROM {course_modules}
              WHERE course {$insql} AND completion > 0 AND deletioninprogress = 0
           GROUP BY course",
            $params
        );
        foreach ($missing as $courseid) {
            $this->courses[$courseid] = [
                'total' => (int) ($totals[$courseid] ?? 0),
                'startdate' => (int) ($courses[$courseid]->startdate ?? 0),
                'enddate' => (int) ($courses[$courseid]->enddate ?? 0),
            ];
        }
    }

    /**
     * Pass complete: drop older passes and record today's totals.
     */
    public function end_pass(): void {
        global $DB;
        $this->delete_old_passes([self::TABLE]);
        $this->courses = [];
        $this->risk = null;
        $high = (new risk_score())->get('risk_band_high');
        $totals = $DB->get_record_sql(
            "SELECT COUNT(1) AS enrolments,
                    COALESCE(SUM(CASE WHEN timecompleted > 0 THEN 1 ELSE 0 END), 0) AS completed,
                    COALESCE(SUM(CASE WHEN risk >= :high THEN 1 ELSE 0 END), 0) AS highrisk
               FROM {" . self::TABLE . "} WHERE pass = :pass",
            ['pass' => $this->pass, 'high' => $high]
        );
        $this->set_totals(self::day_of(), (array) $totals);
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
        $this->courses = [];
    }

    /**
     * Course deleted.
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * User deleted.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {user_enrolments}');
    }
}
