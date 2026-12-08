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
use local_chronifycompliance\warn\terms;

/**
 * Course progress: one row per active enrolment (learner and course) with enrolment and completion dates, activities
 * done out of those with completion tracking, progress, last access to the course, last activity and the risk score
 * with its reasons, the day the learner finishes at this pace and the next activity (step V1). The facts behind the
 * newer parts of the score come from the plugin's own tables of the last complete passes: overdue, assignments,
 * quizzes, drop off points, time per activity, time to complete and module views. A dismissed label stays dismissed
 * until a new reason appears.
 * A snapshot of active enrolments, read by user enrolment id, for the Course progress report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress extends dataset {
    /** @var string One row per learner and course. */
    public const TABLE = 'local_chronifycompliance_progress';
    /** @var int Rows per batch: each batch reads completion and access for its learners and courses. */
    private const MAX_BATCH = 1000;
    /** @var int Furthest day ahead a finish date is given; later is stored as -1, not at this pace. */
    public const FINISH_MAX_DAYS = 730;
    /** @var int Days a learner must have been in the course before their own pace sets the finish date. */
    private const OWN_PACE_DAYS = 7;
    /** @var int[] Activity completion states that count as done (COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS). */
    private const DONE_STATES = [1, 2];

    /** @var array Course facts of the current refresh, by course id: activities tracked, start and end dates, term
     * start, activities in course order with their usual minutes, and the usual days to complete. */
    private array $courses = [];
    /** @var array|null Facts read once per refresh: late assignments and the quiz trend, by userid/courseid. */
    private ?array $once = null;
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

        $once = $this->load_once();
        $extras = $this->load_extras($userids, $courseids, $uparams, $cparams, $usql, $csql, $now);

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
            $row->missed = ($extras['missed'][$key] ?? 0) + ($once['late'][$key] ?? 0);
            [$row->quizlast, $row->quizearlier] = $once['quiz'][$key] ?? [null, null];
            // First activity opened: unknown when the module views hold nothing and the learner opened the course.
            $row->firstseen = $extras['firstseen'][$key] ?? ($row->lastaccess ? null : 0);
            $row->weekstart = $course['termstart'];
            $parts = $this->risk->parts($row, $now);
            $row->risk = $parts === null ? null : $this->risk->total($parts);
            $reasons = $parts === null ? [] : risk_score::reasons($parts);
            $row->reasons = $reasons ? implode(',', $reasons) : null;
            $row->parts = $parts === null ? null : risk_score::encode($parts);
            $row->dismissed = 0;
            if ($reasons && isset($extras['dismissed'][$key])) {
                [$dismissid, $was] = $extras['dismissed'][$key];
                if (!array_diff($reasons, $was)) {
                    $row->dismissed = 1;
                } else {
                    $DB->set_field('local_chronifycompliance_dismiss', 'timeended', $now, ['id' => $dismissid]);
                }
            }
            $row->finishby = $timecompleted ? 0 : $this->finish_by($row, $course, $now);
            [$row->nextcmid, $row->nextmins] = $timecompleted ? [0, 0]
                : $this->next_step($course, $extras['furthest'][$key] ?? 0);
            unset(
                $row->startdate,
                $row->enddate,
                $row->missed,
                $row->quizlast,
                $row->quizearlier,
                $row->firstseen,
                $row->weekstart
            );
            $insert[] = $row;
        }
        if ($insert) {
            $DB->insert_records(self::TABLE, $insert);
        }
    }

    /**
     * Facts of the batch's learners from the plugin's own tables: required training overdue, the first activity
     * opened, the furthest activity reached and labels dismissed.
     *
     * @param int[] $userids
     * @param int[] $courseids
     * @param array $uparams
     * @param array $cparams
     * @param string $usql
     * @param string $csql
     * @param int $now
     * @return array Map name => [userid/courseid => value].
     */
    private function load_extras(
        array $userids,
        array $courseids,
        array $uparams,
        array $cparams,
        string $usql,
        string $csql,
        int $now
    ): array {
        global $DB;
        $extras = ['missed' => [], 'firstseen' => [], 'furthest' => [], 'dismissed' => []];
        $params = $uparams + $cparams;
        // Read by learner through each table's pass and user index, and keep the batch's courses here: a condition on
        // both lists lets the database pick the course index and read every learner of those courses.
        $incourse = array_fill_keys($courseids, true);

        // Required training overdue and renewals lapsed.
        if ($pass = self::get_complete_pass('overdue')) {
            $records = $DB->get_recordset_sql(
                "SELECT userid, courseid, COUNT(1) AS n FROM {" . overdue::TABLE . "}
                  WHERE pass = :pass AND userid {$usql} AND timecompleted = 0 AND due > 0 AND due < :now
               GROUP BY userid, courseid",
                $uparams + ['pass' => $pass, 'now' => $now]
            );
            foreach ($records as $r) {
                if (isset($incourse[$r->courseid])) {
                    $extras['missed'][$r->userid . '/' . $r->courseid] = (int) $r->n;
                }
            }
            $records->close();
        }
        // Late assignments and the quiz trend are read once for the whole refresh (load_once()).
        // First activity opened.
        $records = $DB->get_recordset_sql(
            "SELECT userid, courseid, MIN(timefirst) AS first FROM {" . moduleviews::TABLE . "}
              WHERE userid {$usql}
           GROUP BY userid, courseid",
            $uparams
        );
        foreach ($records as $r) {
            if (isset($incourse[$r->courseid])) {
                $extras['firstseen'][$r->userid . '/' . $r->courseid] = (int) $r->first;
            }
        }
        $records->close();
        // Furthest activity reached in course order.
        if ($pass = self::get_complete_pass('dropoff')) {
            $records = $DB->get_recordset_sql(
                "SELECT id, userid, courseid, furthest FROM {" . dropoff::TABLE . "}
                  WHERE pass = :pass AND userid {$usql}",
                $uparams + ['pass' => $pass]
            );
            foreach ($records as $r) {
                if (isset($incourse[$r->courseid])) {
                    $extras['furthest'][$r->userid . '/' . $r->courseid] = (int) $r->furthest;
                }
            }
            $records->close();
        }
        // Risk labels dismissed and still holding.
        $records = $DB->get_recordset_sql(
            "SELECT id, userid, courseid, reasons FROM {local_chronifycompliance_dismiss}
              WHERE kind = :kind AND timeended = 0 AND userid {$usql} AND courseid {$csql}
           ORDER BY id",
            $params + ['kind' => 'risk']
        );
        foreach ($records as $r) {
            $extras['dismissed'][$r->userid . '/' . $r->courseid] = [(int) $r->id,
                array_filter(explode(',', (string) $r->reasons))];
        }
        $records->close();
        return $extras;
    }

    /**
     * Late assignments and the quiz trend for the whole site, read once per refresh: per batch they would read every
     * attempt and submission of a thousand learners each time.
     *
     * @return array ['late' => [userid/courseid => count], 'quiz' => [userid/courseid => [last, earlier]]].
     */
    private function load_once(): array {
        global $DB;
        if ($this->once !== null) {
            return $this->once;
        }
        $this->once = ['late' => [], 'quiz' => []];
        if ($pass = self::get_complete_pass('assignments')) {
            $records = $DB->get_recordset_sql(
                "SELECT userid, courseid, COUNT(1) AS n FROM {" . assignments::TABLE . "}
                  WHERE pass = :pass AND late = 1
               GROUP BY userid, courseid",
                ['pass' => $pass]
            );
            foreach ($records as $r) {
                $this->once['late'][$r->userid . '/' . $r->courseid] = (int) $r->n;
            }
            $records->close();
        }
        if ($pass = self::get_complete_pass('quizzes')) {
            $records = $DB->get_recordset_sql(
                "SELECT id, userid, courseid, score FROM {" . quizzes::TABLE . "}
                  WHERE pass = :pass
               ORDER BY userid, courseid, timefinish, id",
                ['pass' => $pass]
            );
            $key = null;
            $list = [];
            $flush = function () use (&$key, &$list): void {
                if ($key !== null && count($list) >= risk_score::QUIZ_ATTEMPTS) {
                    $last = array_slice($list, -2);
                    $earlier = array_slice($list, 0, -2);
                    $this->once['quiz'][$key] = [array_sum($last) / 2, array_sum($earlier) / count($earlier)];
                }
            };
            foreach ($records as $r) {
                $k = $r->userid . '/' . $r->courseid;
                if ($k !== $key) {
                    $flush();
                    $key = $k;
                    $list = [];
                }
                $list[] = (float) $r->score;
            }
            $flush();
            $records->close();
        }
        return $this->once;
    }

    /**
     * Day the learner finishes: the activities left at their own pace once they have been in the course a week and
     * done something, else at the course's usual days to complete.
     *
     * @param \stdClass $row
     * @param array $course
     * @param int $now
     * @return int Start of that day, 0 unknown, -1 not within FINISH_MAX_DAYS.
     */
    private function finish_by(\stdClass $row, array $course, int $now): int {
        $total = (int) $row->total;
        $left = $total - (int) $row->done;
        if ($total <= 0 || $left <= 0) {
            return 0;
        }
        $start = max((int) $row->timeenrolled, (int) $course['startdate']);
        $elapsed = ($now - $start) / DAYSECS;
        if ((int) $row->done > 0 && $elapsed >= self::OWN_PACE_DAYS) {
            $days = $left * $elapsed / (int) $row->done;
        } else if ($course['usualdays'] > 0) {
            $days = $course['usualdays'] * $left / $total;
        } else {
            return 0;
        }
        if ($days > self::FINISH_MAX_DAYS) {
            return -1;
        }
        return usergetmidnight($now + (int) ceil($days * DAYSECS));
    }

    /**
     * The activity after the furthest one reached, with its usual minutes.
     *
     * @param array $course
     * @param int $furthest Position reached, 0 when none.
     * @return int[] [course module id, minutes], zeros when none.
     */
    private function next_step(array $course, int $furthest): array {
        $cmid = $course['steps'][$furthest + 1] ?? 0;
        return [$cmid, $cmid ? (int) ($course['minutes'][$cmid] ?? 0) : 0];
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
        $steps = [];
        if ($pass = self::get_complete_pass('dropoff')) {
            $records = $DB->get_recordset_select(
                dropoff::TABLE_STEP,
                "pass = :pass AND courseid {$insql}",
                ['pass' => $pass] + $params,
                '',
                'id, courseid, position, cmid'
            );
            foreach ($records as $r) {
                $steps[(int) $r->courseid][(int) $r->position] = (int) $r->cmid;
            }
            $records->close();
        }
        $minutes = [];
        if ($pass = self::get_complete_pass('cmtime')) {
            $records = $DB->get_recordset_select(
                cmtime::TABLE,
                "pass = :pass AND courseid {$insql}",
                ['pass' => $pass] + $params,
                '',
                'id, courseid, cmid, median'
            );
            foreach ($records as $r) {
                $minutes[(int) $r->courseid][(int) $r->cmid] = (int) round((int) $r->median / MINSECS);
            }
            $records->close();
        }
        $usual = [];
        if ($pass = self::get_complete_pass('completiontime')) {
            $records = $DB->get_recordset_select(
                completiontime::TABLE,
                "pass = :pass AND courseid {$insql}",
                ['pass' => $pass] + $params,
                'courseid',
                'id, courseid, timeenrolled, timecompleted'
            );
            $days = [];
            foreach ($records as $r) {
                if ((int) $r->timecompleted > (int) $r->timeenrolled && (int) $r->timeenrolled > 0) {
                    $days[(int) $r->courseid][] = ((int) $r->timecompleted - (int) $r->timeenrolled) / DAYSECS;
                }
            }
            $records->close();
            foreach ($days as $courseid => $list) {
                sort($list);
                $usual[$courseid] = $list[intdiv(count($list), 2)];
            }
        }
        foreach ($missing as $courseid) {
            $term = terms::for_course($courseid);
            $this->courses[$courseid] = [
                'total' => (int) ($totals[$courseid] ?? 0),
                'startdate' => (int) ($courses[$courseid]->startdate ?? 0),
                'enddate' => (int) ($courses[$courseid]->enddate ?? 0),
                'termstart' => $term ? (int) $term->timestart : 0,
                'steps' => $steps[$courseid] ?? [],
                'minutes' => $minutes[$courseid] ?? [],
                'usualdays' => (float) ($usual[$courseid] ?? 0),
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
        $this->once = null;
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
        $this->once = null;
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
