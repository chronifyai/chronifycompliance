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

namespace local_chronifycompliance\check\completion;

use local_chronifycompliance\local\readiness;

/**
 * A course starting soon does not track completion.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readycompletion extends readiness_check {
    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'readycompletion';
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
     * Readiness item.
     *
     * @return string
     */
    protected function get_item(): string {
        return readiness::COMPLETION;
    }

    /**
     * Not when activities track completion: Completion tracking off covers that.
     *
     * @param array $details
     * @return bool
     */
    protected function reports(array $details): bool {
        return empty($details['tracked']);
    }
}
