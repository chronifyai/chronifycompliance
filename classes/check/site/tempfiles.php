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
 * The temp, cache and trash folders in moodledata hold over 5 GB.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tempfiles extends site_check {
    /** @var int Bytes over which it is a warning. */
    public const MAX_BYTES = 5 * 1024 * 1024 * 1024;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'tempfiles';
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
        $folders = server::folders();
        $total = 0;
        $complete = true;
        $parts = [];
        foreach ($folders as $name => [$bytes, $done]) {
            $total += (int) $bytes;
            $complete = $complete && $done;
            if ($bytes > 0) {
                $parts[] = $name . ' ' . display_size((int) $bytes);
            }
        }
        if ($total <= self::MAX_BYTES) {
            return [];
        }
        return [$this->security_finding(
            $complete ? 'check:tempfiles:message' : 'check:tempfiles:messageatleast',
            ['size' => display_size($total), 'folders' => implode(', ', $parts)],
            new \moodle_url('/admin/purgecaches.php')
        )];
    }
}
