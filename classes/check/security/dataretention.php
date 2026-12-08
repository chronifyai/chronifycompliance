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
 * No retention period is set for personal data: the data registry has no default purpose for the site or for users,
 * or the task that finds expired data is turned off.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dataretention extends security_check {
    /** @var string The core task that flags data past its retention period. */
    public const TASK = '\\tool_dataprivacy\\task\\expired_retention_period';

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'dataretention';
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
        $findings = [];
        $missing = [];
        foreach (['context_system' => 'site', 'context_user' => 'users'] as $level => $name) {
            if ((int) get_config('tool_dataprivacy', $level . '_purpose') <= 0) {
                $missing[] = get_string('check:dataretention:' . $name, 'local_chronifycompliance');
            }
        }
        if ($missing) {
            $findings[] = $this->security_finding(
                'check:dataretention:message',
                ['levels' => implode(', ', $missing)],
                new \moodle_url('/admin/tool/dataprivacy/defaults.php'),
                ['case' => 'purpose']
            );
        }
        $task = \core\task\manager::get_scheduled_task(self::TASK);
        if ($task && $task->get_disabled()) {
            $findings[] = $this->security_finding(
                'check:dataretention:messagetask',
                [],
                new \moodle_url('/admin/tool/task/scheduledtasks.php'),
                ['case' => 'task']
            );
        }
        return $findings;
    }
}
