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

use local_chronifycompliance\notify\notification;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\schedule;
use local_chronifycompliance\notify\sender;

/**
 * Every few minutes: sends the notifications that go out right away, and queues each scheduled notification that is due
 * (daily, weekly, monthly or quarterly) as its own ad hoc task.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_notifications extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:sendnotifications', 'local_chronifycompliance');
    }

    /**
     * Send and queue.
     */
    public function execute(): void {
        if (!\local_chronifycompliance\local\features::on('notify')) {
            mtrace('Chronify.Compliance: Notifications is turned off.');
            return;
        }
        $now = time();
        \local_chronifycompliance\notify\dashboard::needs_look();
        foreach (registry::all() as $n) {
            $rule = registry::rule($n);
            if (!$rule->enabled) {
                continue;
            }
            if ($n->get_schedule() === notification::NOW) {
                $result = sender::run($n, $now);
                if ($result['sent']) {
                    mtrace("Chronify.Compliance: {$n->get_id()} sent {$result['sent']}.");
                }
            } else if (schedule::due($n->get_schedule(), $rule->settings, max($rule->lastrun, $rule->enabledtime), $now)) {
                if ((int) $rule->settings['skip'] >= schedule::last_slot($n->get_schedule(), $rule->settings, $now)) {
                    // Skip this once, from Coming up.
                    registry::save($n, ['lastrun' => $now, 'settings' => ['skip' => 0]]);
                    mtrace("Chronify.Compliance: {$n->get_id()} skipped this once.");
                    continue;
                }
                $task = new send_notification();
                $task->set_custom_data(['id' => $n->get_id()]);
                \core\task\manager::queue_adhoc_task($task, true);
                mtrace("Chronify.Compliance: {$n->get_id()} queued.");
            }
        }
    }
}
