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
 * People cannot contact the privacy officer, or no role is chosen as privacy officer, so data requests reach only
 * site administrators. One click fix for the contact setting.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class privacyofficer extends security_check {
    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'privacyofficer';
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
     * Info findings that still mean a framework control is not met.
     *
     * @return string[]
     */
    public function get_gap_messages(): array {
        return ['check:privacyofficer:messagerole'];
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        $findings = [];
        if (!get_config('tool_dataprivacy', 'contactdataprotectionofficer')) {
            $findings[] = $this->setting_finding(
                'check:privacyofficer:messagecontact',
                [],
                self::settings('privacysettings'),
                'contactdataprotectionofficer',
                'tool_dataprivacy',
                '1',
                'fix:setting:contactdataprotectionofficer',
                ['case' => 'contact']
            );
        }
        if (trim((string) get_config('tool_dataprivacy', 'dporoles')) === '') {
            $findings[] = $this->security_finding(
                'check:privacyofficer:messagerole',
                [],
                self::settings('privacysettings'),
                ['case' => 'role'],
                self::SEVERITY_INFO
            );
        }
        return $findings;
    }
}
