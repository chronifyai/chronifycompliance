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

namespace local_chronifycompliance\fixhelp;

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\local\finding_store;

/**
 * Check again: run the check of one finding on its course (or the site) now, and say whether the problem is gone.
 * Checks only read; the audit stores the result like any other audit.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recheck {
    /** @var string The problem is gone. */
    public const FIXED = 'fixed';
    /** @var string The problem is still there. */
    public const OPEN = 'open';
    /** @var string A new SCORM package waits for its analysis, so the answer comes later. */
    public const WAITING = 'waiting';

    /**
     * Run the finding's check again.
     *
     * @param finding $finding
     * @return array Keys: state (FIXED, OPEN or WAITING), others (open findings of the same check in the same place).
     */
    public static function run(finding $finding): array {
        if ($finding->courseid === (int) SITEID) {
            site_auditor::audit(true, [$finding->checkid]);
            $waiting = 0;
        } else {
            $result = course_auditor::audit($finding->courseid, true, [$finding->checkid]);
            $waiting = $finding->cmid && str_starts_with($finding->checkid, 'scorm') ? (int) $result->waiting : 0;
        }
        $now = finding_store::get((int) $finding->id);
        if ($now->status === finding::STATUS_OPEN) {
            $state = self::OPEN;
        } else if ($waiting) {
            $state = self::WAITING;
        } else {
            $state = self::FIXED;
        }
        $others = array_filter(
            finding_store::get_course_findings($finding->courseid),
            fn(finding $f) => $f->checkid === $finding->checkid && (int) $f->id !== (int) $finding->id
        );
        return ['state' => $state, 'others' => count($others)];
    }
}
