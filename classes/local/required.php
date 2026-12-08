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
 * Required training: the courses people must finish, set per course by the administrator for the Overdue training
 * report. Each course is due a number of days after enrolment, or by a fixed date, and can also name a cohort whose
 * members must take it even when they are not enrolled yet. Kept in one plugin setting as course id => rule.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class required {
    /** @var string Setting name. */
    public const SETTING = 'required';
    /** @var int Longest time to finish, in days. */
    public const MAX_DAYS = 3650;

    /**
     * Required courses.
     *
     * @return array Course id => ['days' => int, 'date' => int, 'cohortid' => int]; days or date is set.
     */
    public static function get(): array {
        $value = json_decode((string) get_config('local_chronifycompliance', self::SETTING), true);
        $out = [];
        foreach (is_array($value) ? $value : [] as $courseid => $rule) {
            $rule = self::clean(is_array($rule) ? $rule : []);
            if ((int) $courseid > 0 && $rule) {
                $out[(int) $courseid] = $rule;
            }
        }
        return $out;
    }

    /**
     * Set the rules of courses; a rule without days or date removes the course.
     *
     * @param array $rules Course id => ['days' => int, 'date' => int, 'cohortid' => int].
     */
    public static function set(array $rules): void {
        $all = self::get();
        foreach ($rules as $courseid => $rule) {
            $rule = self::clean(is_array($rule) ? $rule : []);
            if ($rule) {
                $all[(int) $courseid] = $rule;
            } else {
                unset($all[(int) $courseid]);
            }
        }
        ksort($all);
        set_config(self::SETTING, json_encode($all), 'local_chronifycompliance');
    }

    /**
     * Due date for one person.
     *
     * @param array $rule A rule from get().
     * @param int $start When the person was enrolled or joined the cohort.
     * @return int
     */
    public static function due(array $rule, int $start): int {
        if (!empty($rule['date'])) {
            return (int) $rule['date'];
        }
        return $start + (int) $rule['days'] * DAYSECS;
    }

    /**
     * A rule with only valid values, or an empty array when it sets no due date.
     *
     * @param array $rule
     * @return array
     */
    private static function clean(array $rule): array {
        $days = max(0, min(self::MAX_DAYS, (int) ($rule['days'] ?? 0)));
        $date = max(0, (int) ($rule['date'] ?? 0));
        if (!$days && !$date) {
            return [];
        }
        return ['days' => $date ? 0 : $days, 'date' => $date, 'cohortid' => max(0, (int) ($rule['cohortid'] ?? 0))];
    }
}
