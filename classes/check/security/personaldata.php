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
 * The roles everyone gets (authenticated user, guest, and the default front page role) are allowed capabilities that
 * show other people's personal data across the site, such as every user's grades or full profile details, beyond what
 * Moodle gives these roles by default.
 *
 * Capabilities that also risk configuration, data loss or scripts are left to riskyroles, so one capability is
 * reported once.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class personaldata extends security_check {
    /** @var int How many capability names the message lists. */
    private const EXAMPLES = 3;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'personaldata';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_CRITICAL;
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        global $CFG, $DB;
        $roleids = array_unique(array_filter([
            (int) ($CFG->defaultuserroleid ?? 0),
            (int) ($CFG->guestroleid ?? 0),
            (int) ($CFG->defaultfrontpageroleid ?? 0),
        ]));
        if (!$roleids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($roleids, SQL_PARAMS_NAMED);
        $params += ['contextid' => \context_system::instance()->id, 'allow' => CAP_ALLOW];
        $personal = $DB->sql_bitand('c.riskbitmask', RISK_PERSONAL);
        $other = $DB->sql_bitand('c.riskbitmask', riskyroles::RISKS);
        $records = $DB->get_records_sql(
            "SELECT rc.id, rc.roleid, rc.capability
               FROM {role_capabilities} rc
               JOIN {capabilities} c ON c.name = rc.capability
              WHERE rc.roleid {$insql} AND rc.contextid = :contextid AND rc.permission = :allow
                    AND {$personal} <> 0 AND {$other} = 0
           ORDER BY rc.capability",
            $params
        );
        $roles = role_fix_names($DB->get_records_list('role', 'id', $roleids));
        $defaults = [];
        foreach ($roles as $roleid => $role) {
            $defaults[$roleid] = $role->archetype ? get_default_capabilities($role->archetype) : [];
        }
        $caps = [];
        foreach ($records as $record) {
            if (($defaults[$record->roleid][$record->capability] ?? null) === CAP_ALLOW) {
                continue;
            }
            $caps[$record->roleid][] = $record->capability;
        }
        $findings = [];
        foreach ($caps as $roleid => $names) {
            $examples = array_map(fn(string $name) => get_capability_string($name), array_slice($names, 0, self::EXAMPLES));
            $findings[] = $this->security_finding(
                'check:personaldata:message',
                ['role' => $roles[$roleid]->localname ?? (string) $roleid, 'count' => count($names),
                    'examples' => implode(', ', $examples)],
                new \moodle_url('/admin/roles/define.php', ['action' => 'view', 'roleid' => $roleid]),
                ['roleid' => (int) $roleid]
            );
        }
        return $findings;
    }
}
