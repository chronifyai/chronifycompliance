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

/**
 * Withdrawals: unenrolments per course and week, by the week of the enrolment they ended, read from the standard log
 * incrementally (only the unenrolment events). Counts only, no user ids. Which courses lose learners in the first week
 * reads it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class withdrawals extends dataset {
    /** @var string Withdrawals per course and week. */
    public const TABLE = 'local_chronifycompliance_withdraw';
    /** @var string The event read. */
    public const EVENT = '\\core\\event\\user_enrolment_deleted';
    /** @var int Last enrolment week kept apart; later ones count as this one. */
    public const LAST_WEEK = 4;
    /** @var int Log ids looked through per query. */
    public const RANGE = 500000;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'withdrawals';
    }

    /**
     * First log id to read: the start of the first load period.
     *
     * @return int
     */
    public function get_start(): int {
        return (new moduleviews())->get_start();
    }

    /**
     * Read unenrolments after the high water mark, a range of log ids at a time. When fewer than a batch are found
     * up to the newest log row, a last row without a course carries the high water mark to it, so the next refresh
     * does not read the same rows again.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $max = (int) $this->get_max_key();
        $rows = [];
        $from = $after;
        while ($from < $max && count($rows) < $limit) {
            $to = min($max, $from + self::RANGE);
            foreach (
                $DB->get_records_select(
                    'logstore_standard_log',
                    'id > :after AND id <= :upto AND eventname = :event',
                    ['after' => $from, 'upto' => $to, 'event' => self::EVENT],
                    'id',
                    'id AS rowkey, courseid, other, timecreated',
                    0,
                    $limit - count($rows)
                ) as $row
            ) {
                $rows[] = $row;
            }
            $from = count($rows) >= $limit ? (int) end($rows)->rowkey : $to;
        }
        if (count($rows) < $limit && $from > $after && (!$rows || (int) end($rows)->rowkey < $from)) {
            $rows[] = (object) ['rowkey' => $from, 'courseid' => 0, 'other' => '', 'timecreated' => 0];
        }
        return $rows;
    }

    /**
     * Count a batch.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        $counts = [];
        foreach ($rows as $row) {
            if ((int) $row->courseid <= 0 || (int) $row->courseid === (int) SITEID) {
                continue;
            }
            $other = json_decode((string) $row->other, true);
            $ue = is_array($other) ? (array) ($other['userenrolment'] ?? []) : [];
            $began = max((int) ($ue['timestart'] ?? 0), (int) ($ue['timecreated'] ?? 0));
            $enrolweek = $began > 0 ? (int) floor(max(0, (int) $row->timecreated - $began) / WEEKSECS) : self::LAST_WEEK;
            $key = (int) $row->courseid . '/' . self::week_of((int) $row->timecreated) . '/' . min(self::LAST_WEEK, $enrolweek);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        foreach ($counts as $key => $count) {
            [$courseid, $week, $enrolweek] = array_map('intval', explode('/', $key));
            $where = ['courseid' => $courseid, 'week' => $week, 'enrolweek' => $enrolweek];
            if ($existing = $DB->get_record(self::TABLE, $where, 'id, count')) {
                $DB->set_field(self::TABLE, 'count', (int) $existing->count + $count, ['id' => $existing->id]);
            } else {
                $DB->insert_record(self::TABLE, $where + ['count' => $count]);
            }
        }
    }

    /**
     * Monday of the week of a time, YYYYMMDD in the server time zone.
     *
     * @param int $time
     * @return int
     */
    public static function week_of(int $time): int {
        $date = (new \DateTime('@' . $time))->setTimezone(\core_date::get_server_timezone_object());
        $date->modify('-' . ((int) $date->format('N') - 1) . ' days');
        return (int) $date->format('Ymd');
    }

    /**
     * Withdrawals in the first week of the enrolment, per course, since a time.
     *
     * @param int $since
     * @param array $where [sql, params] on the course id column w.courseid
     * @return int[] Course id => count, most first
     */
    public static function first_week(int $since, array $where = ['1 = 1', []]): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT w.courseid, SUM(w.count) FROM {" . self::TABLE . "} w
              WHERE w.enrolweek = 0 AND w.week >= :week AND {$where[0]}
           GROUP BY w.courseid
           ORDER BY SUM(w.count) DESC, w.courseid",
            ['week' => self::week_of($since)] + $where[1]
        ));
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
    }

    /**
     * Course deleted.
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Weeks older than the retention period go.
     *
     * @param int $days
     * @return int
     */
    public function delete_older_than(int $days): int {
        global $DB;
        $params = ['old' => self::week_of(time() - $days * DAYSECS)];
        $count = $DB->count_records_select(self::TABLE, 'week < :old', $params);
        $DB->delete_records_select(self::TABLE, 'week < :old', $params);
        return $count;
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {logstore_standard_log}');
    }
}
