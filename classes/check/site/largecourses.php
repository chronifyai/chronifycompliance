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

namespace local_chronifycompliance\check\site;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_check;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\storage;

/**
 * Courses using over 5 GB of files, with the share in backups, from the storage data.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class largecourses extends site_check {
    /** @var int Bytes over which a course is large. */
    public const MAX_BYTES = 5 * 1024 * 1024 * 1024;
    /** @var int Courses named in the message. */
    public const NAMED = 5;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'largecourses';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_INFO;
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        global $DB;
        $pass = dataset::get_complete_pass('storage');
        if (!$pass) {
            return [];
        }
        $rows = $DB->get_records_sql(
            "SELECT courseid, SUM(bytes) AS bytes, SUM(CASE WHEN component = 'backup' THEN bytes ELSE 0 END) AS backup
               FROM {" . storage::TABLE . "}
              WHERE pass = :pass AND courseid > 0
           GROUP BY courseid
             HAVING SUM(bytes) > :max
           ORDER BY SUM(bytes) DESC",
            ['pass' => $pass, 'max' => self::MAX_BYTES]
        );
        if (!$rows) {
            return [];
        }
        $courses = $DB->get_records_list('course', 'id', array_slice(array_keys($rows), 0, self::NAMED), '', 'id, shortname');
        $names = [];
        $bytes = 0;
        $backup = 0;
        foreach ($rows as $courseid => $row) {
            $bytes += (int) $row->bytes;
            $backup += (int) $row->backup;
            if (isset($courses[$courseid])) {
                $names[] = format_string($courses[$courseid]->shortname) . ' (' . display_size((int) $row->bytes) . ')';
            }
        }
        return [$this->security_finding(
            'check:largecourses:message',
            ['count' => count($rows), 'names' => implode(', ', $names), 'backup' => $bytes ? round(100 * $backup / $bytes) : 0],
            new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'storage'])
        )];
    }
}
