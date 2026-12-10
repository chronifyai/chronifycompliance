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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\fix\fix_log;

/**
 * Tool: what was fixed through the plugin, by whom, and whether it was undone.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fix_history extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'fix_history';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Fixes made through the plugin, newest first: the day, the check, the course, the kind of fix, who  ' .
            'made it and whether it was undone.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_PROBLEMS;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        $where = '1 = 1';
        $params = [];
        if (!$context->scope->site) {
            if (!$context->scope->covers_courses()) {
                return result::unavailable();
            }
            [$where, $params] = $context->scope->course_sql('l.courseid');
            $where .= ' AND l.courseid <> :siteid';
            $params['siteid'] = SITEID;
        }
        $records = $DB->get_records_sql(
            "SELECT l.id, l.courseid, l.checkid, l.fixtype, l.userid, l.timecreated, l.undone, c.fullname
               FROM {" . fix_log::TABLE . "} l LEFT JOIN {course} c ON c.id = l.courseid
              WHERE {$where} ORDER BY l.timecreated DESC, l.id DESC",
            $params,
            0,
            1000
        );
        $rows = [];
        foreach ($records as $l) {
            $check = check_registry::get_check((string) $l->checkid);
            $rows[] = ['day' => self::day((int) $l->timecreated), 'check' => $check ? $check->get_name() : (string) $l->checkid,
                'course' => (int) $l->courseid === SITEID || !$l->fullname ? 'Site' : format_string($l->fullname),
                'fix' => (string) $l->fixtype, 'by' => $context->name((object) ['id' => (int) $l->userid]),
                    'undone' => (bool) $l->undone];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['fixes' => count($rows), 'undone' => count(array_filter($rows, fn($x) => $x['undone']))];
        $r->source(get_string('nav:completion', 'local_chronifycompliance'), context::url('completion.php'));
        return $r;
    }
}
