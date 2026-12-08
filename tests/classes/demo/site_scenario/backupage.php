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

namespace local_chronifycompliance\tests\demo\site_scenario;

use local_chronifycompliance\tests\demo\site_scenario;

/**
 * Automated backups on with the newest success 10 days ago fails; a success today passes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backupage extends site_scenario {
    /**
     * Fail state.
     *
     * @param \testing_data_generator $generator
     */
    public function fail(\testing_data_generator $generator): void {
        global $DB;
        set_config('backup_auto_active', 1, 'backup');
        $course = $generator->create_course();
        $DB->delete_records('backup_courses');
        $DB->insert_record('backup_courses', ['courseid' => $course->id, 'laststarttime' => time() - 10 * DAYSECS,
            'lastendtime' => time() - 10 * DAYSECS, 'laststatus' => '1', 'nextstarttime' => 0]);
    }

    /**
     * Pass state.
     *
     * @param \testing_data_generator $generator
     */
    public function pass(\testing_data_generator $generator): void {
        global $DB;
        set_config('backup_auto_active', 1, 'backup');
        $course = $generator->create_course();
        $DB->delete_records('backup_courses');
        $DB->insert_record('backup_courses', ['courseid' => $course->id, 'laststarttime' => time() - HOURSECS,
            'lastendtime' => time() - 60, 'laststatus' => '1', 'nextstarttime' => 0]);
    }
}
