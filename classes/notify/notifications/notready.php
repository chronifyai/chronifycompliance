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
use local_chronifycompliance\data\datasets\readiness;
use local_chronifycompliance\notify\item;

/**
 * Course starts soon and is not ready: 7 days before the start, to the teachers and course creators of a course with
 * readiness items still open. Once.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notready extends teacher_base {
    /** @var int Days before the start. */
    public const DAYS = 7;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'notready';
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
     * Who gets it.
     *
     * @return string
     */
    public function get_who(): string {
        return get_string('notify:notready:who', self::C);
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'days', 'gaps', 'link'];
    }

    /**
     * Courses starting within 7 days with items open, to their teachers and course creators.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_records_select(
            readiness::TABLE,
            'pass = :pass AND state = :state AND gaps > 0 AND startdate > :now AND startdate <= :soon',
            ['pass' => dataset::get_complete_pass('readiness'), 'state' => readiness::SOON, 'now' => $now,
                'soon' => $now + self::DAYS * DAYSECS],
            '',
            'id, courseid, startdate, gaps'
        );
        $found = [];
        foreach ($rows as $row) {
            $found[(int) $row->courseid] = ['key' => 'r' . $row->courseid . ':' . $row->startdate,
                'a' => ['days' => max(1, (int) ceil(((int) $row->startdate - $now) / DAYSECS)), 'gaps' => (int) $row->gaps]];
        }
        $items = self::to_teachers($settings, $found);
        // Course creators of the course's category.
        foreach ($items as $item) {
            $context = \context_course::instance($item->courseid, IGNORE_MISSING);
            if ($context) {
                $creators = get_users_by_capability($context->get_parent_context(), 'moodle/course:create', 'u.id');
                $item->userids = array_values(array_unique(array_merge($item->userids, array_map(
                    'intval',
                    array_keys($creators)
                ))));
            }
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
        return self::example($user, ['days' => 7, 'gaps' => 3]);
    }
}
