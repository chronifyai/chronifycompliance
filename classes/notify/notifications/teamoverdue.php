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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\notify\item;

/**
 * Team overdue: daily, to a manager when more people in their team become overdue on required training.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teamoverdue extends manager_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'teamoverdue';
    }

    /**
     * Daily.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Defaults: told up to 5 times as the number grows.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['limit' => 5] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'overdue', 'link'];
    }

    /**
     * Overdue people per manager; told again when the number grows.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $items = [];
        $pass = dataset::get_complete_pass('overdue');
        foreach (self::managers() as $userid => $paths) {
            [$team, $params] = self::in_team($paths, 'o.courseid');
            $count = $DB->count_records_sql(
                "SELECT COUNT(DISTINCT o.userid) FROM {local_chronifycompliance_odue} o
                  WHERE o.pass = :pass AND o.timecompleted = 0 AND o.due < :now AND {$team}",
                $params + ['pass' => $pass, 'now' => $now]
            );
            if ($count) {
                $items[] = new item('to', [$userid], ['overdue' => $count], self::report_url(), $count);
            }
        }
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item('sample', [(int) $user->id], ['overdue' => 6], self::report_url());
    }
}
