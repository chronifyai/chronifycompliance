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

namespace local_chronifycompliance\notify;

/**
 * When a notification is due: right away, daily at an hour, weekly on a day and hour, monthly or quarterly. Times are
 * in the site time zone.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule {
    /**
     * The latest time the notification should have run at or before now, 0 for right away.
     *
     * @param string $schedule notification::NOW and the others.
     * @param array $settings hour and weekday.
     * @param int $now
     * @return int
     */
    public static function last_slot(string $schedule, array $settings, int $now): int {
        if ($schedule === notification::NOW) {
            return 0;
        }
        $tz = \core_date::get_server_timezone_object();
        $date = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $hour = max(0, min(23, (int) ($settings['hour'] ?? 8)));
        $slot = $date->setTime($hour, 0);
        switch ($schedule) {
            case notification::DAILY:
                if ($slot > $date) {
                    $slot = $slot->modify('-1 day');
                }
                break;
            case notification::WEEKLY:
                $weekday = max(1, min(7, (int) ($settings['weekday'] ?? 1)));
                $slot = $slot->modify('-' . (((int) $slot->format('N') - $weekday + 7) % 7) . ' days');
                if ($slot > $date) {
                    $slot = $slot->modify('-7 days');
                }
                break;
            case notification::MONTHLY:
                $slot = $slot->modify('first day of this month');
                if ($slot > $date) {
                    $slot = $slot->modify('first day of last month');
                }
                break;
            default:
                $month = (int) $slot->format('n');
                $slot = $slot->setDate((int) $slot->format('Y'), $month - (($month - 1) % 3), 1);
                if ($slot > $date) {
                    $slot = $slot->modify('-3 months');
                }
        }
        return $slot->getTimestamp();
    }

    /**
     * The next time the notification runs after now.
     *
     * @param string $schedule
     * @param array $settings
     * @param int $now
     * @return int 0 for right away.
     */
    public static function next_slot(string $schedule, array $settings, int $now): int {
        if ($schedule === notification::NOW) {
            return 0;
        }
        $last = self::last_slot($schedule, $settings, $now);
        $step = match ($schedule) {
            notification::DAILY => '+1 day',
            notification::WEEKLY => '+7 days',
            notification::MONTHLY => '+1 month',
            default => '+3 months',
        };
        $tz = \core_date::get_server_timezone_object();
        return (new \DateTimeImmutable('@' . $last))->setTimezone($tz)->modify($step)->getTimestamp();
    }

    /**
     * Whether a notification is due now.
     *
     * @param string $schedule
     * @param array $settings
     * @param int $lastrun
     * @param int $now
     * @return bool
     */
    public static function due(string $schedule, array $settings, int $lastrun, int $now): bool {
        if ($schedule === notification::NOW) {
            return true;
        }
        return $lastrun < self::last_slot($schedule, $settings, $now);
    }

    /**
     * Whether a time falls on Saturday or Sunday in the site time zone.
     *
     * @param int $time
     * @return bool
     */
    public static function weekend(int $time): bool {
        $tz = \core_date::get_server_timezone_object();
        return (int) (new \DateTimeImmutable('@' . $time))->setTimezone($tz)->format('N') >= 6;
    }
}
