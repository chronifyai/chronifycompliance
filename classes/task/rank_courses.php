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
 * Ranks the courses that need a look this week, every night after the data refresh.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rank_courses extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:rankcourses', 'local_chronifycompliance');
    }

    /**
     * Rank the courses.
     */
    public function execute(): void {
        if (!\local_chronifycompliance\local\features::on('ranking')) {
            mtrace('Chronify.Compliance: Courses that need a look is turned off.');
            return;
        }
        $count = \local_chronifycompliance\course\week::rank();
        mtrace("Chronify.Compliance: {$count} courses need a look this week.");
    }
}
