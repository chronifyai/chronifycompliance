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
 * Sessions: estimated time in courses per person, course and day, read from the standard log incrementally. A session
 * is a run of clicks with gaps shorter than the session gap (setting "sessiongap", default 30 minutes); the time of a
 * gap counts for the course of the click that starts it. Single clicks are never stored, only seconds and sessions per
 * day. The last click of each person is kept so that a session can run across batches. Used by Time spent and Teacher
 * activity.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sessions extends dataset {
    /** @var string Seconds and sessions per person, course and day. */
    public const TABLE = 'local_chronifycompliance_sesday';
    /** @var string Last click of each person. */
    public const TABLE_STATE = 'local_chronifycompliance_sesstate';
    /** @var int Default minutes without a click that end a session. */
    public const DEFAULT_GAP = 30;

    /** @var \DateTimeZone|null Server time zone, for days. */
    private ?\DateTimeZone $timezone = null;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'sessions';
    }

    /**
     * Seconds without a click that end a session.
     *
     * @return int
     */
    public static function get_gap(): int {
        $minutes = (int) get_config('local_chronifycompliance', 'sessiongap');
        return ($minutes > 0 ? $minutes : self::DEFAULT_GAP) * MINSECS;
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
     * Read log rows after the high water mark.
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
            'id AS rowkey, userid, courseid, timecreated',
            0,
            $limit
        ));
    }

    /**
     * Turn a batch of clicks into seconds and sessions.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB, $CFG;
        $guestid = (int) ($CFG->siteguest ?? 0);
        $gap = self::get_gap();
        $clicks = [];
        foreach ($rows as $row) {
            $userid = (int) $row->userid;
            if ($userid > 0 && $userid !== $guestid) {
                $clicks[$userid][] = [(int) $row->courseid > 0 ? (int) $row->courseid : SITEID, (int) $row->timecreated];
            }
        }
        if (!$clicks) {
            return;
        }
        $days = [];
        foreach (array_chunk(array_keys($clicks), 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $states = [];
            foreach ($DB->get_records_select(self::TABLE_STATE, "userid {$insql}", $params) as $state) {
                $states[(int) $state->userid] = $state;
            }
            $inserts = [];
            foreach ($chunk as $userid) {
                $state = $states[$userid] ?? null;
                $last = $state ? [(int) $state->courseid, (int) $state->lasttime] : null;
                foreach ($clicks[$userid] as [$courseid, $time]) {
                    $since = $last ? $time - $last[1] : PHP_INT_MAX;
                    if ($since < 0) {
                        // A click written with an older time (restored or imported logs): it does not move the session.
                        continue;
                    }
                    if ($since <= $gap) {
                        if ($last[0] !== SITEID && $since > 0) {
                            $this->add($days, $last[1], $userid, $last[0], $since, 0);
                        }
                    } else if ($courseid !== SITEID) {
                        $this->add($days, $time, $userid, $courseid, 0, 1);
                    }
                    $last = [$courseid, $time];
                }
                if ($state) {
                    if ((int) $state->lasttime !== $last[1] || (int) $state->courseid !== $last[0]) {
                        $DB->update_record(self::TABLE_STATE, (object) ['id' => $state->id, 'courseid' => $last[0],
                            'lasttime' => $last[1]]);
                    }
                } else {
                    $inserts[] = ['userid' => $userid, 'courseid' => $last[0], 'lasttime' => $last[1]];
                }
            }
            if ($inserts) {
                $DB->insert_records(self::TABLE_STATE, $inserts);
            }
        }
        $this->write($days);
    }

    /**
     * Add seconds or a session to a day.
     *
     * @param array $days Rows so far, keyed by day, person and course.
     * @param int $time
     * @param int $userid
     * @param int $courseid
     * @param int $seconds
     * @param int $sessions
     */
    private function add(array &$days, int $time, int $userid, int $courseid, int $seconds, int $sessions): void {
        $day = $this->day($time);
        $key = $day . '-' . $userid . '-' . $courseid;
        $days[$key] ??= ['day' => $day, 'userid' => $userid, 'courseid' => $courseid, 'seconds' => 0, 'sessions' => 0];
        $days[$key]['seconds'] += $seconds;
        $days[$key]['sessions'] += $sessions;
    }

    /**
     * Merge the days of a batch into the table.
     *
     * @param array $days
     */
    private function write(array $days): void {
        global $DB;
        foreach (array_chunk($days, 500, true) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal(array_unique(array_column($chunk, 'userid')), SQL_PARAMS_NAMED);
            [$daysql, $dayparams] = $DB->get_in_or_equal(array_unique(array_column($chunk, 'day')), SQL_PARAMS_NAMED, 'd');
            $existing = [];
            $rs = $DB->get_recordset_select(
                self::TABLE,
                "userid {$insql} AND day {$daysql}",
                $params + $dayparams,
                '',
                'id, day, userid, courseid, seconds, sessions'
            );
            foreach ($rs as $r) {
                $existing[$r->day . '-' . $r->userid . '-' . $r->courseid] = $r;
            }
            $rs->close();
            $inserts = [];
            foreach ($chunk as $key => $row) {
                if (isset($existing[$key])) {
                    $r = $existing[$key];
                    $DB->update_record(self::TABLE, (object) ['id' => $r->id, 'seconds' => (int) $r->seconds + $row['seconds'],
                        'sessions' => (int) $r->sessions + $row['sessions']]);
                } else {
                    $inserts[] = $row;
                }
            }
            if ($inserts) {
                $DB->insert_records(self::TABLE, $inserts);
            }
        }
    }

    /**
     * Day of a time as YYYYMMDD in the server time zone.
     *
     * @param int $time
     * @return int
     */
    public function day(int $time): int {
        $this->timezone ??= \core_date::get_server_timezone_object();
        return (int) (new \DateTime('@' . $time))->setTimezone($this->timezone)->format('Ymd');
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
        $DB->delete_records(self::TABLE_STATE);
    }

    /**
     * Person deleted.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
        $DB->delete_records(self::TABLE_STATE, ['userid' => $userid]);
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
     * Days older than the retention period go, and the last clicks of people not seen since.
     *
     * @param int $days
     * @return int
     */
    public function delete_older_than(int $days): int {
        global $DB;
        $old = time() - $days * DAYSECS;
        $params = ['day' => $this->day($old)];
        $count = $DB->count_records_select(self::TABLE, 'day < :day', $params);
        $DB->delete_records_select(self::TABLE, 'day < :day', $params);
        $DB->delete_records_select(self::TABLE_STATE, 'lasttime < :old', ['old' => $old]);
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
