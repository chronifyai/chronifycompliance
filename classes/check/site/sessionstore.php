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
 * Sessions are kept in the database or in files on a site with 1,000 or more people active in 30 days.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sessionstore extends site_check {
    /** @var int People active in 30 days from which a faster store helps. */
    public const MIN_ACTIVE = 1000;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'sessionstore';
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
        $store = server::sessions();
        if (!in_array($store, ['database', 'file'], true)) {
            return [];
        }
        $active = $DB->count_records_select('user', 'deleted = 0 AND lastaccess > :since', ['since' => time() - 30 * DAYSECS]);
        if ($active < self::MIN_ACTIVE) {
            return [];
        }
        return [$this->security_finding(
            'check:sessionstore:message:' . $store,
            ['active' => $active],
            self::settings('sessionhandling')
        )];
    }
}
