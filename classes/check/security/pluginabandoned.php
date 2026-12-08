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
use local_chronifycompliance\plugins\installed;

/**
 * Add-on plugins that are no longer kept up to date: the installed release is more than three years old (its version
 * number gives the date) and Moodle's own update check knows nothing newer. One finding per plugin.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pluginabandoned extends security_check {
    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'pluginabandoned';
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
        foreach (installed::addons() as $plugin) {
            if ($plugin->component === 'local_chronifycompliance' || !installed::abandoned($plugin)) {
                continue;
            }
            $findings[] = $this->security_finding(
                'check:pluginabandoned:message',
                ['name' => $plugin->name, 'date' => userdate($plugin->released, get_string('strftimedate', 'langconfig')),
                    'years' => installed::ABANDONED_YEARS],
                new \moodle_url('/admin/plugins.php', ['contribonly' => 1]),
                ['component' => $plugin->component]
            );
        }
        return $findings;
    }
}
