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

/**
 * Ad hoc tasks pile up: one has waited over an hour, or more than 1,000 are due.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class adhocbacklog extends site_check {
    /** @var int Seconds a due task may wait. */
    public const MAX_WAIT = HOURSECS;
    /** @var int Due tasks at most. */
    public const MAX_QUEUE = 1000;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'adhocbacklog';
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
        $now = time();
        $row = $DB->get_record_sql(
            "SELECT COUNT(1) AS due, MIN(COALESCE(nextruntime, timecreated)) AS oldest
               FROM {task_adhoc}
              WHERE (nextruntime IS NULL OR nextruntime <= :now) AND timestarted IS NULL",
            ['now' => $now]
        );
        $due = (int) ($row->due ?? 0);
        $wait = $due && $row->oldest ? $now - (int) $row->oldest : 0;
        if ($due <= self::MAX_QUEUE && $wait <= self::MAX_WAIT) {
            return [];
        }
        return [$this->security_finding(
            'check:adhocbacklog:message',
            ['count' => $due, 'wait' => format_time($wait)],
            new \moodle_url('/admin/tool/task/adhoctasks.php')
        )];
    }
}
