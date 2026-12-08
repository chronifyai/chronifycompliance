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
use local_chronifycompliance\local\renewals;

/**
 * Certifications: for each person, the latest completion of every course with a renewal period (set in the plugin)
 * and the latest certificate with an expiry date (when the certificate tool tool_certificate is installed), with when
 * it expires. A snapshot of the course completions, read by id, then the certificates.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certifications extends row_dataset {
    /** @var string Certifications held. */
    public const TABLE = 'local_chronifycompliance_cert';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'certifications';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [self::TABLE => ['user' => 'userid', 'others' => []]];
    }

    /**
     * Read completions of courses with a renewal period after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $courses = array_keys(renewals::get());
        if (!$courses) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED);
        $sql = "SELECT cc.id AS rowkey, cc.course, cc.userid, cc.timecompleted, c.fullname
                  FROM {course_completions} cc
                  JOIN {course} c ON c.id = cc.course
                  JOIN {user} u ON u.id = cc.userid AND u.deleted = 0
                 WHERE cc.id > :after AND cc.timecompleted > 0 AND cc.course {$insql}
              ORDER BY cc.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after] + $params, 0, $limit));
    }

    /**
     * Rows of a batch.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $months = renewals::get();
        $rows = [];
        foreach ($records as $r) {
            $rows[] = ['certkey' => 'c' . $r->course, 'name' => \core_text::substr((string) $r->fullname, 0, 1333),
                'courseid' => (int) $r->course, 'userid' => (int) $r->userid, 'timecompleted' => (int) $r->timecompleted,
                'expires' => renewals::expiry((int) $r->timecompleted, $months[(int) $r->course])];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Add the latest certificate with an expiry of each person and template.
     */
    protected function finish_pass(): void {
        global $DB;
        if (!$DB->get_manager()->table_exists('tool_certificate_issues')) {
            return;
        }
        $issues = $DB->get_recordset_sql(
            "SELECT i.userid, i.templateid, MAX(i.courseid) AS courseid, MAX(i.timecreated) AS timecreated,
                    MAX(i.expires) AS expires, MAX(t.name) AS name
               FROM {tool_certificate_issues} i
               JOIN {tool_certificate_templates} t ON t.id = i.templateid
               JOIN {user} u ON u.id = i.userid AND u.deleted = 0
              WHERE i.expires > 0
           GROUP BY i.userid, i.templateid"
        );
        $rows = [];
        foreach ($issues as $issue) {
            $rows[] = ['pass' => $this->pass, 'certkey' => 't' . $issue->templateid,
                'name' => \core_text::substr((string) $issue->name, 0, 1333), 'courseid' => (int) $issue->courseid,
                'userid' => (int) $issue->userid, 'timecompleted' => (int) $issue->timecreated, 'expires' => (int) $issue->expires];
            if (count($rows) >= 1000) {
                $DB->insert_records(self::TABLE, $rows);
                $rows = [];
            }
        }
        $issues->close();
        $DB->insert_records(self::TABLE, $rows);
    }

    /**
     * Valid, expiring and lapsed today, for the change over time.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $params = ['pass' => $this->pass, 'now' => time()];
        return [
            'valid' => $DB->count_records_select(self::TABLE, 'pass = :pass AND expires > :now', $params),
            'lapsed' => $DB->count_records_select(self::TABLE, 'pass = :pass AND expires <= :now', $params),
        ];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_completions}');
    }
}
