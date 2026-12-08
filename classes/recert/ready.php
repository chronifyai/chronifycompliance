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

use local_chronifycompliance\data\dataset;

/**
 * Ready to take it again: people of a course who completed it and whose renewal has lapsed or lapses within 60 days,
 * from the Certifications data. People reset since the data was loaded are left out.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ready {
    /** @var int Days ahead a renewal may lapse. */
    public const DAYS = 60;

    /**
     * Condition and parameters.
     *
     * @param int $courseid
     * @param int $now
     * @return array [where, params]
     */
    private static function where(int $courseid, int $now): array {
        return ["c.pass = :pass AND c.certkey = :key AND c.expires > 0 AND c.expires <= :until
                 AND NOT EXISTS (SELECT 1 FROM {" . history::TABLE . "} h
                                  WHERE h.courseid = :hcourse AND h.userid = c.userid AND h.undone = 0
                                    AND h.timecompleted >= c.timecompleted)",
            ['pass' => dataset::get_complete_pass('certifications'), 'key' => 'c' . $courseid,
                'until' => $now + self::DAYS * DAYSECS, 'hcourse' => $courseid]];
    }

    /**
     * People ready to take it again, the soonest lapse first.
     *
     * @param int $courseid
     * @param int $now
     * @param int $limit 0 for all.
     * @return \stdClass[] userid, timecompleted, expires
     */
    public static function people(int $courseid, int $now, int $limit = 0): array {
        global $DB;
        [$where, $params] = self::where($courseid, $now);
        return array_values($DB->get_records_sql(
            "SELECT c.id, c.userid, c.timecompleted, c.expires
               FROM {local_chronifycompliance_cert} c
              WHERE {$where}
           ORDER BY c.expires, c.id",
            $params,
            0,
            $limit
        ));
    }

    /**
     * How many people are ready to take it again.
     *
     * @param int $courseid
     * @param int $now
     * @return int
     */
    public static function count(int $courseid, int $now): int {
        global $DB;
        [$where, $params] = self::where($courseid, $now);
        return (int) $DB->count_records_sql("SELECT COUNT(1) FROM {local_chronifycompliance_cert} c WHERE {$where}", $params);
    }
}
