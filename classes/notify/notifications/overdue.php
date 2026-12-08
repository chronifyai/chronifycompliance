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
 * Overdue required training: the day after the due date, then weekly, to learners who are overdue, a lapsed renewal
 * included. Up to 4 reminders.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overdue extends learner_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'overdue';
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
     * Defaults: four reminders.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['limit' => 4] + parent::default_settings();
    }

    /**
     * Limits.
     *
     * @return int[]
     */
    public function get_limit_choices(): array {
        return [1, 2, 4, 8];
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'duedate', 'progress', 'link'];
    }

    /**
     * Required training past its due date and lapsed renewals; the level rises every week.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $today = usergetmidnight($now, \core_date::get_server_timezone());
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_odue',
            'pass = :pass AND timecompleted = 0 AND due < :today',
            ['pass' => dataset::get_complete_pass('overdue'), 'today' => $today],
            '',
            'id, courseid, userid, kind, name, due, progress'
        );
        $items = [];
        foreach ($rows as $row) {
            if (!self::covers($settings, (int) $row->courseid)) {
                continue;
            }
            $days = (int) floor(($today - (int) $row->due) / DAYSECS);
            $key = 'o' . $row->kind . $row->courseid . ':' . substr(sha1($row->name), 0, 8);
            $items[] = new item(
                $key,
                [(int) $row->userid],
                ['course' => format_string($row->name),
                'duedate' => self::date((int) $row->due), 'progress' => max(0, (int) $row->progress)],
                self::course_url((int) $row->courseid),
                1 + intdiv($days, 7),
                (int) $row->courseid
            );
        }
        $rows->close();
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['duedate' => self::date(time() - 3 * DAYSECS), 'progress' => 40]);
    }

    /**
     * Overdue learners.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $count = count($this->find([], $now));
        return ['value' => $count, 'display' => (string) $count];
    }
}
