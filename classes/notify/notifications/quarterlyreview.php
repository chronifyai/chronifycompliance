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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\framework\loader;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\notify\item;

/**
 * Quarterly review: on the first day of each quarter, to the compliance contact, a reminder to review the frameworks
 * with how many controls are not met.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quarterlyreview extends compliance_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'quarterlyreview';
    }

    /**
     * Quarterly.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::QUARTERLY;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'notmet', 'frameworks', 'link'];
    }

    /**
     * This quarter's reminder.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $notmet = 0;
        $frameworks = 0;
        foreach (loader::get_all() as $framework) {
            $summary = result_store::get_summary($framework->id);
            if ($summary['timeevaluated']) {
                $frameworks++;
                $notmet += (int) ($summary['counts']['notmet'] ?? 0);
            }
        }
        $quarter = 'q' . date('Y', $now) . '-' . (intdiv((int) date('n', $now) - 1, 3) + 1);
        return [new item(
            $quarter,
            self::contacts(),
            ['notmet' => $notmet, 'frameworks' => $frameworks],
            new \moodle_url('/local/chronifycompliance/frameworks.php')
        )];
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item(
            'sample',
            [(int) $user->id],
            ['notmet' => 4, 'frameworks' => 3],
            new \moodle_url('/local/chronifycompliance/frameworks.php')
        );
    }
}
