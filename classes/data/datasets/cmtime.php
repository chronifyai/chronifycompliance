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
use local_chronifycompliance\local\timetrack;

/**
 * Time per activity: how many people spent measured time in each activity and their median time. Only measured
 * time: the estimate from clicks has no time per activity. A snapshot read course by course. No user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cmtime extends row_dataset {
    /** @var string Time per activity. */
    public const TABLE = 'local_chronifycompliance_timecm';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'cmtime';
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
        return 50;
    }

    /**
     * Read courses with measured time in an activity, after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_sql(
            "SELECT DISTINCT courseid AS rowkey, courseid FROM {" . timetrack::TABLE_DAY . "}
              WHERE courseid > :after AND cmid > 0 ORDER BY courseid",
            ['after' => $after],
            0,
            $limit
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
        $ids = array_map(fn($r) => (int) $r->courseid, $records);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $people = [];
        $rs = $DB->get_recordset_sql(
            "SELECT t.cmid, t.userid, MAX(t.courseid) AS courseid, SUM(t.seconds) AS seconds
               FROM {" . timetrack::TABLE_DAY . "} t
              WHERE t.courseid {$insql} AND t.cmid > 0
           GROUP BY t.cmid, t.userid",
            $params
        );
        $course = [];
        foreach ($rs as $r) {
            $people[(int) $r->cmid][] = (int) $r->seconds;
            $course[(int) $r->cmid] = (int) $r->courseid;
        }
        $rs->close();
        if (!$people) {
            return [self::TABLE => []];
        }
        [$cmsql, $cmparams] = $DB->get_in_or_equal(array_keys($people), SQL_PARAMS_NAMED, 'cm');
        $modules = $DB->get_records_sql(
            "SELECT cm.id, m.name AS modname, cm.instance FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
              WHERE cm.id {$cmsql}",
            $cmparams
        );
        $rows = [];
        foreach ($people as $cmid => $list) {
            $rows[] = ['courseid' => $course[$cmid], 'cmid' => $cmid, 'modname' => (string) ($modules[$cmid]->modname ?? ''),
                'instance' => (int) ($modules[$cmid]->instance ?? 0), 'people' => count($list),
                'median' => timespent::median_of($list)];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(courseid) FROM {' . timetrack::TABLE_DAY . '}');
    }
}
