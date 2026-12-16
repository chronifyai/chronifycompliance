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

use local_chronifycompliance\dash\briefing;
use local_chronifycompliance\dash\store;

/**
 * Sends each dashboard set to Every Monday to its owner at 7:00 AM: its briefing as a Moodle notification, so the
 * person chooses web, email or the app. Worked out as the owner, so it holds only what they may see.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_dashboards extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:senddashboards', 'local_chronifycompliance');
    }

    /**
     * Send the dashboards of the day.
     */
    public function execute(): void {
        if (!\local_chronifycompliance\local\features::on('dashboards')) {
            mtrace('Chronify.Compliance: Dashboards is turned off.');
            return;
        }
        $sent = 0;
        foreach (store::scheduled() as $dash) {
            try {
                if (self::send($dash)) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                mtrace("Chronify.Compliance: dashboard {$dash->id} not sent: " . $e->getMessage());
            }
        }
        \core\cron::setup_user();
        \local_chronifycompliance\local\scope::reset();
        mtrace("Chronify.Compliance: {$sent} dashboards sent.");
    }

    /**
     * Send one dashboard to its owner.
     *
     * @param \stdClass $dash With items decoded.
     * @return bool
     */
    public static function send(\stdClass $dash): bool {
        $user = \core_user::get_user((int) $dash->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return false;
        }
        \core\cron::setup_user($user);
        \local_chronifycompliance\local\scope::reset();
        if (!\local_chronifycompliance\local\scope::for_user((int) $user->id)->any()) {
            return false;
        }
        $name = format_string($dash->name);
        $b = (new briefing($name, $dash->items, \local_chronifycompliance\warn\measures::for_items($dash->items)))->export();
        $url = new \moodle_url('/local/chronifycompliance/dashboards.php', ['id' => $dash->id]);
        $lines = array_merge(array_column($b['changed'], 'text'), array_map(fn($a) => '- ' . $a['text'], $b['actions']));
        $message = new \core\message\message();
        $message->component = 'local_chronifycompliance';
        $message->name = 'dashboard';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->courseid = SITEID;
        $message->subject = get_string('brief:subject', 'local_chronifycompliance', $b['headline']);
        $message->fullmessage = $b['headline'] . "\n\n" . implode("\n", $lines) . "\n\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = briefing::pdf_html($b) . \html_writer::tag('p', \html_writer::link(
            $url,
            get_string('brief:open', 'local_chronifycompliance')
        ));
        $message->smallmessage = $b['headline'];
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $name;
        return (bool) message_send($message);
    }
}
