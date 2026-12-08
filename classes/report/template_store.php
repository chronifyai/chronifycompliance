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

namespace local_chronifycompliance\report;

/**
 * Filter templates: filters of a report saved under a name by one administrator, private to them.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_store {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_template';
    /** @var int Longest name. */
    public const NAME_LENGTH = 60;
    /** @var int Most templates per person and report. */
    public const MAX_PER_REPORT = 50;

    /**
     * Templates of a person for a report, by name.
     *
     * @param int $userid
     * @param string $reportid
     * @return \stdClass[] With id, name and filters (array).
     */
    public static function get_templates(int $userid, string $reportid): array {
        global $DB;
        $records = $DB->get_records(
            self::TABLE,
            ['userid' => $userid, 'report' => $reportid],
            'name, id',
            'id, name, filters'
        );
        foreach ($records as $record) {
            $record->filters = (array) json_decode($record->filters, true);
        }
        return array_values($records);
    }

    /**
     * One template of a person.
     *
     * @param int $id
     * @param int $userid
     * @return \stdClass|null
     */
    public static function get_template(int $id, int $userid): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $id, 'userid' => $userid]);
        if (!$record) {
            return null;
        }
        $record->filters = (array) json_decode($record->filters, true);
        return $record;
    }

    /**
     * Save the filters under a name. A template with the same name is replaced.
     *
     * @param int $userid
     * @param string $reportid
     * @param string $name
     * @param filters $filters
     * @return int Template id.
     * @throws \moodle_exception When the name is empty or the person has too many templates.
     */
    public static function save(int $userid, string $reportid, string $name, filters $filters): int {
        global $DB;
        $name = \core_text::substr(trim(clean_param($name, PARAM_TEXT)), 0, self::NAME_LENGTH);
        if ($name === '') {
            throw new \moodle_exception('template:noname', 'local_chronifycompliance');
        }
        $now = time();
        $json = json_encode($filters->get_people_filters());
        $existing = $DB->get_record(self::TABLE, ['userid' => $userid, 'report' => $reportid, 'name' => $name]);
        if ($existing) {
            $DB->update_record(self::TABLE, (object) ['id' => $existing->id, 'filters' => $json, 'timemodified' => $now]);
            return (int) $existing->id;
        }
        if ($DB->count_records(self::TABLE, ['userid' => $userid, 'report' => $reportid]) >= self::MAX_PER_REPORT) {
            throw new \moodle_exception('template:toomany', 'local_chronifycompliance', '', self::MAX_PER_REPORT);
        }
        return (int) $DB->insert_record(self::TABLE, (object) ['userid' => $userid, 'report' => $reportid, 'name' => $name,
            'filters' => $json, 'timecreated' => $now, 'timemodified' => $now]);
    }

    /**
     * Delete a template of a person.
     *
     * @param int $id
     * @param int $userid
     * @return bool Whether it existed.
     */
    public static function delete(int $id, int $userid): bool {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['id' => $id, 'userid' => $userid])) {
            return false;
        }
        $DB->delete_records(self::TABLE, ['id' => $id, 'userid' => $userid]);
        return true;
    }

    /**
     * Whether a template holds the given filters.
     *
     * @param \stdClass $template
     * @param filters $filters
     * @return bool
     */
    public static function matches(\stdClass $template, filters $filters): bool {
        return filters::from_array($template->filters)->get_people_filters() == $filters->get_people_filters();
    }
}
