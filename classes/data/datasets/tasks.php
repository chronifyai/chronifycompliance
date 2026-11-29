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
 * Task run times: per task and day, runs, failures, total and longest run time, from the task log (task_log) read
 * incrementally by id. Site totals per day go to the daily totals. The first load reads the first load period.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tasks extends dataset {
    /** @var string Runs per task and day. */
    public const TABLE = 'local_chronifycompliance_taskday';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'tasks';
    }

    /**
     * Start at the first task log row of the first load period.
     *
     * @return int
     */
    public function get_start(): int {
        global $DB;
        $days = (int) get_config('local_chronifycompliance', 'refreshfirstload');
        $since = time() - ($days > 0 ? $days : activity::DEFAULT_FIRSTLOAD) * DAYSECS;
        $rows = $DB->get_records_sql(
            'SELECT id FROM {task_log} WHERE timestart >= :since ORDER BY timestart, id',
            ['since' => $since],
            0,
            1
        );
        $first = $rows ? (int) array_key_first($rows) : 0;
        if ($first) {
            return (int) $first - 1;
        }
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {task_log}');
    }

    /**
     * Read task log rows after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_select(
            'task_log',
            'id > :after',
            ['after' => $after],
            'id',
            'id AS rowkey, type, classname, timestart, timeend, result',
            0,
            $limit
        ));
    }

    /**
     * Add a batch to the daily rows.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        $days = [];
        $totals = [];
        foreach ($rows as $row) {
            $day = self::day_of((int) $row->timestart);
            $seconds = max(0, (int) round((float) $row->timeend - (float) $row->timestart));
            $key = $day . '/' . $row->classname;
            $d = $days[$key] ?? ['day' => $day, 'classname' => $row->classname, 'type' => (int) $row->type, 'runs' => 0,
                'failures' => 0, 'seconds' => 0, 'maxseconds' => 0];
            $d['runs']++;
            $d['failures'] += (int) ((int) $row->result !== 0);
            $d['seconds'] += $seconds;
            $d['maxseconds'] = max($d['maxseconds'], $seconds);
            $days[$key] = $d;
            $t = $totals[$day] ?? ['runs' => 0, 'failures' => 0, 'seconds' => 0];
            $t['runs']++;
            $t['failures'] += (int) ((int) $row->result !== 0);
            $t['seconds'] += $seconds;
            $totals[$day] = $t;
        }
        foreach ($days as $d) {
            $existing = $DB->get_record(self::TABLE, ['day' => $d['day'], 'classname' => $d['classname']]);
            if (!$existing) {
                $DB->insert_record(self::TABLE, $d);
                continue;
            }
            $existing->runs += $d['runs'];
            $existing->failures += $d['failures'];
            $existing->seconds += $d['seconds'];
            $existing->maxseconds = max((int) $existing->maxseconds, $d['maxseconds']);
            $DB->update_record(self::TABLE, $existing);
        }
        foreach ($totals as $day => $t) {
            $this->add_totals($day, $t);
        }
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
    }

    /**
     * Delete days older than a number of days.
     *
     * @param int $days
     * @return int
     */
    public function delete_older_than(int $days): int {
        global $DB;
        $limit = self::day_of(time() - $days * DAYSECS);
        $count = $DB->count_records_select(self::TABLE, 'day < :day', ['day' => $limit]);
        $DB->delete_records_select(self::TABLE, 'day < :day', ['day' => $limit]);
        return $count;
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {task_log}');
    }
}
