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

namespace local_chronifycompliance\data;

/**
 * A dataset of the data layer: copies and summarises source rows into the plugin's own tables.
 *
 * Pages, reports and checks never read heavy Moodle tables (logs, SCORM tracking, files). A dataset
 * reads them instead, in the background, incrementally: each refresh reads only source rows whose key
 * is greater than the high water mark of the previous one, in batches, and stores them in its own
 * tables. The refresher saves a batch and the new high water mark in one transaction, so a refresh
 * that dies part way resumes after the last saved batch, and nothing is stored twice.
 *
 * Reads happen outside a transaction, so on sites with a read-only database replica
 * ($CFG->dboptions['readonly']) Moodle sends them to the replica.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class dataset {
    /** @var string Plugin table of daily site totals of every dataset (metric per dataset and day). */
    public const TABLE_SUM = 'local_chronifycompliance_datasum';

    /** @var int Pass being loaded (snapshot datasets): the start time of the refresh. */
    protected int $pass = 0;

    /**
     * Unique id of the dataset, [a-z0-9]+.
     *
     * @return string
     */
    abstract public function get_id(): string;

    /**
     * Read up to $limit source rows whose key is greater than $after, in key order.
     *
     * Must not write. Every row must have the key as property "rowkey" (an integer that only grows,
     * usually the id of the source table).
     *
     * @param int $after High water mark: key of the last row already stored.
     * @param int $limit Maximum number of rows.
     * @return \stdClass[]
     */
    abstract public function read(int $after, int $limit): array;

    /**
     * Store a batch of rows read by read() in the dataset's own tables.
     *
     * Called inside a transaction together with the update of the high water mark.
     *
     * @param \stdClass[] $rows
     */
    abstract public function store(array $rows): void;

    /**
     * Name of the dataset for administrators.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('dataset:' . $this->get_id(), 'local_chronifycompliance');
    }

    /**
     * High water mark to start from on the first refresh. Datasets with a limited first load
     * (for example the last 90 days of logs) return the key just before the first row to load.
     *
     * @return int
     */
    public function get_start(): int {
        return 0;
    }

    /**
     * Delete everything the dataset stored, before it is loaded again from the start.
     */
    public function purge(): void {
    }

    /**
     * Whether the dataset is a snapshot: each refresh reads the whole source again (current state such as
     * enrolments or files, which change in place) instead of only new rows. Rows of a snapshot carry the pass
     * they were loaded in; readers use the last complete pass, so a pass in progress is never half shown.
     *
     * @return bool
     */
    public function is_snapshot(): bool {
        return false;
    }

    /**
     * Largest batch the dataset wants (for sources whose rows are expensive to read), or null for the setting.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return null;
    }

    /**
     * Highest key in the source now, for the progress of a load; null when unknown.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        return null;
    }

    /**
     * Set the pass being loaded.
     *
     * @param int $pass
     */
    public function set_pass(int $pass): void {
        $this->pass = $pass;
    }

    /**
     * Snapshot only: a pass is complete. Called in the transaction that marks the refresh finished: add what can
     * only be computed on the whole pass, delete rows of older passes, and record the day's site totals.
     */
    public function end_pass(): void {
    }

    /**
     * Last complete pass of a snapshot dataset, 0 before the first one.
     *
     * @param string $datasetid
     * @return int
     */
    public static function get_complete_pass(string $datasetid): int {
        return (int) get_config('local_chronifycompliance', 'pass_' . $datasetid);
    }

    /**
     * Delete what the dataset stored about a user (user deleted).
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
    }

    /**
     * Delete what the dataset stored for a course (course deleted).
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
    }

    /**
     * Delete daily rows older than a number of days (cleanup).
     *
     * @param int $days
     * @return int Rows deleted.
     */
    public function delete_older_than(int $days): int {
        return 0;
    }

    /**
     * Set the site totals of a day for this dataset (replaces earlier values of the same day).
     *
     * @param int $day YYYYMMDD.
     * @param array $metrics Metric => value.
     */
    protected function set_totals(int $day, array $metrics): void {
        global $DB;
        foreach ($metrics as $metric => $value) {
            $params = ['dataset' => $this->get_id(), 'day' => $day, 'metric' => $metric];
            if ($id = $DB->get_field(self::TABLE_SUM, 'id', $params)) {
                $DB->set_field(self::TABLE_SUM, 'value', (int) $value, ['id' => $id]);
            } else {
                $DB->insert_record(self::TABLE_SUM, $params + ['value' => (int) $value]);
            }
        }
    }

    /**
     * Add to the site totals of a day (incremental datasets).
     *
     * @param int $day YYYYMMDD.
     * @param array $metrics Metric => value to add.
     */
    protected function add_totals(int $day, array $metrics): void {
        global $DB;
        foreach ($metrics as $metric => $value) {
            $params = ['dataset' => $this->get_id(), 'day' => $day, 'metric' => $metric];
            if ($record = $DB->get_record(self::TABLE_SUM, $params, 'id, value')) {
                $DB->set_field(self::TABLE_SUM, 'value', (int) $record->value + (int) $value, ['id' => $record->id]);
            } else {
                $DB->insert_record(self::TABLE_SUM, $params + ['value' => (int) $value]);
            }
        }
    }

    /**
     * Today as YYYYMMDD in the server time zone.
     *
     * @param int|null $time
     * @return int
     */
    public static function day_of(?int $time = null): int {
        return (int) (new \DateTime('@' . ($time ?? time())))->setTimezone(\core_date::get_server_timezone_object())
            ->format('Ymd');
    }

    /**
     * Add counts to rows of a snapshot table for the current pass, keyed by some columns.
     *
     * @param string $table
     * @param string[] $keys Key columns.
     * @param array $rows Rows with the key columns and the counts to add.
     */
    protected function merge_counts(string $table, array $keys, array $rows): void {
        global $DB;
        foreach ($rows as $row) {
            $where = ['pass' => $this->pass];
            foreach ($keys as $key) {
                $where[$key] = $row[$key];
            }
            $existing = $DB->get_record($table, $where);
            if (!$existing) {
                $DB->insert_record($table, $where + $row);
                continue;
            }
            foreach ($row as $field => $value) {
                if (!in_array($field, $keys, true)) {
                    $existing->$field = (int) $existing->$field + (int) $value;
                }
            }
            $DB->update_record($table, $existing);
        }
    }

    /**
     * Delete rows of other passes from snapshot tables.
     *
     * @param string[] $tables
     */
    protected function delete_old_passes(array $tables): void {
        global $DB;
        foreach ($tables as $table) {
            $DB->delete_records_select($table, 'pass <> :pass', ['pass' => $this->pass]);
        }
    }
}
