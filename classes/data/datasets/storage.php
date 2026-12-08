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
 * Files and storage: number of files and bytes per course, component and file area. A snapshot of the files table,
 * read by id (directories are left out). Bytes are what the files take before Moodle shares identical content, so
 * they show where storage goes rather than the size of the data folder.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class storage extends dataset {
    /** @var string Files per course, component and area. */
    public const TABLE = 'local_chronifycompliance_filefact';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'storage';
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
     * Read files after the high water mark, with the course they belong to (course, module or block in a course).
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT f.id AS rowkey, f.component, f.filearea, f.filesize, f.filename,
                       CASE WHEN ctx.contextlevel = :course THEN ctx.instanceid
                            WHEN ctx.contextlevel = :module THEN cm.course
                            ELSE 0 END AS courseid
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid
             LEFT JOIN {course_modules} cm ON ctx.contextlevel = :module2 AND cm.id = ctx.instanceid
                 WHERE f.id > :after
              ORDER BY f.id";
        $params = ['after' => $after, 'course' => CONTEXT_COURSE, 'module' => CONTEXT_MODULE, 'module2' => CONTEXT_MODULE];
        return array_values($DB->get_records_sql($sql, $params, 0, $limit));
    }

    /**
     * Count a batch into the current pass.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        $counts = [];
        foreach ($rows as $row) {
            if ($row->filename === '.') {
                continue;
            }
            $key = $row->courseid . '/' . $row->component . '/' . $row->filearea;
            $c = $counts[$key] ?? ['courseid' => (int) $row->courseid, 'component' => $row->component,
                'filearea' => $row->filearea, 'files' => 0, 'bytes' => 0];
            $c['files']++;
            $c['bytes'] += (int) $row->filesize;
            $counts[$key] = $c;
        }
        $this->merge_counts(self::TABLE, ['courseid', 'component', 'filearea'], $counts);
    }

    /**
     * Pass complete: drop older passes and record today's totals.
     */
    public function end_pass(): void {
        global $DB;
        $this->delete_old_passes([self::TABLE]);
        $totals = $DB->get_record_sql("SELECT COALESCE(SUM(files), 0) AS files, COALESCE(SUM(bytes), 0) AS bytes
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
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {files}');
    }
}
