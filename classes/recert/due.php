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
use local_chronifycompliance\local\renewals;

/**
 * Who is due to have a course opened again for renewal.
 *
 * The nightly task reads course completions (background work); pages read the Certifications data.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class due {
    /** @var int Days the preview looks ahead. */
    public const PREVIEW_DAYS = 30;

    /**
     * People of a course whose reset is due now, from course completions (for the nightly task).
     *
     * @param int $courseid
     * @param int $months Renewal period.
     * @param string $mode renewals::BEFORE or renewals::ONDAY
     * @param int $now
     * @return array user id => renewal lapses
     */
    public static function now(int $courseid, int $months, string $mode, int $now): array {
        global $DB;
        $lead = renewals::lead($mode);
        // A completion older than the period plus a day at most is due; read only those that can be.
        $rows = $DB->get_recordset_select(
            'course_completions',
            'course = :course AND timecompleted > 0 AND timecompleted <= :latest',
            ['course' => $courseid, 'latest' => $now + $lead - ($months * 28 * DAYSECS)],
            '',
            'id, userid, timecompleted'
        );
        $out = [];
        foreach ($rows as $row) {
            $expires = renewals::expiry((int) $row->timecompleted, $months);
            if ($expires - $lead <= $now) {
                $out[(int) $row->userid] = $expires;
            }
        }
        $rows->close();
        return $out;
    }

    /**
     * Who would be reset in the next days, from the Certifications data (for pages).
     *
     * @param int $courseid
     * @param string $mode renewals::BEFORE or renewals::ONDAY
     * @param int $now
     * @param int $days
     * @return \stdClass[] userid, timecompleted, expires, reset (the time of the reset, now when it is tonight)
     */
    public static function preview(int $courseid, string $mode, int $now, int $days = self::PREVIEW_DAYS): array {
        global $DB;
        $lead = renewals::lead($mode);
        $rows = $DB->get_records_select(
            'local_chronifycompliance_cert',
            'pass = :pass AND certkey = :key AND expires > 0 AND expires <= :until',
            ['pass' => dataset::get_complete_pass('certifications'), 'key' => 'c' . $courseid,
                'until' => $now + $lead + $days * DAYSECS],
            'expires, id',
            'id, userid, timecompleted, expires'
        );
        $out = [];
        foreach ($rows as $row) {
            $row->reset = max($now, (int) $row->expires - $lead);
            $row->tonight = (int) $row->expires - $lead <= $now;
            $out[] = $row;
        }
        return $out;
    }

    /**
     * How many people of each course would be reset in the next 30 days, from the Certifications data.
     *
     * @param int[] $courseids
     * @param array $modes course id => mode, renewals::BEFORE for a course without one
     * @param int $now
     * @return array course id => count
     */
    public static function counts(array $courseids, array $modes, int $now): array {
        global $DB;
        $out = array_fill_keys(array_map('intval', $courseids), 0);
        if (!$out) {
            return [];
        }
        $keys = array_map(fn($id) => 'c' . $id, array_keys($out));
        [$insql, $params] = $DB->get_in_or_equal($keys, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_cert',
            "pass = :pass AND certkey {$insql} AND expires > 0 AND expires <= :until",
            $params + ['pass' => dataset::get_complete_pass('certifications'),
                'until' => $now + renewals::lead(renewals::BEFORE) + self::PREVIEW_DAYS * DAYSECS],
            '',
            'id, courseid, expires'
        );
        foreach ($rows as $row) {
            $courseid = (int) $row->courseid;
            $lead = renewals::lead($modes[$courseid] ?? renewals::BEFORE);
            if (isset($out[$courseid]) && (int) $row->expires - $lead <= $now + self::PREVIEW_DAYS * DAYSECS) {
                $out[$courseid]++;
            }
        }
        $rows->close();
        return $out;
    }
}
