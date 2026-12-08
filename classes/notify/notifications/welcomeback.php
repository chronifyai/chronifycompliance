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

use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\notify\item;

/**
 * Welcome back: to a learner who opens a course again after 30 days away, with where they stopped. Once per return.
 * Uses measured time, so it works from the day time tracking started.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class welcomeback extends learner_base {
    /** @var int Days away. */
    public const DAYS = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'welcomeback';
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
        return ['firstname', 'course', 'link'];
    }

    /**
     * Learners active in a course today after 30 days without any time in it, who were there before that.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $today = timetrack::day($now);
        $since = timetrack::day($now - self::DAYS * DAYSECS);
        $rows = $DB->get_recordset_sql(
            "SELECT DISTINCT t.userid, t.courseid
               FROM {local_chronifycompliance_timeday} t
              WHERE t.day = :today AND t.courseid > 0
                AND NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_timeday} b WHERE b.userid = t.userid
                                AND b.courseid = t.courseid AND b.day >= :since AND b.day < :today2)
                AND EXISTS (SELECT 1 FROM {local_chronifycompliance_timeday} e WHERE e.userid = t.userid
                            AND e.courseid = t.courseid AND e.day < :since2)",
            ['today' => $today, 'today2' => $today, 'since' => $since, 'since2' => $since]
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
                'wb' . $row->courseid . ':' . $today,
                [(int) $row->userid],
                ['course' => $names[(int) $row->courseid] ?? ''],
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
        return self::example($user, []);
    }
}
