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

namespace local_chronifycompliance\local;

/**
 * Renewal periods: how many months a course completion stays valid, set per course by the administrator for the
 * Certifications and renewals report. Kept in one plugin setting as course id => months.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renewals {
    /** @var string Setting name. */
    public const SETTING = 'renewals';
    /** @var int Longest renewal period, in months. */
    public const MAX_MONTHS = 120;

    /**
     * Renewal periods.
     *
     * @return int[] Course id => months.
     */
    public static function get(): array {
        $value = json_decode((string) get_config('local_chronifycompliance', self::SETTING), true);
        $out = [];
        foreach (is_array($value) ? $value : [] as $courseid => $months) {
            if ((int) $courseid > 0 && (int) $months > 0) {
                $out[(int) $courseid] = min(self::MAX_MONTHS, (int) $months);
            }
        }
        return $out;
    }

    /**
     * Set the renewal period of courses; 0 removes it.
     *
     * @param int[] $months Course id => months.
     */
    public static function set(array $months): void {
        $all = self::get();
        foreach ($months as $courseid => $value) {
            $value = max(0, min(self::MAX_MONTHS, (int) $value));
            if ($value > 0) {
                $all[(int) $courseid] = $value;
            } else {
                unset($all[(int) $courseid]);
            }
        }
        ksort($all);
        set_config(self::SETTING, json_encode($all), 'local_chronifycompliance');
    }

    /**
     * Expiry of a completion.
     *
     * @param int $timecompleted
     * @param int $months
     * @return int
     */
    public static function expiry(int $timecompleted, int $months): int {
        return (new \DateTime('@' . $timecompleted))->setTimezone(\core_date::get_server_timezone_object())
            ->modify('+' . $months . ' months')->getTimestamp();
    }
}
