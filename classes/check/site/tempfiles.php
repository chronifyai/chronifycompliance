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
 * The temp, cache and trash folders in moodledata hold over 5 GB (Warning), or grow week on week: at least a quarter
 * and 1 GB more than a week before (Info). Sizes come from the nightly task Note server sizes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tempfiles extends site_check {
    /** @var int Bytes over which it is a warning. */
    public const MAX_BYTES = 5 * 1024 * 1024 * 1024;
    /** @var float Growth over a week that counts. */
    public const GROWTH = 0.25;
    /** @var int Bytes the folders must have grown at least. */
    public const MIN_GROWTH = 1024 * 1024 * 1024;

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
            return $this->growth($total);
        }
        return [$this->security_finding(
            $complete ? 'check:tempfiles:message' : 'check:tempfiles:messageatleast',
            ['size' => display_size($total), 'folders' => implode(', ', $parts)],
            new \moodle_url('/admin/purgecaches.php')
        )];
    }

    /**
     * Info when the folders grew week on week.
     *
     * @param int $total Bytes now.
     * @return finding[]
     */
    private function growth(int $total): array {
        $history = server::folder_history();
        $before = null;
        // The day nearest to a week ago, 6 to 8 days back.
        foreach ([7, 6, 8] as $days) {
            $day = date('Ymd', time() - $days * DAYSECS);
            if (isset($history[$day])) {
                $before = (int) $history[$day];
                break;
            }
        }
        if ($before === null || $before <= 0 || $total - $before < self::MIN_GROWTH || $total < $before * (1 + self::GROWTH)) {
            return [];
        }
        return [$this->security_finding(
            'check:tempfiles:messagegrowing',
            ['size' => display_size($total), 'before' => display_size($before),
                'percent' => round(100 * ($total - $before) / $before)],
            new \moodle_url('/admin/purgecaches.php'),
            ['case' => 'growing'],
            self::SEVERITY_INFO
        )];
    }
}
