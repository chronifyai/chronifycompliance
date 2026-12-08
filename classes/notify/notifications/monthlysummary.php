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
use local_chronifycompliance\score\health_score;

/**
 * Monthly summary: on the first day of the month, the health score, open critical problems, what was fixed and what
 * notifications were sent last month, to site administrators.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class monthlysummary extends admin_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'monthlysummary';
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
        return ['firstname', 'month', 'score', 'critical', 'fixed', 'sent', 'link'];
    }

    /**
     * Last month's summary, one per month.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        return [new item(
            'm' . date('Y-m', $now),
            self::admins(),
            self::values($now),
            new \moodle_url('/local/chronifycompliance/index.php')
        )];
    }

    /**
     * Values for the words.
     *
     * @param int $now
     * @return array
     */
    private static function values(int $now): array {
        global $DB;
        $tz = \core_date::get_server_timezone_object();
        $start = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->modify('first day of last month')->setTime(0, 0);
        $end = $start->modify('+1 month');
        $range = ['since' => $start->getTimestamp(), 'until' => $end->getTimestamp()];
        $score = health_score::site();
        return [
            'month' => userdate($start->getTimestamp(), '%B %Y'),
            'score' => $score->overall ?? '-',
            'critical' => array_sum(array_map(fn($p) => (int) $p->critical, (array) ($score->packs ?? []))),
            'fixed' => $DB->count_records_select(
                \local_chronifycompliance\persistent\fixlog_record::TABLE,
                'timecreated >= :since AND timecreated < :until AND (timeundone IS NULL OR timeundone = 0)',
                $range
            ),
            'sent' => (int) $DB->get_field_sql('SELECT SUM(sent) FROM {' . \local_chronifycompliance\notify\sender::TABLE_LOG
                . '} WHERE timecreated >= :since AND timecreated < :until', $range),
        ];
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item('sample', [(int) $user->id], self::values(time()), new \moodle_url('/local/chronifycompliance/index.php'));
    }
}
