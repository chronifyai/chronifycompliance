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
use local_chronifycompliance\plugins\advisories;
use local_chronifycompliance\plugins\installed;

/**
 * Installed add-on plugins with a known security problem, from the advisories that ship with this plugin: one finding
 * per plugin, Critical when the installed release is older than the fix, Warning when the release cannot be compared.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pluginvulnerable extends security_check {
    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'pluginvulnerable';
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
        $findings = [];
        foreach (installed::addons() as $plugin) {
            $found = advisories::affecting($plugin);
            if (!$found) {
                continue;
            }
            $unknown = !empty($found[0]['unknown']);
            $fixed = advisories::fixed_in($found);
            $findings[] = $this->security_finding(
                $unknown ? 'check:pluginvulnerable:unknown'
                    : (count($found) === 1 ? 'check:pluginvulnerable:messageone' : 'check:pluginvulnerable:message'),
                ['name' => $plugin->name, 'release' => $plugin->release ?: (string) $plugin->version,
                    'count' => count($found), 'title' => $found[0]['title'], 'fixed' => $fixed],
                new \moodle_url('/admin/plugins.php', ['contribonly' => 1]),
                ['component' => $plugin->component],
                $unknown ? self::SEVERITY_WARNING : self::SEVERITY_CRITICAL
            );
        }
        return $findings;
    }
}
