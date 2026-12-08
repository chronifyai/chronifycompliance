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

use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\tests\demo\scenario;

/**
 * Demo course for the completedfast check: 12 learners completed a healthy course, 9 in about an hour of active time and
 * 3 in five minutes, all this week.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completedfast extends scenario {
    /**
     * Scenario id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'completedfast';
    }

    /**
     * Checks expected to report findings.
     *
     * @return string[]
     */
    public function get_expected_checks(): array {
        return ['completedfast'];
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
        $assign = $this->create_graded_assign($generator, (int) $course->id);
        $this->require_activities((int) $course->id, [(int) $assign->cmid]);
        $day = timetrack::day(time() - 7 * DAYSECS);
        if (!timetrack::start_day() || timetrack::start_day() > $day) {
            set_config('timetrackstart', $day, 'local_chronifycompliance');
        }
        for ($i = 0; $i < 12; $i++) {
            $username = 'cd-demo-fast-' . $i;
            $user = $DB->get_record('user', ['username' => $username, 'deleted' => 0])
                ?: $generator->create_user(['username' => $username, 'firstname' => 'Demo', 'lastname' => 'Learner ' . ($i + 1)]);
            $generator->enrol_user($user->id, $course->id, 'student');
            $DB->insert_record(timetrack::TABLE_DAY, ['userid' => $user->id, 'courseid' => $course->id, 'cmid' => 0,
                'kind' => timetrack::KIND_COURSE, 'day' => $day, 'seconds' => $i < 3 ? 300 : HOURSECS]);
            $DB->insert_record('course_completions', ['course' => $course->id, 'userid' => $user->id,
                'timeenrolled' => time() - 7 * DAYSECS, 'timestarted' => time() - 7 * DAYSECS,
                'timecompleted' => time() - 6 * DAYSECS, 'reaggregate' => 0]);
        }
        return $course;
    }
}
