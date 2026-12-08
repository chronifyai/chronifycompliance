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
 * People: one row per account (not deleted, not the guest) with account created, first and last access and the number
 * of courses with an active enrolment, plus a copy of the profile fields used to filter reports: the standard fields
 * department, institution, city and country, and every custom profile field the site has. A snapshot of the user
 * table, read by id, for the User access report and the profile field filters.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class people extends dataset {
    /** @var string One row per account. */
    public const TABLE = 'local_chronifycompliance_people';
    /** @var string Profile field values: one row per account and field with a value. */
    public const TABLE_FIELDS = 'local_chronifycompliance_userfield';
    /** @var string[] Standard profile fields copied, by their name in the user table. */
    public const STANDARD_FIELDS = ['department', 'institution', 'city', 'country'];
    /** @var string Prefix of custom profile fields, followed by the field's short name (as Moodle names them). */
    public const CUSTOM_PREFIX = 'profile_field_';
    /** @var int Longest value kept for filtering. */
    public const VALUE_LENGTH = 100;
    /** @var int Rows per batch. */
    private const MAX_BATCH = 2000;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'people';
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
     * Batch size.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return self::MAX_BATCH;
    }

    /**
     * Read accounts after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $CFG, $DB;
        $fields = implode(', ', self::STANDARD_FIELDS);
        $sql = "SELECT id AS rowkey, id AS userid, timecreated, firstaccess, lastaccess, suspended, {$fields}
                  FROM {user}
                 WHERE id > :after AND deleted = 0 AND id <> :guest
              ORDER BY id";
        return array_values($DB->get_records_sql($sql, ['after' => $after, 'guest' => (int) $CFG->siteguest], 0, $limit));
    }

    /**
     * Store a batch: the accounts, their number of courses and their profile field values.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        if (!$rows) {
            return;
        }
        $userids = array_map(fn($r) => (int) $r->userid, $rows);
        [$usql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');

        $courses = $DB->get_records_sql_menu(
            "SELECT ue.userid, COUNT(DISTINCT e.courseid)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid {$usql} AND ue.status = :active AND e.status = :enabled AND e.courseid <> :siteid
                    AND (ue.timeend = 0 OR ue.timeend > :now)
           GROUP BY ue.userid",
            $uparams + ['active' => ENROL_USER_ACTIVE, 'enabled' => ENROL_INSTANCE_ENABLED, 'siteid' => SITEID,
                'now' => time()]
        );

        $people = [];
        $values = [];
        foreach ($rows as $row) {
            $people[] = (object) [
                'pass' => $this->pass,
                'userid' => (int) $row->userid,
                'timecreated' => (int) $row->timecreated,
                'firstaccess' => (int) $row->firstaccess,
                'lastaccess' => (int) $row->lastaccess,
                'suspended' => (int) $row->suspended,
                'courses' => (int) ($courses[$row->userid] ?? 0),
            ];
            foreach (self::STANDARD_FIELDS as $field) {
                $this->add_value($values, (int) $row->userid, $field, (string) $row->$field);
            }
        }

        $records = $DB->get_recordset_sql(
            "SELECT d.id, d.userid, f.shortname, f.datatype, d.data
               FROM {user_info_data} d
               JOIN {user_info_field} f ON f.id = d.fieldid
              WHERE d.userid {$usql}",
            $uparams
        );
        foreach ($records as $r) {
            $field = self::CUSTOM_PREFIX . $r->shortname;
            $this->add_value($values, (int) $r->userid, $field, self::plain($r->datatype, (string) $r->data));
        }
        $records->close();

        $DB->insert_records(self::TABLE, $people);
        if ($values) {
            $DB->insert_records(self::TABLE_FIELDS, $values);
        }
    }

    /**
     * Add a non-empty value to a batch.
     *
     * @param array $values
     * @param int $userid
     * @param string $field
     * @param string $value
     */
    private function add_value(array &$values, int $userid, string $field, string $value): void {
        $value = trim($value);
        if ($value === '') {
            return;
        }
        $values[] = (object) [
            'pass' => $this->pass,
            'userid' => $userid,
            'field' => \core_text::substr($field, 0, 100),
            'value' => \core_text::substr($value, 0, self::VALUE_LENGTH),
        ];
    }

    /**
     * Value of a custom profile field as plain text: tags removed from long text, checkboxes as 1 or 0.
     *
     * @param string $datatype
     * @param string $data
     * @return string
     */
    public static function plain(string $datatype, string $data): string {
        if ($datatype === 'checkbox') {
            return $data ? '1' : '0';
        }
        if ($datatype === 'textarea') {
            return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($data), ENT_QUOTES)));
        }
        return $data;
    }

    /**
     * Pass complete: drop older passes and record today's totals.
     */
    public function end_pass(): void {
        global $DB;
        $this->delete_old_passes([self::TABLE, self::TABLE_FIELDS]);
        $totals = $DB->get_record_sql(
            "SELECT COUNT(1) AS people, COALESCE(SUM(CASE WHEN lastaccess = 0 THEN 1 ELSE 0 END), 0) AS neverloggedin
               FROM {" . self::TABLE . "} WHERE pass = :pass",
            ['pass' => $this->pass]
        );
        $this->set_totals(self::day_of(), (array) $totals);
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        $DB->delete_records(self::TABLE);
        $DB->delete_records(self::TABLE_FIELDS);
    }

    /**
     * User deleted.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['userid' => $userid]);
        $DB->delete_records(self::TABLE_FIELDS, ['userid' => $userid]);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {user}');
    }
}
