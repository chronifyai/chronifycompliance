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

namespace local_chronifycompliance\data\datasets;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\row_dataset;

/**
 * Time spent per course: for each report period, the learners with time in the course, their seconds, and the median
 * per learner, for everyone and for those who completed. Worked out course by course from the sessions dataset and
 * the learners of the course progress dataset. No user ids are stored.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timespent extends row_dataset {
    /** @var string Figures per course and period. */
    public const TABLE = 'local_chronifycompliance_tscourse';
    /** @var int[] Report periods, in days. */
    public const PERIODS = [7, 30, 90, 365];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'timespent';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [self::TABLE => ['user' => null, 'others' => []]];
    }

    /**
     * A few courses at a time: each one reads a year of days of its learners.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 20;
    }

    /**
     * Read courses after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_select(
            'course',
            'id > :after AND id <> :site',
            ['after' => $after, 'site' => SITEID],
            'id',
            'id AS rowkey, id',
            0,
            $limit
        ));
    }

    /**
     * Median of a list of numbers.
     *
     * @param int[] $values
     * @return int
     */
    public static function median_of(array $values): int {
        if (!$values) {
            return 0;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);
        return (int) round($n % 2 ? $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2);
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $pass = dataset::get_complete_pass('progress');
        $sessions = new sessions();
        $now = time();
        $oldest = $sessions->day($now - max(self::PERIODS) * DAYSECS);
        $rows = [];
        foreach ($records as $record) {
            $courseid = (int) $record->id;
            $completed = $DB->get_records_select_menu(
                progress::TABLE,
                'pass = :pass AND courseid = :courseid',
                ['pass' => $pass, 'courseid' => $courseid],
                '',
                'userid, timecompleted'
            );
            if (!$completed) {
                continue;
            }
            $byday = [];
            // Estimates from clicks before measuring began, measured time from then on.
            $rs = $DB->get_recordset_sql(
                "SELECT s.day, s.userid, s.seconds, s.est FROM " . \local_chronifycompliance\local\timetrack::days_sql() . " s
                  WHERE s.courseid = :courseid AND s.day >= :day AND s.seconds > 0",
                ['courseid' => $courseid, 'day' => $oldest]
            );
            foreach ($rs as $r) {
                if (isset($completed[$r->userid])) {
                    $byday[] = [(int) $r->day, (int) $r->userid, (int) $r->seconds, (int) $r->est];
                }
            }
            $rs->close();
            foreach (self::PERIODS as $period) {
                $from = $sessions->day($now - $period * DAYSECS);
                $users = [];
                $estimated = 0;
                foreach ($byday as [$day, $userid, $seconds, $est]) {
                    if ($day >= $from) {
                        $users[$userid] = ($users[$userid] ?? 0) + $seconds;
                        $estimated += $est ? $seconds : 0;
                    }
                }
                if (!$users) {
                    continue;
                }
                $done = array_values(array_intersect_key($users, array_filter($completed, fn($t) => (int) $t > 0)));
                $rows[] = [
                    'courseid' => $courseid,
                    'period' => $period,
                    'learners' => count($users),
                    'seconds' => array_sum($users),
                    'estseconds' => $estimated,
                    'median' => self::median_of(array_values($users)),
                    'completers' => count($done),
                    'mediancompleted' => self::median_of($done),
                ];
            }
        }
        return [self::TABLE => $rows];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {course}');
    }
}
