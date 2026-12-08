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
 * Users are not asked to agree to a site or privacy policy: no policy page is set, or the Policies tool has no
 * active policy that must be accepted.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitepolicy extends security_check {
    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'sitepolicy';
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
        global $CFG, $DB;
        if (($CFG->sitepolicyhandler ?? '') === 'tool_policy') {
            // Active policies that logged in users must accept (audience all or logged in, not optional).
            // A policy's active version is its current version (archived versions are not current).
            $required = $DB->record_exists_sql(
                "SELECT 1
                   FROM {tool_policy} p
                   JOIN {tool_policy_versions} v ON v.id = p.currentversionid
                  WHERE v.optional = 0 AND v.archived = 0 AND v.audience IN (0, 1)"
            );
            if ($required) {
                return [];
            }
            return [$this->security_finding(
                'check:sitepolicy:messagetool',
                [],
                new \moodle_url('/admin/tool/policy/managedocs.php'),
                ['case' => 'tool']
            )];
        }
        if (trim((string) ($CFG->sitepolicy ?? '')) !== '') {
            return [];
        }
        return [$this->security_finding(
            'check:sitepolicy:message',
            [],
            self::settings('privacysettings'),
            ['case' => 'none']
        )];
    }
}
