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
 * Grading backlog: daily at 4:00 PM, to the teachers of a course with work waiting a grade for over 7 days. Once a
 * week per course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingbacklog extends teacher_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'gradingbacklog';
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
     * Defaults: 4:00 PM.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 16] + parent::default_settings();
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
     * Courses with work waiting over a week, keyed by week so each is told at most once a week.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_records_sql_menu(
            'SELECT courseid, SUM(week) FROM {local_chronifycompliance_gwait} WHERE pass = :pass GROUP BY courseid
             HAVING SUM(week) > 0',
            ['pass' => dataset::get_complete_pass('grading')]
        );
        $found = [];
        foreach ($rows as $courseid => $count) {
            $found[(int) $courseid] = ['key' => 'g' . $courseid . ':' . date('oW', $now), 'a' => ['count' => (int) $count],
                'url' => new \moodle_url('/grade/report/grader/index.php', ['id' => $courseid])];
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
        return self::example($user, ['count' => 23]);
    }

    /**
     * Work waiting over a week.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        global $DB;
        $count = (int) $DB->get_field_sql(
            'SELECT SUM(week) FROM {local_chronifycompliance_gwait} WHERE pass = :pass',
            ['pass' => dataset::get_complete_pass('grading')]
        );
        return ['value' => $count, 'display' => (string) $count];
    }
}
