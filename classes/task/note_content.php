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

use local_chronifycompliance\content\finder;
use local_chronifycompliance\data\dataset;

/**
 * Content findings per course (nightly, 4:45, after the refresh): what the course report's Content tab shows.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class note_content extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:notecontent', 'local_chronifycompliance');
    }

    /**
     * Work out the findings of every course with learners.
     */
    public function execute(): void {
        global $DB;
        if (!\local_chronifycompliance\local\features::on('content')) {
            mtrace('Chronify.Compliance: Content findings is turned off.');
            return;
        }
        $ids = $DB->get_fieldset_sql(
            "SELECT DISTINCT courseid FROM {local_chronifycompliance_progress} WHERE pass = :pass",
            ['pass' => dataset::get_complete_pass('progress')]
        );
        $courses = 0;
        $findings = 0;
        foreach (array_chunk($ids, 100) as $chunk) {
            foreach ($DB->get_records_list('course', 'id', $chunk) as $course) {
                $findings += finder::note($course);
                $courses++;
            }
        }
        mtrace("Chronify.Compliance: {$findings} content findings in {$courses} courses.");
    }
}
