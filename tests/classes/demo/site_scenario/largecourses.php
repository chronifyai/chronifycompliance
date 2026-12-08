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
 * A course with 6 GB of files, most in backups, fails; a small course passes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class largecourses extends site_scenario {
    /**
     * Fail state.
     *
     * @param \testing_data_generator $generator
     */
    public function fail(\testing_data_generator $generator): void {
        global $DB;
        $course = $generator->create_course(['shortname' => 'LARGE']);
        set_config('pass_storage', 1000, 'local_chronifycompliance');
        $DB->insert_record('local_chronifycompliance_filefact', ['pass' => 1000, 'courseid' => $course->id,
            'component' => 'backup', 'filearea' => 'course', 'files' => 40, 'bytes' => 5 * 1073741824]);
        $DB->insert_record('local_chronifycompliance_filefact', ['pass' => 1000, 'courseid' => $course->id,
            'component' => 'mod_resource', 'filearea' => 'content', 'files' => 10, 'bytes' => 1073741824]);
    }

    /**
     * Pass state.
     *
     * @param \testing_data_generator $generator
     */
    public function pass(\testing_data_generator $generator): void {
        global $DB;
        $DB->delete_records('local_chronifycompliance_filefact');
    }
}
