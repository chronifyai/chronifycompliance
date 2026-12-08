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
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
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
    /** @var string Config: courses where Reset when due is on, and when (JSON course id => before or day). */
    public const RESET_SETTING = 'renewalreset';
    /** @var string Reset a set number of days before the renewal lapses. */
    public const BEFORE = 'before';
    /** @var string Reset on the day the renewal lapses. */
    public const ONDAY = 'day';
    /** @var int Days before the renewal lapses for BEFORE. */
    public const LEAD_DAYS = 30;

    /**
     * Courses where Reset when due is on, with when.
     *
     * @return array course id => before or day
     */
    public static function resets(): array {
        $value = json_decode((string) get_config('local_chronifycompliance', self::RESET_SETTING), true);
        $out = [];
        foreach (is_array($value) ? $value : [] as $courseid => $mode) {
            if ((int) $courseid > 0 && in_array($mode, [self::BEFORE, self::ONDAY], true)) {
                $out[(int) $courseid] = $mode;
            }
        }
        return $out;
    }

    /**
     * Turn Reset when due on or off for courses. Off when the mode is empty.
     *
     * @param array $modes course id => before, day or ''
     */
    public static function set_resets(array $modes): void {
        $all = self::resets();
        foreach ($modes as $courseid => $mode) {
            if (in_array($mode, [self::BEFORE, self::ONDAY], true)) {
                $all[(int) $courseid] = $mode;
            } else {
                unset($all[(int) $courseid]);
            }
        }
        ksort($all);
        set_config(self::RESET_SETTING, json_encode($all), 'local_chronifycompliance');
    }

    /**
     * Seconds before the renewal lapses that a reset happens.
     *
     * @param string $mode before or day
     * @return int
     */
    public static function lead(string $mode): int {
        return $mode === self::ONDAY ? 0 : self::LEAD_DAYS * DAYSECS;
    }
}
