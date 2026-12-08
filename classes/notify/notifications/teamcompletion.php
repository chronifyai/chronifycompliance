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

/**
 * Team completions: on the first day of the month, to each manager, how many courses their team completed last month.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teamcompletion extends manager_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'teamcompletion';
    }

    /**
     * Monthly.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::MONTHLY;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'count', 'month', 'link'];
    }

    /**
     * Last month's completions per manager.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $tz = \core_date::get_server_timezone_object();
        $start = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->modify('first day of last month')->setTime(0, 0);
        $end = $start->modify('+1 month');
        $items = [];
        foreach (self::managers() as $userid => $paths) {
            [$team, $params] = self::in_team($paths, 'c.courseid');
            $count = $DB->count_records_sql(
                "SELECT COUNT(1) FROM {" . \local_chronifycompliance\data\datasets\activity::TABLE_COMPL . "} c
                  WHERE c.timecompleted >= :since AND c.timecompleted < :until AND {$team}",
                $params + ['since' => $start->getTimestamp(), 'until' => $end->getTimestamp()]
            );
            if ($count) {
                $items[] = new item(
                    'tc' . $start->format('Y-m'),
                    [$userid],
                    ['count' => $count,
                    'month' => userdate($start->getTimestamp(), '%B %Y')],
                    new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'courseprogress'])
                );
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
        return new item(
            'sample',
            [(int) $user->id],
            ['count' => 38, 'month' => userdate(time(), '%B %Y')],
            new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'courseprogress'])
        );
    }
}
