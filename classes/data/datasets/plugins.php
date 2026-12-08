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
 * Plugin usage: activity modules per course (instances, hidden ones), read from course_modules by id, and blocks per
 * course, counted once when the pass completes. Shows which plugins are used, where, and which are never used.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugins extends dataset {
    /** @var string Plugin instances per course. */
    public const TABLE = 'local_chronifycompliance_pluginfact';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'plugins';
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
     * Read course modules after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT cm.id AS rowkey, cm.course AS courseid, m.name, cm.visible, cm.deletioninprogress
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.id > :after
              ORDER BY cm.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Count a batch into the current pass.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        $counts = [];
        foreach ($rows as $row) {
            if (!empty($row->deletioninprogress)) {
                continue;
            }
            $key = $row->courseid . '/' . $row->name;
            $c = $counts[$key] ?? ['plugintype' => 'mod', 'plugin' => $row->name, 'courseid' => (int) $row->courseid,
                'instances' => 0, 'hidden' => 0, 'courses' => 0];
            $c['courses'] = 1;
            $c['instances']++;
            $c['hidden'] += (int) !$row->visible;
            $counts[$key] = $c;
        }
        $this->merge_counts(self::TABLE, ['plugintype', 'plugin', 'courseid'], $counts);
    }

    /**
     * Pass complete: add blocks in courses (and the site), drop older passes and record today's totals.
     */
    public function end_pass(): void {
        global $DB;
        $sql = "SELECT bi.blockname, ctx.instanceid AS courseid, COUNT(1) AS instances
                  FROM {block_instances} bi
                  JOIN {context} ctx ON ctx.id = bi.parentcontextid AND ctx.contextlevel = :course
              GROUP BY bi.blockname, ctx.instanceid";
        $inserts = [];
        $rs = $DB->get_recordset_sql($sql, ['course' => CONTEXT_COURSE]);
        foreach ($rs as $row) {
            $inserts[] = ['pass' => $this->pass, 'plugintype' => 'block', 'plugin' => $row->blockname,
                'courseid' => (int) $row->courseid, 'instances' => (int) $row->instances, 'hidden' => 0, 'courses' => 1];
            if (count($inserts) >= 1000) {
                $DB->insert_records(self::TABLE, $inserts);
                $inserts = [];
            }
        }
        $rs->close();
        if ($inserts) {
            $DB->insert_records(self::TABLE, $inserts);
        }
        $this->add_site_rows();
        $this->delete_old_passes([self::TABLE]);
        $concat = $DB->sql_concat('plugintype', "'_'", 'plugin');
        $totals = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT {$concat}) AS pluginsused,
                                               COALESCE(SUM(instances), 0) AS instances
                                          FROM {" . self::TABLE . "} WHERE pass = :pass AND courseid > 0",
            ['pass' => $this->pass]
        );
        $this->set_totals(self::day_of(), (array) $totals);
    }

    /**
     * One site row (course 0) per installed activity module and block: courses using it, instances and hidden
     * activities, so plugins nobody uses show with zeros.
     */
    private function add_site_rows(): void {
        global $DB;
        $sql = "SELECT plugintype, plugin, COUNT(1) AS courses, SUM(instances) AS instances, SUM(hidden) AS hidden
                  FROM {" . self::TABLE . "}
                 WHERE pass = :pass AND courseid > 0
              GROUP BY plugintype, plugin";
        $used = [];
        $rs = $DB->get_recordset_sql($sql, ['pass' => $this->pass]);
        foreach ($rs as $row) {
            $used[$row->plugintype . '_' . $row->plugin] = $row;
        }
        $rs->close();
        $inserts = [];
        foreach (['mod', 'block'] as $type) {
            foreach (array_keys(\core_component::get_plugin_list($type)) as $name) {
                $row = $used[$type . '_' . $name] ?? null;
                unset($used[$type . '_' . $name]);
                $inserts[] = ['pass' => $this->pass, 'plugintype' => $type, 'plugin' => $name, 'courseid' => 0,
                    'instances' => (int) ($row->instances ?? 0), 'hidden' => (int) ($row->hidden ?? 0),
                    'courses' => (int) ($row->courses ?? 0)];
            }
        }
        // Plugins with instances whose code is gone.
        foreach ($used as $row) {
            $inserts[] = ['pass' => $this->pass, 'plugintype' => $row->plugintype, 'plugin' => $row->plugin, 'courseid' => 0,
                'instances' => (int) $row->instances, 'hidden' => (int) $row->hidden, 'courses' => (int) $row->courses];
        }
        $DB->insert_records(self::TABLE, $inserts);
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
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_modules}');
    }
}
