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
 * Team certificates lapsing: weekly, to a manager whose team has certificates lapsing within 30 days.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teamlapsing extends manager_base {
    /** @var int Days ahead. */
    public const DAYS = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'teamlapsing';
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
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'count', 'link'];
    }

    /**
     * Certificates lapsing within 30 days per manager, one per week.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $items = [];
        $pass = dataset::get_complete_pass('certifications');
        foreach (self::managers() as $userid => $paths) {
            [$team, $params] = self::in_team($paths, 'c.courseid');
            $count = $DB->count_records_sql(
                "SELECT COUNT(1) FROM {local_chronifycompliance_cert} c
                  WHERE c.pass = :pass AND c.expires > :now AND c.expires <= :until AND {$team}",
                $params + ['pass' => $pass, 'now' => $now, 'until' => $now + self::DAYS * DAYSECS]
            );
            if ($count) {
                $items[] = new item(
                    'tl' . date('oW', $now),
                    [$userid],
                    ['count' => $count],
                    new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'certifications'])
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
            ['count' => 9],
            new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'certifications'])
        );
    }
}
