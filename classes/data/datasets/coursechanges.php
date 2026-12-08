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
 * Course changes: who created, changed or deleted the course settings, a section or an activity, and when, read from
 * the standard log incrementally. The course report shows them on the Teachers and Timeline tabs, so a drop in health
 * or a wave of stuck learners can be traced to the change that came before it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coursechanges extends dataset {
    /** @var string Changes per course. */
    public const TABLE = 'local_chronifycompliance_cchange';
    /** @var array Event name => [what changed, how]. */
    public const EVENTS = [
        '\\core\\event\\course_updated' => ['course', 'updated'],
        '\\core\\event\\course_section_created' => ['section', 'created'],
        '\\core\\event\\course_section_updated' => ['section', 'updated'],
        '\\core\\event\\course_section_deleted' => ['section', 'deleted'],
        '\\core\\event\\course_module_created' => ['module', 'created'],
        '\\core\\event\\course_module_updated' => ['module', 'updated'],
        '\\core\\event\\course_module_deleted' => ['module', 'deleted'],
    ];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'coursechanges';
    }

    /**
     * First log id to read: the start of the first load period.
     *
     * @return int
     */
    public function get_start(): int {
        return (new moduleviews())->get_start();
    }

    /**
     * Read log rows after the high water mark. Every row is read so the high water mark moves on; only changes are kept.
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
            'id AS rowkey, eventname, courseid, userid, objectid, contextlevel, contextinstanceid, other, timecreated',
            0,
            $limit
        ));
    }

    /**
     * Keep the changes of a batch.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        $changes = [];
        foreach ($rows as $row) {
            if (!isset(self::EVENTS[$row->eventname]) || (int) $row->courseid <= 0 || (int) $row->courseid === (int) SITEID) {
                continue;
            }
            [$target, $action] = self::EVENTS[$row->eventname];
            $other = self::other((string) $row->other);
            $changes[] = [
                'courseid' => (int) $row->courseid,
                'userid' => max(0, (int) $row->userid),
                'target' => $target,
                'action' => $action,
                'cmid' => $target === 'module' ? (int) $row->objectid : 0,
                'objectid' => (int) $row->objectid,
                'modname' => \core_text::substr((string) ($other['modulename'] ?? ''), 0, 64),
                'name' => \core_text::substr(strip_tags((string) ($other['name'] ?? '')), 0, 255),
                'timecreated' => (int) $row->timecreated,
            ];
        }
        if ($changes) {
            $DB->insert_records(self::TABLE, $changes);
        }
    }

    /**
     * The "other" data of a log row.
     *
     * @param string $other
     * @return array
     */
    private static function other(string $other): array {
        if ($other === '' || $other === 'N;') {
            return [];
        }
        // Moodle writes JSON; rows from much older versions are left without a name.
        $decoded = json_decode($other, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
    }

    /**
     * Person deleted: their changes stay, without their id.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
        global $DB;
        $DB->set_field(self::TABLE, 'userid', 0, ['userid' => $userid]);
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
     * Changes older than the retention period go.
     *
     * @param int $days
     * @return int
     */
    public function delete_older_than(int $days): int {
        global $DB;
        $params = ['old' => time() - $days * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, 'timecreated < :old', $params);
        $DB->delete_records_select(self::TABLE, 'timecreated < :old', $params);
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
