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
 * Unanswered forum questions: daily, to the teachers of a course with discussions nobody answered for 3 days. Told
 * again when more questions wait.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unansweredforum extends teacher_base {
    /** @var int Days without an answer. */
    public const DAYS = 3;
    /** @var int Questions older than this are left out. */
    public const MAX_DAYS = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'unansweredforum';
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
     * Defaults: 9:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 9, 'limit' => 5] + parent::default_settings();
    }

    /**
     * Limits.
     *
     * @return int[]
     */
    public function get_limit_choices(): array {
        return [5];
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
     * Courses with questions waiting, told again when the number grows.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_records_sql_menu(
            'SELECT courseid, COUNT(1) FROM {local_chronifycompliance_fpost}
              WHERE pass = :pass AND isstart = 1 AND replytime = 0 AND created <= :before AND created >= :after
           GROUP BY courseid',
            ['pass' => dataset::get_complete_pass('forums'), 'before' => $now - self::DAYS * DAYSECS,
                'after' => $now - self::MAX_DAYS * DAYSECS]
        );
        $found = [];
        foreach ($rows as $courseid => $count) {
            $found[(int) $courseid] = ['key' => 'q' . $courseid, 'a' => ['count' => (int) $count], 'level' => (int) $count];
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
        return self::example($user, ['count' => 4]);
    }

    /**
     * Questions waiting.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $count = array_sum(array_map(fn($i) => $i->a['count'], $this->find([], $now)));
        return ['value' => $count, 'display' => (string) $count];
    }
}
