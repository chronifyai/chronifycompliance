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
 * SCORM overview: per SCORM activity, how many learners started it, attempts, and how many learners completed,
 * passed or failed (from the status of their attempts). A snapshot, one SCORM activity per row, in small batches
 * because each row reads the tracking of every attempt of the package.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scorm extends dataset {
    /** @var string Learners and outcomes per SCORM activity. */
    public const TABLE = 'local_chronifycompliance_scormfact';
    /** @var int SCORM activities per batch. */
    public const BATCH = 100;
    /** @var string[] Tracking elements that hold the status. */
    public const STATUS_ELEMENTS = ['cmi.core.lesson_status', 'cmi.completion_status', 'cmi.success_status'];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'scorm';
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
     * Small batches.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return self::BATCH;
    }

    /**
     * Read SCORM activities after the high water mark, with their attempt counts and outcomes.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $scorms = $DB->get_records_select('scorm', 'id > :after', ['after' => $after], 'id', 'id AS rowkey, course', 0, $limit);
        if (!$scorms) {
            return [];
        }
        foreach ($scorms as $scorm) {
            $scorm->learners = 0;
            $scorm->attempts = 0;
            $scorm->completed = 0;
            $scorm->passed = 0;
            $scorm->failed = 0;
            $scorm->lastactivity = 0;
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($scorms), SQL_PARAMS_NAMED);
        $sql = "SELECT scormid, COUNT(DISTINCT userid) AS learners, COUNT(1) AS attempts
                  FROM {scorm_attempt} WHERE scormid {$in} GROUP BY scormid";
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $scorms[$row->scormid]->learners = (int) $row->learners;
            $scorms[$row->scormid]->attempts = (int) $row->attempts;
        }
        $elements = $DB->get_fieldset_select(
            'scorm_element',
            'id',
            'element IN (\'' . implode("', '", self::STATUS_ELEMENTS) . '\')'
        );
        if ($elements) {
            [$ein, $eparams] = $DB->get_in_or_equal($elements, SQL_PARAMS_NAMED, 'el');
            // A learner counts once per outcome, over all attempts and SCOs.
            $sql = "SELECT a.scormid,
                           COUNT(DISTINCT CASE WHEN v.value IN ('completed', 'passed') THEN a.userid END) AS completed,
                           COUNT(DISTINCT CASE WHEN v.value = 'passed' THEN a.userid END) AS passed,
                           COUNT(DISTINCT CASE WHEN v.value = 'failed' THEN a.userid END) AS failed,
                           MAX(v.timemodified) AS lastactivity
                      FROM {scorm_attempt} a
                      JOIN {scorm_scoes_value} v ON v.attemptid = a.id AND v.elementid {$ein}
                     WHERE a.scormid {$in}
                  GROUP BY a.scormid";
            foreach ($DB->get_records_sql($sql, $params + $eparams) as $row) {
                foreach (['completed', 'passed', 'failed', 'lastactivity'] as $field) {
                    $scorms[$row->scormid]->$field = (int) $row->$field;
                }
            }
        }
        return array_values($scorms);
    }

    /**
     * Store a batch in the current pass.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        $inserts = [];
        foreach ($rows as $row) {
            $inserts[] = ['pass' => $this->pass, 'scormid' => (int) $row->rowkey, 'courseid' => (int) $row->course,
                'learners' => $row->learners, 'attempts' => $row->attempts, 'completed' => $row->completed,
                'passed' => $row->passed, 'failed' => $row->failed, 'lastactivity' => $row->lastactivity];
        }
        $DB->insert_records(self::TABLE, $inserts);
    }

    /**
     * Pass complete: drop older passes and record today's totals.
     */
    public function end_pass(): void {
        global $DB;
        $this->delete_old_passes([self::TABLE]);
        $totals = $DB->get_record_sql("SELECT COUNT(1) AS packages, COALESCE(SUM(learners), 0) AS learners,
                                               COALESCE(SUM(completed), 0) AS completed, COALESCE(SUM(failed), 0) AS failed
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
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {scorm}');
    }
}
