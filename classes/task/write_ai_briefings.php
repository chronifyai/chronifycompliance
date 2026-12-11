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

use local_chronifycompliance\ai\briefing;

/**
 * Writes the weekly AI briefing early on Monday, as each site administrator, so it holds only what they may see. The
 * notification Your week with Chronify sends it at 7:00. Runs whenever AI is connected and on; the site's limits apply.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class write_ai_briefings extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:writeaibriefings', 'local_chronifycompliance');
    }

    /**
     * Write this week's briefings.
     */
    public function execute(): void {
        if (!\local_chronifycompliance\ai\settings::enabled()) {
            mtrace('Chronify.Compliance: AI is not connected; no briefings.');
            return;
        }
        $written = 0;
        foreach (get_admins() as $user) {
            if ($user->deleted || $user->suspended) {
                continue;
            }
            try {
                \core\cron::setup_user($user);
                \local_chronifycompliance\local\scope::reset();
                $out = briefing::write();
                if ($out && $out['status'] === \local_chronifycompliance\ai\chat::OK) {
                    $written++;
                }
            } catch (\Throwable $e) {
                mtrace("Chronify.Compliance: briefing for user {$user->id} not written: " . $e->getMessage());
            }
        }
        \core\cron::setup_user();
        \local_chronifycompliance\local\scope::reset();
        mtrace("Chronify.Compliance: {$written} briefings written.");
    }
}
