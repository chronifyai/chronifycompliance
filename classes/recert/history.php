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

namespace local_chronifycompliance\recert;

/**
 * Past completions kept when a course was opened again for renewal, for audits.
 *
 * Rows are written only by the fixer (fix\completion_reset), never by pages.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_recert';
    /** @var string Reset by the nightly task (Reset when due). */
    public const DUE = 'due';
    /** @var string Reset by an administrator (Reset now). */
    public const NOW = 'now';

    /**
     * Past completions of a course, newest reset first, undone ones left out.
     *
     * @param int $courseid
     * @param int $limit 0 for all.
     * @return \stdClass[]
     */
    public static function for_course(int $courseid, int $limit = 0): array {
        global $DB;
        return array_values($DB->get_records(
            self::TABLE,
            ['courseid' => $courseid, 'undone' => 0],
            'timereset DESC, id DESC',
            '*',
            0,
            $limit
        ));
    }

    /**
     * How many past completions a course keeps.
     *
     * @param int $courseid
     * @return int
     */
    public static function count_course(int $courseid): int {
        global $DB;
        return $DB->count_records(self::TABLE, ['courseid' => $courseid, 'undone' => 0]);
    }

    /**
     * Past completions of one person, newest reset first.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    public static function for_user(int $userid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['userid' => $userid, 'undone' => 0], 'timereset DESC, id DESC'));
    }

    /**
     * The last reset of each course with Reset when due or Reset now: time and number of people.
     *
     * @return array course id => [time, people]
     */
    public static function last_resets(): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT courseid, MAX(timereset) AS last
               FROM {" . self::TABLE . "}
              WHERE undone = 0
           GROUP BY courseid"
        );
        $out = [];
        foreach ($rows as $row) {
            // People reset on that day.
            $day = usergetmidnight((int) $row->last);
            $people = $DB->count_records_select(
                self::TABLE,
                'courseid = :courseid AND undone = 0 AND timereset >= :from AND timereset < :to',
                ['courseid' => $row->courseid, 'from' => $day, 'to' => $day + DAYSECS]
            );
            $out[(int) $row->courseid] = ['time' => (int) $row->last, 'people' => $people];
        }
        return $out;
    }

    /**
     * Resets since a time that are still in force, for Your training is open again.
     *
     * @param int $since
     * @return \stdClass[]
     */
    public static function since(int $since): array {
        global $DB;
        return array_values($DB->get_records_select(
            self::TABLE,
            'timereset >= :since AND undone = 0',
            ['since' => $since],
            'id',
            'id, courseid, userid, timereset'
        ));
    }

    /**
     * Remove the rows of a deleted course.
     *
     * @param int $courseid
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Remove the rows of a deleted person, and forget them as the one who reset.
     *
     * @param int $userid
     */
    public static function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
        $DB->set_field(self::TABLE, 'resetby', 0, ['resetby' => $userid]);
    }
}
