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

use local_chronifycompliance\notify\item;

/**
 * Broken links: daily, to the teachers of a course where the link check found links that do not work. Told again
 * when more break.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class brokenlinks extends teacher_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'brokenlinks';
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
        return ['firstname', 'course', 'count', 'link'];
    }

    /**
     * Courses with broken links.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_records_sql_menu(
            'SELECT courseid, COUNT(1) FROM {local_chronifycompliance_link} WHERE status = :broken GROUP BY courseid',
            ['broken' => 1]
        );
        $found = [];
        foreach ($rows as $courseid => $count) {
            $found[(int) $courseid] = ['key' => 'l' . $courseid, 'a' => ['count' => (int) $count], 'level' => (int) $count];
        }
        return self::to_teachers($settings, $found);
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['count' => 5]);
    }

    /**
     * Broken links.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        global $DB;
        $count = $DB->count_records('local_chronifycompliance_link', ['status' => 1]);
        return ['value' => $count, 'display' => (string) $count];
    }
}
