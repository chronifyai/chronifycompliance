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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;

/**
 * Notifications for managers: people with the Manager role in a category (their team is the learners of its courses,
 * subcategories included) or for the whole site.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class manager_base extends notification {
    /**
     * Receiver.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::MANAGER;
    }

    /**
     * Who gets it.
     *
     * @return string
     */
    public function get_who(): string {
        return get_string('notify:who:managers', self::C);
    }

    /**
     * Managers and the context paths their team is in.
     *
     * @return array User id => context paths ('/1' for the whole site).
     */
    public static function managers(): array {
        global $DB;
        $roles = array_keys(get_archetype_roles('manager'));
        if (!$roles) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_sql(
            "SELECT ra.id, ra.userid, ctx.path
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel IN (:system, :category)
               JOIN {user} u ON u.id = ra.userid AND u.deleted = 0 AND u.suspended = 0
              WHERE ra.roleid {$insql}",
            $params + ['system' => CONTEXT_SYSTEM, 'category' => CONTEXT_COURSECAT]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->userid][] = $row->path;
        }
        $rows->close();
        return $out;
    }

    /**
     * SQL matching courses in a manager's team, by the course context.
     *
     * @param string[] $paths
     * @param string $courseid Column with the course id.
     * @return array [sql, params]
     */
    protected static function in_team(array $paths, string $courseid): array {
        global $DB;
        if (in_array('/' . SYSCONTEXTID, $paths, true)) {
            return ['1 = 1', []];
        }
        static $n = 0;
        $ors = [];
        $params = [];
        foreach ($paths as $path) {
            $n++;
            $ors[] = $DB->sql_like('tc.path', ':tp' . $n);
            $params['tp' . $n] = $path . '/%';
        }
        return ["EXISTS (SELECT 1 FROM {context} tc WHERE tc.contextlevel = :tcl AND tc.instanceid = {$courseid}
                AND (" . implode(' OR ', $ors) . '))', $params + ['tcl' => CONTEXT_COURSE]];
    }

    /**
     * The report most managers need, the overdue training.
     *
     * @return \moodle_url
     */
    protected static function report_url(): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'overduetraining']);
    }
}
