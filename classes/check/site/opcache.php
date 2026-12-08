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
 * PHP opcache is off, or its memory is nearly full so scripts keep being compiled again. Read as the plugin's pages
 * last saw it (the command line, where tasks run, has its own opcache settings).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class opcache extends site_check {
    /** @var float Share of opcache memory free under which it counts as nearly full. */
    public const MIN_FREE = 0.05;
    /** @var int Days a note of opcache stays valid. */
    public const MAX_AGE_DAYS = 30;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'opcache';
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
        $note = server::opcache();
        if (!$note || (int) ($note['time'] ?? 0) < time() - self::MAX_AGE_DAYS * DAYSECS) {
            return [];
        }
        $url = new \moodle_url('/report/performance/index.php');
        if (empty($note['enabled'])) {
            return [$this->security_finding('check:opcache:messageoff', [], $url, ['case' => 'off'])];
        }
        $total = (int) $note['used'] + (int) $note['free'];
        if (!empty($note['full']) || ($total > 0 && (int) $note['free'] / $total < self::MIN_FREE)) {
            return [$this->security_finding('check:opcache:messagefull', [
                'free' => $total > 0 ? round(100 * (int) $note['free'] / $total) : 0,
                'size' => display_size($total),
            ], $url, ['case' => 'full'])];
        }
        return [];
    }
}
