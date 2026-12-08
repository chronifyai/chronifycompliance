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
 * Needs grading: work waiting for a grade in each activity (assignments, quiz attempts with answers graded by hand, and
 * graded forums), and the teachers of each course with when they last opened it. A snapshot read course by course.
 * Stores counts per activity, never who handed the work in.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading extends row_dataset {
    /** @var string Waiting work per activity. */
    public const TABLE = 'local_chronifycompliance_gwait';
    /** @var string Teachers per course. */
    public const TABLE_TEACHER = 'local_chronifycompliance_gteacher';
    /** @var string Kind: assignment submissions. */
    public const KIND_ASSIGN = 'assign';
    /** @var string Kind: quiz attempts with answers to grade by hand. */
    public const KIND_QUIZ = 'quiz';
    /** @var string Kind: learners who posted in a graded forum and have no grade. */
    public const KIND_FORUM = 'forum';
    /** @var string[] Role archetypes of teachers. */
    public const TEACHER_ARCHETYPES = ['editingteacher', 'teacher'];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'grading';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => null, 'others' => []],
            self::TABLE_TEACHER => ['user' => null, 'others' => ['teacherid']],
        ];
    }

    /**
     * A few courses at a time.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 50;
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
     * Teachers of courses: people with a teacher role in the course.
     *
     * @param int[] $courseids
     * @return array Course id => teacher ids.
     */
    public static function teachers(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        [$rolesql, $roleparams] = $DB->get_in_or_equal(self::TEACHER_ARCHETYPES, SQL_PARAMS_NAMED, 'arch');
        $rs = $DB->get_recordset_sql(
            "SELECT DISTINCT ctx.instanceid AS courseid, ra.userid
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid AND r.archetype {$rolesql}
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
               JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
              WHERE ctx.instanceid {$insql}",
            $params + $roleparams + ['level' => CONTEXT_COURSE]
        );
        $teachers = [];
        foreach ($rs as $r) {
            $teachers[(int) $r->courseid][] = (int) $r->userid;
        }
        $rs->close();
        return $teachers;
    }

    /**
     * Learners of courses: people with the student role in the course.
     *
     * @param int[] $courseids
     * @return int[] Course id => learners.
     */
    public static function learners(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT ctx.instanceid, COUNT(DISTINCT ra.userid)
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid AND r.archetype = :archetype
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
              WHERE ctx.instanceid {$insql}
           GROUP BY ctx.instanceid",
            $params + ['archetype' => 'student', 'level' => CONTEXT_COURSE]
        ));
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
        $week = time() - 7 * DAYSECS;
        $items = [];

        // Assignments: the latest submitted attempt with no grade given after it.
        $rs = $DB->get_recordset_sql(
            "SELECT a.id, a.course, a.name, cm.id AS cmid, s.timemodified,
                    CASE WHEN g.id IS NOT NULL AND g.grade >= 0 AND g.timemodified > s.timemodified THEN 1 ELSE 0 END AS graded
               FROM {assign_submission} s
               JOIN {assign} a ON a.id = s.assignment
               JOIN {modules} m ON m.name = 'assign'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = a.id AND cm.deletioninprogress = 0
          LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid
                    AND g.attemptnumber = s.attemptnumber
              WHERE a.course {$insql} AND s.latest = 1 AND s.status = :submitted AND s.userid > 0",
            $params + ['submitted' => 'submitted']
        );
        foreach ($rs as $r) {
            if (!(int) $r->graded) {
                $this->add(
                    $items,
                    (int) $r->course,
                    (int) $r->cmid,
                    self::KIND_ASSIGN,
                    (string) $r->name,
                    (int) $r->timemodified,
                    $week
                );
            }
        }
        $rs->close();

        // Quiz attempts finished with answers still to grade by hand: their total is not known yet.
        $rs = $DB->get_recordset_sql(
            "SELECT q.course, q.name, cm.id AS cmid, qa.timefinish
               FROM {quiz_attempts} qa
               JOIN {quiz} q ON q.id = qa.quiz
               JOIN {modules} m ON m.name = 'quiz'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = q.id AND cm.deletioninprogress = 0
              WHERE q.course {$insql} AND qa.state = :finished AND qa.preview = 0 AND qa.sumgrades IS NULL",
            $params + ['finished' => 'finished']
        );
        foreach ($rs as $r) {
            $this->add($items, (int) $r->course, (int) $r->cmid, self::KIND_QUIZ, (string) $r->name, (int) $r->timefinish, $week);
        }
        $rs->close();

        // Graded forums: learners who posted and have no grade yet, from their first post.
        $teachers = self::teachers($courseids);
        $rs = $DB->get_recordset_sql(
            "SELECT f.id, f.course, f.name, cm.id AS cmid, p.userid, MIN(p.created) AS firstpost
               FROM {forum} f
               JOIN {modules} m ON m.name = 'forum'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = f.id AND cm.deletioninprogress = 0
               JOIN {forum_discussions} d ON d.forum = f.id
               JOIN {forum_posts} p ON p.discussion = d.id
          LEFT JOIN {forum_grades} fg ON fg.forum = f.id AND fg.userid = p.userid AND fg.grade IS NOT NULL
              WHERE f.course {$insql} AND f.grade_forum <> 0 AND p.deleted = 0 AND fg.id IS NULL
           GROUP BY f.id, f.course, f.name, cm.id, p.userid",
            $params
        );
        foreach ($rs as $r) {
            if (!in_array((int) $r->userid, $teachers[(int) $r->course] ?? [], true)) {
                $this->add(
                    $items,
                    (int) $r->course,
                    (int) $r->cmid,
                    self::KIND_FORUM,
                    (string) $r->name,
                    (int) $r->firstpost,
                    $week
                );
            }
        }
        $rs->close();

        $learners = self::learners($courseids);
        $access = [];
        $rs = $DB->get_recordset_select('user_lastaccess', "courseid {$insql}", $params, '', 'id, userid, courseid, timeaccess');
        foreach ($rs as $r) {
            $access[$r->courseid . '-' . $r->userid] = (int) $r->timeaccess;
        }
        $rs->close();
        $rows = [];
        foreach ($courseids as $courseid) {
            $count = $learners[$courseid] ?? 0;
            $list = $teachers[$courseid] ?? [];
            if (!$count && !$list) {
                continue;
            }
            foreach ($list ?: [0] as $teacherid) {
                $rows[] = ['courseid' => $courseid, 'teacherid' => $teacherid, 'learners' => $count,
                    'lastaccess' => $access[$courseid . '-' . $teacherid] ?? 0];
            }
        }
        return [self::TABLE => array_values($items), self::TABLE_TEACHER => $rows];
    }

    /**
     * Count one piece of waiting work.
     *
     * @param array $items Rows so far, by activity.
     * @param int $courseid
     * @param int $cmid
     * @param string $kind
     * @param string $name
     * @param int $time When it came in.
     * @param int $week Time a week ago.
     */
    private function add(array &$items, int $courseid, int $cmid, string $kind, string $name, int $time, int $week): void {
        $items[$cmid] ??= ['courseid' => $courseid, 'cmid' => $cmid, 'kind' => $kind,
            'name' => \core_text::substr($name, 0, 1333), 'waiting' => 0, 'week' => 0, 'oldest' => 0];
        $items[$cmid]['waiting']++;
        $items[$cmid]['week'] += (int) ($time > 0 && $time < $week);
        if ($time > 0 && (!$items[$cmid]['oldest'] || $time < $items[$cmid]['oldest'])) {
            $items[$cmid]['oldest'] = $time;
        }
    }

    /**
     * Waiting work today, all of it and that older than a week, and courses with no teacher activity in 14 days.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $t = $DB->get_record_sql(
            "SELECT COALESCE(SUM(waiting), 0) AS waiting, COALESCE(SUM(week), 0) AS week
               FROM {" . self::TABLE . "} WHERE pass = :pass",
            ['pass' => $this->pass]
        );
        $teach = '{' . self::TABLE_TEACHER . '}';
        $away = $DB->count_records_sql(
            "SELECT COUNT(DISTINCT t.courseid) FROM {$teach} t
              WHERE t.pass = :pass AND t.teacherid > 0 AND t.learners > 0
                AND NOT EXISTS (SELECT 1 FROM {$teach} t2
                                  JOIN {" . sessions::TABLE . "} s ON s.userid = t2.teacherid AND s.courseid = t2.courseid
                                 WHERE t2.pass = t.pass AND t2.courseid = t.courseid AND s.day >= :day)",
            ['pass' => $this->pass, 'day' => (new sessions())->day(time() - 13 * DAYSECS)]
        );
        return ['waiting' => (int) $t->waiting, 'waitingweek' => (int) $t->week, 'awaycourses' => $away];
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
