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

use local_chronifycompliance\content\finder;
use local_chronifycompliance\notify\item;

/**
 * Content health this week: on Monday, to administrators, how many activities became dead ends, started losing
 * learners or have a question most get wrong in the last 7 days, and the courses with most. Skipped when there are none.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class contentadmin extends admin_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'contentadmin';
    }

    /**
     * Weekly.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::WEEKLY;
    }

    /**
     * Monday at 8:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 8, 'weekday' => 1] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'count', 'courses', 'link'];
    }

    /**
     * One item for the week.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(contentteacher::KINDS, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql_menu(
            "SELECT courseid, COUNT(1) FROM {" . finder::TABLE . "}
              WHERE kind {$insql} AND timecreated >= :since
           GROUP BY courseid ORDER BY COUNT(1) DESC, courseid",
            $params + ['since' => $now - 7 * DAYSECS]
        );
        if (!$rows) {
            return [];
        }
        $names = [];
        foreach (array_slice(array_keys($rows), 0, 3, true) as $courseid) {
            $name = $DB->get_field('course', 'fullname', ['id' => $courseid]);
            if ($name !== false) {
                $names[] = format_string($name) . ' (' . $rows[$courseid] . ')';
            }
        }
        return [new item('w' . date('oW', $now), self::admins(), ['count' => array_sum($rows),
            'courses' => implode(', ', $names)], new \moodle_url('/local/chronifycompliance/completion.php'))];
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item('sample', [(int) $user->id], ['count' => 6, 'courses' => get_string(
            'notify:contentadmin:examplecourses',
            self::C
        )], new \moodle_url('/local/chronifycompliance/completion.php'));
    }
}
