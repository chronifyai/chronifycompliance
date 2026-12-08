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
 * Team summary: Monday morning, to each manager, how many in their team are overdue and how many are due within
 * 14 days. Skips a manager whose team has nothing due.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teamsummary extends manager_base {
    /** @var int Days ahead counted as due soon. */
    public const DAYS = 14;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'teamsummary';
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
     * Defaults: Monday 7:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 7, 'weekday' => 1] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'overdue', 'duesoon', 'link'];
    }

    /**
     * One summary per manager and week.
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
            $counts = $DB->get_record_sql(
                "SELECT COALESCE(SUM(CASE WHEN o.due < :now1 THEN 1 ELSE 0 END), 0) AS overdue,
                        COALESCE(SUM(CASE WHEN o.due >= :now2 AND o.due < :soon THEN 1 ELSE 0 END), 0) AS duesoon
                   FROM {local_chronifycompliance_odue} o
                  WHERE o.pass = :pass AND o.timecompleted = 0 AND {$team}",
                $params + ['pass' => $pass, 'now1' => $now, 'now2' => $now, 'soon' => $now + self::DAYS * DAYSECS]
            );
            if ((int) $counts->overdue + (int) $counts->duesoon === 0) {
                continue;
            }
            $items[] = new item('t' . date('oW', $now), [$userid], ['overdue' => (int) $counts->overdue,
                'duesoon' => (int) $counts->duesoon], self::report_url());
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
        return new item('sample', [(int) $user->id], ['overdue' => 6, 'duesoon' => 14], self::report_url());
    }
}
