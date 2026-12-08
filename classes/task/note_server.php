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

namespace local_chronifycompliance\task;

/**
 * Nightly: notes the size of the temp, cache and trash folders in moodledata, so the tempfiles check can tell when they
 * grow week on week without reading the folders itself.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class note_server extends \core\task\scheduled_task {
    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:noteserver', 'local_chronifycompliance');
    }

    /**
     * Note the folder sizes.
     */
    public function execute(): void {
        $folders = \local_chronifycompliance\check\site\server::note_folders();
        mtrace('Chronify.Compliance: temp, cache and trash folders hold '
            . display_size((int) array_sum(array_map(fn($f) => (int) $f[0], $folders))) . '.');
    }
}
