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

namespace local_chronifycompliance\check\security;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\security_check;

/**
 * Data requests (export or delete) waiting more than a month. GDPR asks for an answer within one month.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class datarequests extends security_check {
    /** @var int Days a request may wait. */
    public const DAYS = 30;
    /** @var int[] Request statuses still waiting for someone: pending, preprocessing, awaiting approval, approved,
     * processing. */
    public const WAITING = [0, 1, 2, 3, 4];

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'datarequests';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_WARNING;
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(self::WAITING, SQL_PARAMS_NAMED);
        $params['before'] = time() - self::DAYS * DAYSECS;
        $row = $DB->get_record_sql("SELECT COUNT(1) AS n, MIN(timecreated) AS oldest
                                      FROM {tool_dataprivacy_request}
                                     WHERE status {$in} AND timecreated < :before", $params);
        if (!$row || !(int) $row->n) {
            return [];
        }
        return [$this->security_finding(
            'check:datarequests:message',
            ['count' => (int) $row->n, 'days' => (int) floor((time() - (int) $row->oldest) / DAYSECS)],
            new \moodle_url('/admin/tool/dataprivacy/datarequests.php')
        )];
    }
}
