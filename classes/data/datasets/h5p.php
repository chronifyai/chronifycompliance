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

/**
 * H5P: every attempt at an H5P activity (mod_h5pactivity) with whether it was finished and its score, then one row per
 * H5P activity with its content type (the H5P library, for example Interactive Video). A snapshot of the attempts,
 * read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p extends row_dataset {
    /** @var string Attempts. */
    public const TABLE = 'local_chronifycompliance_hatt';
    /** @var string Activities. */
    public const TABLE_ITEM = 'local_chronifycompliance_hitem';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'h5p';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_ITEM => ['user' => null, 'others' => []],
        ];
    }

    /**
     * Read attempts after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT a.id AS rowkey, a.h5pactivityid, a.userid, a.timemodified, a.completion, a.rawscore, a.maxscore, a.scaled,
                       h.course
                  FROM {h5pactivity_attempts} a
                  JOIN {h5pactivity} h ON h.id = a.h5pactivityid
                  JOIN {user} u ON u.id = a.userid AND u.deleted = 0
                 WHERE a.id > :after
              ORDER BY a.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Rows of a batch.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $rows = [];
        foreach ($records as $r) {
            $scored = (int) $r->maxscore > 0;
            $rows[] = ['activityid' => (int) $r->h5pactivityid, 'courseid' => (int) $r->course, 'userid' => (int) $r->userid,
                'finished' => (int) ((int) $r->completion === 1), 'scored' => (int) $scored,
                'score' => $scored ? round(max(0, min(100, (int) $r->rawscore / (int) $r->maxscore * 100)), 2) : 0,
                'timemodified' => (int) $r->timemodified];
        }
        return [self::TABLE => $rows];
    }

    /**
     * One row per H5P activity with its content type.
     */
    protected function finish_pass(): void {
        global $DB;
        $items = $DB->get_records_sql(
            "SELECT h.id, h.course, h.name, cm.id AS cmid,
                    (SELECT MAX(l.title)
                       FROM {files} f
                       JOIN {h5p} p ON p.pathnamehash = f.pathnamehash
                       JOIN {h5p_libraries} l ON l.id = p.mainlibraryid
                      WHERE f.contextid = ctx.id AND f.component = 'mod_h5pactivity' AND f.filearea = 'package'
                        AND f.filename <> '.') AS ctype
               FROM {h5pactivity} h
               JOIN {modules} m ON m.name = 'h5pactivity'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = h.id
               JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :level",
            ['level' => CONTEXT_MODULE]
        );
        $rows = [];
        foreach ($items as $item) {
            $rows[] = ['pass' => $this->pass, 'activityid' => (int) $item->id, 'cmid' => (int) $item->cmid,
                'courseid' => (int) $item->course, 'name' => \core_text::substr((string) $item->name, 0, 1333),
                'ctype' => $item->ctype !== null ? \core_text::substr((string) $item->ctype, 0, 255) : null];
        }
        $DB->insert_records(self::TABLE_ITEM, $rows);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {h5pactivity_attempts}');
    }
}
