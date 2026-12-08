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
 * Accessibility: the results of the Accessibility toolkit (tool_brickfield) per course, its errors by kind, and its
 * activities per type. Read only when the toolkit is installed; it fills only when the toolkit is turned on and has
 * checked courses. A snapshot read by course id. No user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class accessibility extends row_dataset {
    /** @var string Results per course. */
    public const TABLE = 'local_chronifycompliance_acsum';
    /** @var string Activities per course and type. */
    public const TABLE_ACTS = 'local_chronifycompliance_acact';
    /** @var string[] Kinds of error, in the toolkit's order (errorschecktype1 to 7). */
    public const KINDS = ['form', 'image', 'layout', 'link', 'media', 'table', 'text'];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'accessibility';
    }

    /**
     * Whether the toolkit is installed.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        global $DB;
        $dbman = $DB->get_manager();
        return $dbman->table_exists('tool_brickfield_summary') && $dbman->table_exists('tool_brickfield_cache_acts');
    }

    /**
     * Whether the toolkit is turned on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        global $CFG;
        return self::is_installed() && !empty($CFG->enableaccessibilitytools);
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => null, 'others' => []],
            self::TABLE_ACTS => ['user' => null, 'others' => []],
        ];
    }

    /**
     * Read checked courses after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        if (!self::is_installed()) {
            return [];
        }
        $fields = 's.*';
        return array_values($DB->get_records_sql(
            "SELECT s.courseid AS rowkey, {$fields}
               FROM {tool_brickfield_summary} s JOIN {course} c ON c.id = s.courseid
              WHERE s.courseid > :after ORDER BY s.courseid",
            ['after' => $after],
            0,
            $limit
        ));
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $courseids = array_map(fn($r) => (int) $r->courseid, $records);
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $checked = [];
        if ($DB->get_manager()->table_exists('tool_brickfield_schedule')) {
            $checked = array_map('intval', $DB->get_records_sql_menu(
                "SELECT instanceid, MAX(timeanalyzed) FROM {tool_brickfield_schedule}
                  WHERE contextlevel = :level AND instanceid {$insql} GROUP BY instanceid",
                $params + ['level' => CONTEXT_COURSE]
            ));
        }
        $rows = [];
        foreach ($records as $r) {
            $row = ['courseid' => (int) $r->courseid, 'checked' => $checked[(int) $r->courseid] ?? 0,
                'activities' => (int) $r->activities, 'failed' => (int) $r->activitiesfailed, 'errors' => 0];
            foreach (self::KINDS as $i => $kind) {
                $row['e' . $kind] = (int) ($r->{'errorschecktype' . ($i + 1)} ?? 0);
                $row['errors'] += $row['e' . $kind];
            }
            $rows[] = $row;
        }
        $acts = [];
        $rs = $DB->get_recordset_select(
            'tool_brickfield_cache_acts',
            "courseid {$insql}",
            $params,
            '',
            'id, courseid, component, totalactivities, failedactivities'
        );
        foreach ($rs as $r) {
            $acts[] = ['courseid' => (int) $r->courseid, 'component' => \core_text::substr((string) $r->component, 0, 100),
                'total' => (int) $r->totalactivities, 'failed' => (int) $r->failedactivities];
        }
        $rs->close();
        return [self::TABLE => $rows, self::TABLE_ACTS => $acts];
    }

    /**
     * Courses checked, with errors, and errors, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $t = $DB->get_record_sql(
            "SELECT COUNT(1) AS courses, COALESCE(SUM(CASE WHEN errors > 0 THEN 1 ELSE 0 END), 0) AS witherrors,
                    COALESCE(SUM(errors), 0) AS errors
               FROM {" . self::TABLE . "} WHERE pass = :pass",
            ['pass' => $this->pass]
        );
        return ['courses' => (int) $t->courses, 'witherrors' => (int) $t->witherrors, 'errors' => (int) $t->errors];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return self::is_installed() ? (int) $DB->get_field_sql('SELECT MAX(courseid) FROM {tool_brickfield_summary}') : 0;
    }
}
