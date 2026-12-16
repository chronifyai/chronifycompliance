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

use local_chronifycompliance\local\renewals;
use local_chronifycompliance\recert\due;
use local_chronifycompliance\recert\history;
use local_chronifycompliance\fix\fixer;

/**
 * Nightly: opens a course again for people whose renewal is due, in courses where Reset when due is on.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recertify extends \core\task\scheduled_task {
    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:recertify', 'local_chronifycompliance');
    }

    /**
     * Reset everyone due, one transaction per person.
     */
    public function execute(): void {
        if (!\local_chronifycompliance\local\features::on('recert')) {
            mtrace('Chronify.Compliance: Recertification is turned off.');
            return;
        }
        $counts = self::run(time());
        mtrace('Chronify.Compliance: opened ' . array_sum($counts) . ' completions again in ' . count(array_filter($counts))
            . ' courses for renewal.');
    }

    /**
     * Reset everyone due now.
     *
     * @param int $now
     * @return array course id => people reset
     */
    public static function run(int $now): array {
        global $DB;
        $periods = renewals::get();
        $counts = [];
        foreach (renewals::resets() as $courseid => $mode) {
            if (empty($periods[$courseid]) || !$DB->record_exists('course', ['id' => $courseid, 'enablecompletion' => 1])) {
                continue;
            }
            $counts[$courseid] = 0;
            foreach (array_keys(due::now($courseid, $periods[$courseid], $mode, $now)) as $userid) {
                try {
                    if (fixer::reset_completion($courseid, $userid, history::DUE, 0, $now)) {
                        $counts[$courseid]++;
                    }
                } catch (\Throwable $e) {
                    mtrace("Chronify.Compliance: could not reset course {$courseid} for user {$userid}: " . $e->getMessage());
                }
            }
        }
        if (array_sum($counts)) {
            \local_chronifycompliance\data\refresher::request('certifications');
        }
        return $counts;
    }
}
