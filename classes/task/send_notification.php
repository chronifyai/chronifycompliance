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

use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;

/**
 * Sends one scheduled notification (a digest, a reminder round) to everyone it is for.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_notification extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:sendnotification', 'local_chronifycompliance');
    }

    /**
     * Send it.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $n = registry::get((string) ($data->id ?? ''));
        if (!$n) {
            return;
        }
        $result = sender::run($n, null, !empty($data->force));
        mtrace("Chronify.Compliance: {$n->get_id()} sent {$result['sent']}, skipped " . array_sum($result['skipped']) . '.');
    }
}
