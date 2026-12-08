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
 * Module views: the first and last time each person opened each activity, read from the standard log incrementally
 * (only "course module viewed" events), for the Drop off points report. Starts as far back as the first load setting.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moduleviews extends dataset {
    /** @var string Views per person and activity. */
    public const TABLE = 'local_chronifycompliance_modview';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'moduleviews';
    }

    /**
     * First log id to read: the start of the first load period.
     *
     * @return int
     */
    public function get_start(): int {
        global $DB;
        $days = (int) get_config('local_chronifycompliance', 'refreshfirstload');
        $days = $days > 0 ? $days : activity::DEFAULT_FIRSTLOAD;
        $first = $DB->get_field_sql(
            'SELECT MIN(id) FROM {logstore_standard_log} WHERE timecreated >= :since',
            ['since' => time() - $days * DAYSECS]
        );
        return $first ? (int) $first - 1 : (int) $DB->get_field_sql('SELECT MAX(id) FROM {logstore_standard_log}');
    }

    /**
     * Read log rows after the high water mark. Every row is read so the high water mark moves on; only views are kept.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_select(
            'logstore_standard_log',
            'id > :after',
            ['after' => $after],
            'id',
            'id AS rowkey, action, target, contextlevel, contextinstanceid, userid, courseid, timecreated',
            0,
            $limit
        ));
    }

    /**
     * Merge the views of a batch.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB, $CFG;
        $guestid = (int) ($CFG->siteguest ?? 0);
        $views = [];
        foreach ($rows as $row) {
            if ($row->action !== 'viewed' || $row->target !== 'course_module' || (int) $row->contextlevel !== CONTEXT_MODULE) {
                continue;
            }
            $userid = (int) $row->userid;
            if ($userid <= 0 || $userid === $guestid || (int) $row->courseid <= 0) {
                continue;
            }
            $key = $userid . '-' . (int) $row->contextinstanceid;
            $time = (int) $row->timecreated;
            if (isset($views[$key])) {
                $views[$key]['timefirst'] = min($views[$key]['timefirst'], $time);
                $views[$key]['timelast'] = max($views[$key]['timelast'], $time);
            } else {
                $views[$key] = ['courseid' => (int) $row->courseid, 'userid' => $userid,
                    'cmid' => (int) $row->contextinstanceid, 'timefirst' => $time, 'timelast' => $time];
            }
        }
        foreach (array_chunk($views, 500, true) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal(array_unique(array_column($chunk, 'userid')), SQL_PARAMS_NAMED);
            [$cmsql, $cmparams] = $DB->get_in_or_equal(array_unique(array_column($chunk, 'cmid')), SQL_PARAMS_NAMED, 'cm');
            $existing = [];
            $records = $DB->get_recordset_select(
                self::TABLE,
                "userid {$insql} AND cmid {$cmsql}",
                $params + $cmparams,
                '',
                'id, userid, cmid, timefirst, timelast'
            );
            foreach ($records as $record) {
                $existing[$record->userid . '-' . $record->cmid] = $record;
            }
            $records->close();
            $inserts = [];
            foreach ($chunk as $key => $view) {
                if (!isset($existing[$key])) {
                    $inserts[] = $view;
                    continue;
                }
                $record = $existing[$key];
                if ($view['timefirst'] < (int) $record->timefirst || $view['timelast'] > (int) $record->timelast) {
                    $DB->update_record(self::TABLE, (object) ['id' => $record->id,
                        'timefirst' => min($view['timefirst'], (int) $record->timefirst),
                        'timelast' => max($view['timelast'], (int) $record->timelast)]);
                }
            }
            if ($inserts) {
                $DB->insert_records(self::TABLE, $inserts);
            }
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
     * Person deleted.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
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
     * Views last seen before the retention period go.
     *
     * @param int $days
     * @return int
     */
    public function delete_older_than(int $days): int {
        global $DB;
        $params = ['old' => time() - $days * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, 'timelast < :old', $params);
        $DB->delete_records_select(self::TABLE, 'timelast < :old', $params);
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
