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
 * Completion confirmed: to a learner who finished a course in the last 2 days, so they know it is recorded. Once.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completionconfirmed extends learner_base {
    /** @var int Completions within these days are told. */
    public const DAYS = 2;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'completionconfirmed';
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
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'duedate', 'link'];
    }

    /**
     * Completions of the last 2 days.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_progress',
            'pass = :pass AND timecompleted >= :since',
            ['pass' => dataset::get_complete_pass('progress'), 'since' => $now - self::DAYS * DAYSECS],
            '',
            'id, userid, courseid, timecompleted'
        );
        $found = [];
        foreach ($rows as $row) {
            if (self::covers($settings, (int) $row->courseid)) {
                $found[] = $row;
            }
        }
        $rows->close();
        $names = self::names(array_map(fn($r) => (int) $r->courseid, $found));
        $items = [];
        foreach ($found as $row) {
            $items[] = new item(
                'cc' . $row->courseid,
                [(int) $row->userid],
                ['course' => $names[(int) $row->courseid] ?? '',
                'duedate' => self::date((int) $row->timecompleted)],
                self::course_url((int) $row->courseid),
                1,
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
        return self::example($user, ['duedate' => self::date(time())]);
    }
}
