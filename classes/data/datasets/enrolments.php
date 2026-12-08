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
 * Enrolments: per course and enrolment method, how many enrolments are active, suspended or ended, and how many are
 * new in the last 30 days. A snapshot of user_enrolments, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrolments extends dataset {
    /** @var string Enrolments per course and method. */
    public const TABLE = 'local_chronifycompliance_enrolfact';
    /** @var int Days an enrolment counts as new. */
    public const RECENT_DAYS = 30;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'enrolments';
    }

    /**
     * Read the whole source on each refresh.
     *
     * @return bool
     */
    public function is_snapshot(): bool {
        return true;
    }

    /**
     * Read enrolments after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT ue.id AS rowkey, e.courseid, e.enrol, e.status AS methodstatus, ue.status, ue.timestart,
                       ue.timeend, ue.timecreated
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                 WHERE ue.id > :after
              ORDER BY ue.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Count a batch into the current pass.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        $now = time();
        $recent = $now - self::RECENT_DAYS * DAYSECS;
        $counts = [];
        foreach ($rows as $row) {
            $key = $row->courseid . '/' . $row->enrol;
            $c = $counts[$key] ?? ['courseid' => (int) $row->courseid, 'method' => $row->enrol, 'total' => 0, 'active' => 0,
                'suspended' => 0, 'ended' => 0, 'recent' => 0];
            $c['total']++;
            if ((int) $row->status !== ENROL_USER_ACTIVE || (int) $row->methodstatus !== ENROL_INSTANCE_ENABLED) {
                $c['suspended']++;
            } else if ((int) $row->timeend > 0 && (int) $row->timeend < $now) {
                $c['ended']++;
            } else if ((int) $row->timestart <= $now) {
                $c['active']++;
            }
            if ((int) $row->timecreated >= $recent) {
                $c['recent']++;
            }
            $counts[$key] = $c;
        }
        $this->merge_counts(self::TABLE, ['courseid', 'method'], $counts);
    }

    /**
     * Pass complete: drop older passes and record today's totals.
     */
    public function end_pass(): void {
        global $DB;
        $this->delete_old_passes([self::TABLE]);
        $totals = $DB->get_record_sql("SELECT COALESCE(SUM(total), 0) AS total, COALESCE(SUM(active), 0) AS active,
                                               COALESCE(SUM(suspended), 0) AS suspended, COALESCE(SUM(ended), 0) AS ended,
                                               COALESCE(SUM(recent), 0) AS recent
                                          FROM {" . self::TABLE . "} WHERE pass = :pass", ['pass' => $this->pass]);
        $this->set_totals(self::day_of(), (array) $totals);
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
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {user_enrolments}');
    }
}
