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

/**
 * Course design patterns, for What works: per course that started at least 30 days ago, which patterns it has (a quiz
 * in the first week, due dates on every graded activity, assignments graded within 7 days, fewer than 6 activities a
 * week, completion tracking on every activity, a welcome post from a teacher) and its outcomes from Course progress
 * (completion of learners enrolled at least 30 days before it ended, and the share who stopped in their first 7 days).
 * Read course by course. No user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class patterns extends row_dataset {
    /** @var string Courses with their patterns and outcomes. */
    public const TABLE = 'local_chronifycompliance_pattern';
    /** @var string A quiz in the first week. */
    public const WEEKONEQUIZ = 'weekonequiz';
    /** @var string Due dates on every graded activity. */
    public const DUEDATES = 'duedates';
    /** @var string Assignments graded within 7 days (median). */
    public const GRADEDFAST = 'gradedfast';
    /** @var string Fewer than 6 activities a week. */
    public const FEWACTIVITIES = 'fewactivities';
    /** @var string Completion tracking on every activity. */
    public const TRACKING = 'tracking';
    /** @var string A teacher posted in the course's forums in the first week. */
    public const WELCOME = 'welcome';
    /** @var string[] Patterns. */
    public const PATTERNS = [self::WEEKONEQUIZ, self::DUEDATES, self::GRADEDFAST, self::FEWACTIVITIES, self::TRACKING,
        self::WELCOME];
    /** @var int Days a learner needs to have been enrolled before the course ended to count for completion. */
    public const ENROLLED_DAYS = 30;
    /** @var int Days after which a learner who stopped counts as dropped in week one. */
    public const WEEK = 7;
    /** @var int Activities a week under which a course counts as light. */
    public const PER_WEEK = 6;
    /** @var int Graded submissions an assignment pattern needs. */
    public const MIN_GRADED = 5;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'patterns';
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
     * Courses in batches.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 100;
    }

    /**
     * Courses that started at least 30 days ago, after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_select(
            'course',
            'id > :after AND id <> :site AND startdate > 0 AND startdate <= :started',
            ['after' => $after, 'site' => SITEID, 'started' => time() - self::ENROLLED_DAYS * DAYSECS],
            'id',
            'id AS rowkey, id, category, format, startdate, enddate',
            0,
            $limit
        ));
    }

    /**
     * Patterns and outcomes of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $now = time();
        $courses = [];
        foreach ($records as $r) {
            $courses[(int) $r->id] = $r;
        }
        $ids = array_keys($courses);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $outcomes = $this->outcomes($courses, $now);
        $flags = array_fill_keys($ids, []);

        // Activities: completion tracking, how many, and quizzes in the first two sections.
        $cms = $DB->get_records_sql(
            "SELECT cm.id, cm.course, cm.completion, cm.instance, m.name AS modname, cs.section
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module
               JOIN {course_sections} cs ON cs.id = cm.section
              WHERE cm.course {$insql} AND cm.visible = 1 AND cm.deletioninprogress = 0 AND m.name <> 'label'",
            $params
        );
        $activities = [];
        $tracked = [];
        $quizzes = [];
        $assigns = [];
        foreach ($cms as $cm) {
            $c = (int) $cm->course;
            $activities[$c] = ($activities[$c] ?? 0) + 1;
            $tracked[$c] = ($tracked[$c] ?? 0) + ((int) $cm->completion ? 1 : 0);
            if ($cm->modname === 'quiz') {
                $quizzes[$c][(int) $cm->instance] = (int) $cm->section;
            } else if ($cm->modname === 'assign') {
                $assigns[$c][] = (int) $cm->instance;
            }
        }
        $quizrows = $this->instances('quiz', $quizzes, 'id, timeopen, timeclose');
        $assignrows = $this->instances('assign', $assigns, 'id, duedate');
        foreach ($ids as $c) {
            $course = $courses[$c];
            $n = $activities[$c] ?? 0;
            if ($n && ($tracked[$c] ?? 0) === $n) {
                $flags[$c][] = self::TRACKING;
            }
            $weeks = (int) $course->enddate > (int) $course->startdate
                ? max(1, (int) ceil(((int) $course->enddate - (int) $course->startdate) / WEEKSECS))
                : max(1, (int) $DB->count_records_select('course_sections', 'course = :c AND section > 0', ['c' => $c]));
            if ($n && $n / $weeks < self::PER_WEEK) {
                $flags[$c][] = self::FEWACTIVITIES;
            }
            $graded = 0;
            $dated = 0;
            foreach ($quizzes[$c] ?? [] as $instance => $section) {
                $q = $quizrows[$instance] ?? null;
                $graded++;
                $dated += $q && (int) $q->timeclose > 0 ? 1 : 0;
                $early = $section <= 1 || ($q && (int) $q->timeopen > 0
                    && (int) $q->timeopen <= (int) $course->startdate + self::WEEK * DAYSECS);
                if ($early && !in_array(self::WEEKONEQUIZ, $flags[$c], true)) {
                    $flags[$c][] = self::WEEKONEQUIZ;
                }
            }
            foreach ($assigns[$c] ?? [] as $instance) {
                $graded++;
                $dated += isset($assignrows[$instance]) && (int) $assignrows[$instance]->duedate > 0 ? 1 : 0;
            }
            if ($graded && $dated === $graded) {
                $flags[$c][] = self::DUEDATES;
            }
        }
        foreach ($this->graded_fast($ids) as $c) {
            $flags[$c][] = self::GRADEDFAST;
        }
        foreach ($this->welcomed($courses) as $c) {
            $flags[$c][] = self::WELCOME;
        }
        $rows = [];
        foreach ($courses as $c => $course) {
            $o = $outcomes[$c] ?? ['learners' => 0, 'completion' => 0, 'dropoff' => 0];
            sort($flags[$c]);
            $rows[] = ['courseid' => $c, 'category' => (int) $course->category, 'format' => (string) $course->format,
                'startdate' => (int) $course->startdate, 'enddate' => (int) $course->enddate, 'learners' => $o['learners'],
                'completion' => $o['completion'], 'dropoff' => $o['dropoff'], 'flags' => implode(',', $flags[$c])];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Records of activity instances by id.
     *
     * @param string $table
     * @param array $bycourse Course id => instance ids (as keys or values).
     * @param string $fields
     * @return \stdClass[]
     */
    private function instances(string $table, array $bycourse, string $fields): array {
        global $DB;
        $ids = [];
        foreach ($bycourse as $list) {
            $ids = array_merge($ids, $table === 'quiz' ? array_keys($list) : $list);
        }
        return $ids ? $DB->get_records_list($table, 'id', array_unique($ids), '', $fields) : [];
    }

    /**
     * Completion of learners enrolled at least 30 days before the course ended (or before now), and the share of
     * learners enrolled over two weeks ago who opened the course and stopped within their first 7 days.
     *
     * @param \stdClass[] $courses
     * @param int $now
     * @return array Course id => learners, completion (percent), dropoff (percent)
     */
    private function outcomes(array $courses, int $now): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_select(
            progress::TABLE,
            "pass = :pass AND courseid {$insql}",
            $params + ['pass' => dataset::get_complete_pass('progress')],
            '',
            'id, courseid, timeenrolled, timecompleted, lastaccess'
        );
        $n = [];
        foreach ($rows as $r) {
            $c = (int) $r->courseid;
            $end = (int) $courses[$c]->enddate > 0 ? min($now, (int) $courses[$c]->enddate) : $now;
            $n[$c] ??= ['eligible' => 0, 'done' => 0, 'started' => 0, 'dropped' => 0];
            if ((int) $r->timeenrolled <= $end - self::ENROLLED_DAYS * DAYSECS) {
                $n[$c]['eligible']++;
                $n[$c]['done'] += (int) $r->timecompleted > 0 ? 1 : 0;
            }
            if ((int) $r->timeenrolled <= $now - 2 * self::WEEK * DAYSECS && (int) $r->lastaccess > 0) {
                $n[$c]['started']++;
                $n[$c]['dropped'] += !(int) $r->timecompleted
                    && (int) $r->lastaccess < (int) $r->timeenrolled + self::WEEK * DAYSECS ? 1 : 0;
            }
        }
        $rows->close();
        $out = [];
        foreach ($n as $c => $x) {
            $out[$c] = ['learners' => $x['eligible'],
                'completion' => $x['eligible'] ? round($x['done'] / $x['eligible'] * 100, 1) : 0,
                'dropoff' => $x['started'] ? round($x['dropped'] / $x['started'] * 100, 1) : 0];
        }
        return $out;
    }

    /**
     * Courses whose assignments were graded within 7 days at the median, from the assignments dataset.
     *
     * @param int[] $ids
     * @return int[]
     */
    private function graded_fast(array $ids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_asub',
            "pass = :pass AND courseid {$insql} AND timegraded > 0 AND timesubmitted > 0",
            $params + ['pass' => dataset::get_complete_pass('assignments')],
            '',
            'id, courseid, timesubmitted, timegraded'
        );
        $delays = [];
        foreach ($rows as $r) {
            $delays[(int) $r->courseid][] = max(0, (int) $r->timegraded - (int) $r->timesubmitted);
        }
        $rows->close();
        $out = [];
        foreach ($delays as $c => $list) {
            if (
                count($list) >= self::MIN_GRADED
                    && \local_chronifycompliance\course\summary::median($list) <= self::WEEK * DAYSECS
            ) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /**
     * Courses where a teacher posted in a forum in the first week after the course start.
     *
     * @param \stdClass[] $courses
     * @return int[]
     */
    private function welcomed(array $courses): array {
        global $DB;
        $out = [];
        foreach ($courses as $c => $course) {
            $start = (int) $course->startdate;
            $posted = $DB->record_exists_sql(
                "SELECT 1
                   FROM {forum_posts} p
                   JOIN {forum_discussions} d ON d.id = p.discussion
                   JOIN {role_assignments} ra ON ra.userid = p.userid AND ra.contextid = :ctx
                   JOIN {role} r ON r.id = ra.roleid AND r.archetype IN ('editingteacher', 'teacher')
                  WHERE d.course = :course AND p.created >= :from AND p.created < :to",
                ['ctx' => \context_course::instance($c)->id, 'course' => $c, 'from' => $start - self::WEEK * DAYSECS,
                    'to' => $start + self::WEEK * DAYSECS]
            );
            if ($posted) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /**
     * Courses with learners to compare, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        return ['courses' => $DB->count_records_select(self::TABLE, 'pass = :pass AND learners >= 10', ['pass' => $this->pass])];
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
