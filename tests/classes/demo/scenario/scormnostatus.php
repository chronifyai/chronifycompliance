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

namespace local_chronifycompliance\tests\demo\scenario;

use local_chronifycompliance\tests\demo\scenario;

/**
 * Demo course for the scormnostatus check: five learner attempts in which the package never reported a status.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scormnostatus extends scenario {
    /**
     * Scenario id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'scormnostatus';
    }

    /**
     * Checks expected to report findings.
     *
     * @return string[]
     */
    public function get_expected_checks(): array {
        return ['scormnostatus'];
    }

    /**
     * Create the course.
     *
     * @param \testing_data_generator $generator
     * @param int $categoryid
     * @return \stdClass
     */
    public function create(\testing_data_generator $generator, int $categoryid): \stdClass {
        global $DB;
        $course = $generator->create_course($this->course_defaults($categoryid, $this->get_fullname()));
        $scorm = $this->create_scorm($generator, (int) $course->id, 'scorm12_single');
        $scoid = (int) $DB->get_field('scorm_scoes', 'id', ['scorm' => $scorm->id, 'scormtype' => 'sco']);
        $elementid = $DB->get_field('scorm_element', 'id', ['element' => 'cmi.core.session_time'])
            ?: $DB->insert_record('scorm_element', ['element' => 'cmi.core.session_time']);
        for ($i = 0; $i < 5; $i++) {
            $user = $generator->create_and_enrol($course, 'student');
            $attemptid = $DB->insert_record('scorm_attempt', ['userid' => $user->id, 'scormid' => $scorm->id, 'attempt' => 1]);
            $DB->insert_record('scorm_scoes_value', ['scoid' => $scoid, 'attemptid' => $attemptid, 'elementid' => $elementid,
                'value' => '00:01:00', 'timemodified' => time()]);
        }
        $this->require_activities((int) $course->id, [(int) $scorm->cmid]);
        return $course;
    }
}
