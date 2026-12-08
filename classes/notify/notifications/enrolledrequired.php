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
 * Enrolled in required training: when a learner gets a required course, what it is and when it is due. The first
 * run only notes the required training already there.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrolledrequired extends learner_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'enrolledrequired';
    }

    /**
     * Right away.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::NOW;
    }

    /**
     * Told when it appears.
     *
     * @return bool
     */
    public function is_change(): bool {
        return true;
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
     * Required training not finished yet.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_odue',
            'pass = :pass AND kind = :kind AND timecompleted = 0',
            ['pass' => dataset::get_complete_pass('overdue'), 'kind' => 'required'],
            '',
            'id, courseid, userid, name, due'
        );
        $items = [];
        foreach ($rows as $row) {
            if (self::covers($settings, (int) $row->courseid)) {
                $items[] = new item(
                    'e' . $row->userid . ':' . $row->courseid,
                    [(int) $row->userid],
                    ['course' => format_string($row->name), 'duedate' => self::date((int) $row->due)],
                    self::course_url((int) $row->courseid),
                    1,
                    (int) $row->courseid
                );
            }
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
}
