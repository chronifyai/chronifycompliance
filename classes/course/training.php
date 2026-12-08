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

namespace local_chronifycompliance\course;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\certifications;
use local_chronifycompliance\data\datasets\overdue;

/**
 * Required training in one course: who must take it, who is overdue or due soon, and certificates that lapse. Reads
 * the plugin's own tables and the Required training and Renewal periods settings.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class training {
    /** @var int Days ahead counted as due soon. */
    public const DUE_DAYS = 30;
    /** @var int Days ahead counted as lapsing soon. */
    public const LAPSE_DAYS = 60;
    /** @var int Months of renewals shown ahead. */
    public const MONTHS = 6;

    /**
     * The course's required training figures.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array rule (from the Required training setting, null when not required), months (renewal period, 0 for
     *     none), people, completed, overdue, duesoon, lapsing.
     */
    public static function figures(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $row = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT userid) AS people,
                    COUNT(DISTINCT CASE WHEN timecompleted > 0 THEN userid END) AS completed,
                    COUNT(DISTINCT CASE WHEN timecompleted = 0 AND due > 0 AND due < :now THEN userid END) AS overdue,
                    COUNT(DISTINCT CASE WHEN timecompleted = 0 AND due >= :now2 AND due < :soon THEN userid END) AS duesoon
               FROM {" . overdue::TABLE . "}
              WHERE pass = :pass AND courseid = :courseid AND kind = :kind",
            ['pass' => dataset::get_complete_pass('overdue'), 'courseid' => $courseid, 'kind' => overdue::KIND_REQUIRED,
                'now' => $now, 'now2' => $now, 'soon' => $now + self::DUE_DAYS * DAYSECS]
        );
        $lapsing = $DB->count_records_select(
            certifications::TABLE,
            'pass = :pass AND courseid = :courseid AND expires >= :now AND expires < :soon',
            ['pass' => dataset::get_complete_pass('certifications'), 'courseid' => $courseid, 'now' => $now,
                'soon' => $now + self::LAPSE_DAYS * DAYSECS]
        );
        return [
            'rule' => \local_chronifycompliance\local\required::get()[$courseid] ?? null,
            'months' => \local_chronifycompliance\local\renewals::get()[$courseid] ?? 0,
            'people' => (int) $row->people,
            'completed' => (int) $row->completed,
            'overdue' => (int) $row->overdue,
            'duesoon' => (int) $row->duesoon,
            'lapsing' => $lapsing,
        ];
    }

    /**
     * Certificates from this course that lapse, month by month from this month.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array[] start (first day of the month) and count.
     */
    public static function lapses(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $tz = \core_date::get_server_timezone_object();
        $month = (new \DateTime('@' . $now))->setTimezone($tz)->modify('first day of this month')->setTime(0, 0);
        $months = [];
        for ($i = 0; $i <= self::MONTHS; $i++) {
            $months[] = $month->getTimestamp();
            $month->modify('+1 month');
        }
        $expires = $DB->get_fieldset_select(
            certifications::TABLE,
            'expires',
            'pass = :pass AND courseid = :courseid AND expires >= :from AND expires < :to',
            ['pass' => dataset::get_complete_pass('certifications'), 'courseid' => $courseid, 'from' => $months[0],
                'to' => $months[self::MONTHS]]
        );
        $out = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $out[] = ['start' => $months[$i], 'count' => count(array_filter(
                $expires,
                fn($e) => (int) $e >= $months[$i] && (int) $e < $months[$i + 1]
            ))];
        }
        return $out;
    }
}
