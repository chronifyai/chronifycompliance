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

use local_chronifycompliance\notify\sequences\membership;
use local_chronifycompliance\notify\sequences\sequence;

/**
 * Nudge sequences (every 15 minutes): who joins and leaves, then the steps that fell due, through the sender, so its
 * limits, the daily cap, weekends and Pause all apply.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_sequences extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:runsequences', 'local_chronifycompliance');
    }

    /**
     * Run them.
     */
    public function execute(): void {
        global $DB;
        if (!\local_chronifycompliance\local\features::on('sequences')) {
            mtrace('Chronify.Compliance: Nudge sequences is turned off.');
            return;
        }
        if (!sequence::site_on() && !$DB->record_exists(membership::TABLE, ['timestopped' => 0])) {
            return;
        }
        $sent = membership::run();
        mtrace('Chronify.Compliance: sequence steps sent ' . json_encode($sent) . '.');
    }
}
