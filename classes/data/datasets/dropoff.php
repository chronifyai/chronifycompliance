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
 * Drop off points: for each course, its activities in course order and, for each learner, the furthest activity they
 * opened or completed and when they were last seen. Then the learners who reached each activity and the biggest drop.
 * A snapshot read course by course; views come from the module views dataset and completions from Moodle.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dropoff extends row_dataset {
    /** @var string Furthest activity per learner. */
    public const TABLE = 'local_chronifycompliance_dropuser';
    /** @var string Learners who reached each activity. */
    public const TABLE_STEP = 'local_chronifycompliance_dropstep';
    /** @var string Figures per course. */
    public const TABLE_COURSE = 'local_chronifycompliance_dropcourse';
    /** @var string[] Activities that are not steps: no page of their own. */
    private const NOT_STEPS = ['label', 'subsection', 'qbank'];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'dropoff';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_STEP => ['user' => null, 'others' => []],
            self::TABLE_COURSE => ['user' => null, 'others' => []],
        ];
    }

    /**
     * A few courses at a time: each one reads all its learners.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 5;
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
     * Activities of a course that are steps, in course order.
     *
     * @param int $courseid
     * @return array cmid => name
     */
    public static function steps(int $courseid): array {
        $steps = [];
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            if ($cm->deletioninprogress || !$cm->visible || in_array($cm->modname, self::NOT_STEPS, true) || !$cm->url) {
                continue;
            }
            $steps[(int) $cm->id] = \core_text::substr(format_string($cm->name, true, ['context' => $cm->context]), 0, 1333);
        }
        return $steps;
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $users = [];
        $steps = [];
        $courses = [];
        foreach ($records as $record) {
            $courseid = (int) $record->id;
            $list = self::steps($courseid);
            if (!$list) {
                continue;
            }
            $positions = array_flip(array_keys($list));
            $learners = $DB->get_records_sql_menu(
                "SELECT DISTINCT ra.userid, 1
                   FROM {role_assignments} ra
                   JOIN {role} r ON r.id = ra.roleid AND r.archetype = 'student'
                   JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level AND ctx.instanceid = :course",
                ['level' => CONTEXT_COURSE, 'course' => $courseid]
            );
            $furthest = [];
            $seen = [];
            $views = $DB->get_recordset(moduleviews::TABLE, ['courseid' => $courseid], '', 'id, userid, cmid, timelast');
            foreach ($views as $view) {
                $userid = (int) $view->userid;
                if (!isset($learners[$userid])) {
                    continue;
                }
                $seen[$userid] = max($seen[$userid] ?? 0, (int) $view->timelast);
                if (isset($positions[(int) $view->cmid])) {
                    $furthest[$userid] = max($furthest[$userid] ?? 0, $positions[(int) $view->cmid] + 1);
                }
            }
            $views->close();
            [$insql, $params] = $DB->get_in_or_equal(array_keys($list), SQL_PARAMS_NAMED);
            $done = $DB->get_recordset_select(
                'course_modules_completion',
                "coursemoduleid {$insql} AND completionstate > 0",
                $params,
                '',
                'id, userid, coursemoduleid, timemodified'
            );
            foreach ($done as $row) {
                $userid = (int) $row->userid;
                if (isset($learners[$userid])) {
                    $furthest[$userid] = max($furthest[$userid] ?? 0, $positions[(int) $row->coursemoduleid] + 1);
                    $seen[$userid] = max($seen[$userid] ?? 0, (int) $row->timemodified);
                }
            }
            $done->close();
            if (!$furthest) {
                continue;
            }
            $access = $DB->get_records_menu('user_lastaccess', ['courseid' => $courseid], '', 'userid, timeaccess');
            $count = count($list);
            $reached = array_fill(1, $count, 0);
            foreach ($furthest as $userid => $position) {
                $users[] = ['courseid' => $courseid, 'userid' => $userid, 'furthest' => $position, 'steps' => $count,
                    'lastseen' => max($seen[$userid] ?? 0, (int) ($access[$userid] ?? 0))];
                for ($i = 1; $i <= $position; $i++) {
                    $reached[$i]++;
                }
            }
            $drop = [0, 0];
            $i = 0;
            foreach ($list as $cmid => $name) {
                $i++;
                $steps[] = ['courseid' => $courseid, 'position' => $i, 'cmid' => $cmid, 'name' => $name, 'reached' => $reached[$i]];
                if ($i > 1 && $reached[$i - 1] - $reached[$i] > $drop[1]) {
                    $drop = [$cmid, $reached[$i - 1] - $reached[$i]];
                }
            }
            $courses[] = ['courseid' => $courseid, 'started' => count($furthest), 'finished' => $reached[$count],
                'dropcmid' => $drop[0], 'dropname' => $drop[0] ? $list[$drop[0]] : null, 'dropcount' => $drop[1]];
        }
        // Keep the activity cache small on large sites.
        get_fast_modinfo(0, 0, true);
        return [self::TABLE => $users, self::TABLE_STEP => $steps, self::TABLE_COURSE => $courses];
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
