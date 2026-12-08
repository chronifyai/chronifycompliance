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

namespace local_chronifycompliance\check\completion;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\course_check;
use local_chronifycompliance\local\readiness;
use stdClass;

/**
 * A course starting soon has self enrolment that closes before the start date, or opens after it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readyenrolment extends course_check {
    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'readyenrolment';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_INFO;
    }

    /**
     * Only courses that start within the next 30 days.
     *
     * @param stdClass $course
     * @return bool
     */
    public function applies_to_course(stdClass $course): bool {
        return readiness::starts_soon($course);
    }

    /**
     * Run the check: one finding per enabled self enrolment method whose window misses the start date.
     *
     * @param audit_context $context
     * @return \local_chronifycompliance\check\finding[]
     */
    public function run(audit_context $context): array {
        global $DB;
        $course = $context->course;
        $start = (int) $course->startdate;
        $date = get_string('strftimedate', 'langconfig');
        $findings = [];
        foreach (
            $DB->get_records(
                'enrol',
                ['courseid' => $course->id, 'enrol' => 'self', 'status' => ENROL_INSTANCE_ENABLED],
                'sortorder',
                'id, name, enrolstartdate, enrolenddate'
            ) as $instance
        ) {
            $closes = (int) $instance->enrolenddate;
            $opens = (int) $instance->enrolstartdate;
            if ($closes > 0 && $closes < $start) {
                $key = 'check:readyenrolment:closes';
                $when = $closes;
            } else if ($opens > $start) {
                $key = 'check:readyenrolment:opens';
                $when = $opens;
            } else {
                continue;
            }
            $findings[] = $this->make_finding(
                (int) $course->id,
                $key,
                ['date' => userdate($when, $date), 'start' => userdate($start, $date)],
                ['enrolid' => (int) $instance->id],
                null,
                ['enrolid' => (int) $instance->id]
            );
        }
        return $findings;
    }
}
