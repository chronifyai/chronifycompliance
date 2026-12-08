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
 * Required training due soon: 14 days and 7 days before the due date and on the day, to learners who must take a
 * required course and have not finished it. Up to 3 per course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class duesoon extends learner_base {
    /** @var int[] Days before the due date when it is told; each is a level. */
    public const DAYS = [14, 7, 0];

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'duesoon';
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
     * Defaults: three per course.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['limit' => 3] + parent::default_settings();
    }

    /**
     * Limits.
     *
     * @return int[]
     */
    public function get_limit_choices(): array {
        return [1, 2, 3];
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'duedate', 'duein', 'progress', 'link'];
    }

    /**
     * Required courses due within 14 days, one level per window.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $today = usergetmidnight($now, \core_date::get_server_timezone());
        $rows = $DB->get_records_select(
            'local_chronifycompliance_odue',
            'pass = :pass AND kind = :kind AND timecompleted = 0 AND due >= :today AND due < :until',
            ['pass' => dataset::get_complete_pass('overdue'), 'kind' => 'required', 'today' => $today,
                'until' => $today + (max(self::DAYS) + 1) * DAYSECS],
            '',
            'id, courseid, userid, name, due, progress'
        );
        $items = [];
        foreach ($rows as $row) {
            if (!self::covers($settings, (int) $row->courseid)) {
                continue;
            }
            $days = (int) floor(((int) $row->due - $today) / DAYSECS);
            $level = count(array_filter(self::DAYS, fn($d) => $days <= $d));
            $items[] = new item(
                'd' . $row->courseid . ':' . $row->due,
                [(int) $row->userid],
                ['course' => format_string($row->name), 'duedate' => self::date((int) $row->due),
                    'duein' => self::due_in($days), 'progress' => max(0, (int) $row->progress)],
                self::course_url((int) $row->courseid),
                $level,
                (int) $row->courseid
            );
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
        return self::example($user, ['duedate' => self::date(time() + 7 * DAYSECS), 'duein' => self::due_in(7),
            'progress' => 35]);
    }

    /**
     * When it is due, in words.
     *
     * @param int $days
     * @return string
     */
    private static function due_in(int $days): string {
        return $days <= 0 ? get_string('notify:duesoon:today', self::C) : get_string('notify:duesoon:indays', self::C, $days);
    }
}
