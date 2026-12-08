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
 * A course starting soon has an assignment or quiz due before the course starts or after it ends.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readyduedates extends course_check {
    /** @var string[] Module => its due date field. */
    public const DUE_FIELDS = ['assign' => 'duedate', 'quiz' => 'timeclose'];

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'readyduedates';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_WARNING;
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
     * Run the check: one finding per activity due outside the course dates.
     *
     * @param audit_context $context
     * @return \local_chronifycompliance\check\finding[]
     */
    public function run(audit_context $context): array {
        global $DB;
        $course = $context->course;
        $start = (int) $course->startdate;
        $end = (int) $course->enddate;
        $date = get_string('strftimedate', 'langconfig');
        $findings = [];
        $modinfo = get_fast_modinfo($course);
        foreach (self::DUE_FIELDS as $modname => $field) {
            $dues = $DB->get_records_select_menu(
                $modname,
                "course = :course AND {$field} > 0",
                ['course' => $course->id],
                '',
                "id, {$field}"
            );
            foreach ($modinfo->get_instances_of($modname) as $instanceid => $cm) {
                $due = (int) ($dues[$instanceid] ?? 0);
                if (!$due || $cm->deletioninprogress) {
                    continue;
                }
                if ($end && $due > $end) {
                    $key = 'check:readyduedates:after';
                } else if ($due < $start) {
                    $key = 'check:readyduedates:before';
                } else {
                    continue;
                }
                $findings[] = $this->make_finding(
                    (int) $course->id,
                    $key,
                    ['name' => $cm->get_formatted_name(), 'due' => userdate($due, $date), 'start' => userdate($start, $date),
                        'end' => $end ? userdate($end, $date) : ''],
                    ['due' => $due],
                    (int) $cm->id
                );
            }
        }
        return $findings;
    }
}
