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
 * Certificate lapses soon: 30 days before a completion or certificate expires, to its holder. Once.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certlapse extends learner_base {
    /** @var int Days before it lapses. */
    public const DAYS = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'certlapse';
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
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'duedate', 'link'];
    }

    /**
     * Certificates lapsing within 30 days.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_cert',
            'pass = :pass AND expires > :now AND expires <= :until',
            ['pass' => dataset::get_complete_pass('certifications'), 'now' => $now, 'until' => $now + self::DAYS * DAYSECS],
            '',
            'id, certkey, name, courseid, userid, expires'
        );
        $items = [];
        foreach ($rows as $row) {
            if (!self::covers($settings, (int) $row->courseid)) {
                continue;
            }
            $items[] = new item(
                'c' . $row->certkey . ':' . $row->expires,
                [(int) $row->userid],
                ['course' => format_string($row->name), 'duedate' => self::date((int) $row->expires)],
                self::course_url((int) $row->courseid),
                1,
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
        return self::example($user, ['duedate' => self::date(time() + 30 * DAYSECS)]);
    }

    /**
     * Certificates lapsing within 30 days.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $count = count($this->find([], $now));
        return ['value' => $count, 'display' => (string) $count];
    }
}
