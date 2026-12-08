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

use local_chronifycompliance\data\row_dataset;
use local_chronifycompliance\local\timetrack;

/**
 * Time on the site per day: active seconds of everyone (measured, or the estimate from clicks before measuring
 * began), and the median length of the visits that ended that day (measured only). The last year, day by day. A
 * snapshot. No user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitetime extends row_dataset {
    /** @var string Time per day. */
    public const TABLE = 'local_chronifycompliance_timesite';
    /** @var int Days kept. */
    public const DAYS = 366;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'sitetime';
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
     * A month at a time.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 31;
    }

    /**
     * Days of the last year after the high water mark (keys are YYYYMMDD).
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        $out = [];
        for ($i = self::DAYS - 1; $i >= 0 && count($out) < $limit; $i--) {
            $time = usergetmidnight(time() - $i * DAYSECS, \core_date::get_server_timezone()) + 12 * HOURSECS;
            $day = timetrack::day($time);
            if ($day > $after) {
                $out[] = (object) ['rowkey' => $day, 'day' => $day, 'time' => $time];
            }
        }
        return $out;
    }

    /**
     * Rows of a batch of days.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $start = timetrack::start_day();
        $rows = [];
        foreach ($records as $r) {
            $day = (int) $r->day;
            $measured = $start && $day >= $start;
            $table = $measured ? timetrack::TABLE_DAY : sessions::TABLE;
            $seconds = (int) $DB->get_field_sql(
                "SELECT COALESCE(SUM(seconds), 0) FROM {" . $table . "} WHERE day = :day",
                ['day' => $day]
            );
            $median = 0;
            $visits = 0;
            if ($measured) {
                $midnight = usergetmidnight((int) $r->time, \core_date::get_server_timezone());
                $lengths = $DB->get_fieldset_select(
                    timetrack::TABLE_SESSION,
                    'seconds',
                    'timeend >= :from AND timeend < :to',
                    ['from' => $midnight, 'to' => $midnight + DAYSECS]
                );
                $visits = count($lengths);
                $median = timespent::median_of(array_map('intval', $lengths));
            }
            $rows[] = ['day' => $day, 'seconds' => $seconds, 'est' => (int) !$measured, 'visits' => $visits,
                'mediansession' => $median];
        }
        return [self::TABLE => $rows];
    }

    /**
     * No courses here.
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        return timetrack::day(time());
    }
}
