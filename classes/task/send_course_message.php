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

use local_chronifycompliance\course\message;

/**
 * Sends a prepared message from the course report to many people in the background. Who gets it is worked out
 * again when the task runs, so people who caught up in the meantime are left out.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_course_message extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:sendcoursemessage', 'local_chronifycompliance');
    }

    /**
     * Send the message.
     */
    public function execute(): void {
        global $DB;
        if (!\local_chronifycompliance\local\features::on('messages')) {
            mtrace('Chronify.Compliance: Prepared messages is turned off.');
            return;
        }
        $data = (array) $this->get_custom_data();
        $course = $DB->get_record('course', ['id' => (int) ($data['courseid'] ?? 0)]);
        $sender = \core_user::get_user((int) ($data['senderid'] ?? 0));
        if (!$course || !$sender || $sender->deleted || !in_array($data['kind'] ?? '', message::KINDS, true)) {
            mtrace('Chronify.Compliance: prepared message skipped, the course or the sender no longer exists.');
            return;
        }
        $recipients = message::recipients($course, $data['kind'], (int) ($data['teacherid'] ?? 0));
        $userids = isset($data['userids']) && is_array($data['userids']) ? array_map('intval', $data['userids']) : null;
        if ($userids !== null) {
            // Sent at their usual time: only these people, and only if they still need it.
            $recipients = array_intersect_key($recipients, array_flip($userids));
        }
        $sent = message::deliver(
            $course,
            $sender,
            $data['kind'],
            (string) $data['text'],
            !empty($data['managers']),
            $recipients,
            (int) ($data['logid'] ?? 0),
            !empty($data['scheduled']) && $userids !== null ? count($userids) : 0
        );
        mtrace("Chronify.Compliance: prepared message sent to {$sent} people.");
    }
}
