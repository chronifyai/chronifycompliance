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
 * Little free disk space where moodledata lives: under 10% or under 5 GB (Warning), under 5% (Critical).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class diskspace extends site_check {
    /** @var float Share free under which it is a warning. */
    public const WARN_SHARE = 0.10;
    /** @var float Share free under which it is critical. */
    public const CRIT_SHARE = 0.05;
    /** @var int Bytes free under which it is a warning. */
    public const WARN_BYTES = 5 * 1024 * 1024 * 1024;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'diskspace';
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
        $disk = server::disk();
        if (!$disk || $disk['total'] <= 0) {
            return [];
        }
        $share = $disk['free'] / $disk['total'];
        if ($share >= self::WARN_SHARE && $disk['free'] >= self::WARN_BYTES) {
            return [];
        }
        return [$this->site_finding(
            'check:diskspace:message',
            ['free' => display_size((int) $disk['free']), 'percent' => round(100 * $share, 1)],
            [],
            $share < self::CRIT_SHARE ? self::SEVERITY_CRITICAL : null
        )];
    }
}
