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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\course\training;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\local\required;

/**
 * Tool: required training across the asker's courses, and who is overdue.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class required_training extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'required_training';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Required training in the courses the asker sees: each required course with its rule, people,  ' .
            'completed, overdue (a lapsed renewal included) and due within 30 days. With a course id, the people  ' .
            'overdue or due soon in that course with their due day.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COMPLIANCE;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['course' => [self::INT, 'A course id for its people. Empty for every required course.', false, 'min' => 1]]
            + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        $r = new result();
        if (!empty($args['course'])) {
            $course = $context->course($args['course']);
            $rows = [];
            $people = $DB->get_records_sql(
                "SELECT userid, MIN(due) AS due, MAX(kind) AS kind, MAX(progress) AS progress
                   FROM {local_chronifycompliance_odue}
                  WHERE pass = :pass AND courseid = :courseid AND due > 0 AND due < :soon AND (kind = :renewal OR timecompleted = 0)
               GROUP BY userid ORDER BY MIN(due)",
                ['pass' => dataset::get_complete_pass('overdue'), 'courseid' => $course->id, 'renewal' => 'renewal',
                    'soon' => $context->now + 30 * DAYSECS]
            );
            foreach ($people as $p) {
                $rows[] = ['person_id' => (int) $p->userid, 'person' => $context->name((object) ['id' => $p->userid]),
                    'due' => self::day((int) $p->due), 'overdue' => (int) $p->due < $context->now,
                    'lapsed_renewal' => $p->kind === 'renewal', 'progress_percent' => (int) $p->progress];
            }
            $r->page($rows, $args);
            $r->figures = ['course' => context::course_name($course),
                'overdue' => count(array_filter($rows, fn($x) => $x['overdue'])),
                'due_within_30_days' => count(array_filter($rows, fn($x) => !$x['overdue']))];
        } else {
            $rows = [];
            foreach (required::get() as $courseid => $rule) {
                if (!$context->scope->allows_course($courseid) || !($course = $DB->get_record('course', ['id' => $courseid]))) {
                    continue;
                }
                $f = training::figures($courseid, $context->now);
                $rows[] = ['course_id' => $courseid, 'course' => context::course_name($course),
                    'due_days_after_enrolment' => $rule['days'] ?? null, 'due_date' => self::day((int) ($rule['date'] ?? 0)),
                    'people' => (int) $f['people'], 'completed' => (int) $f['completed'], 'overdue' => (int) $f['overdue'],
                    'due_within_30_days' => (int) $f['duesoon']];
            }
            usort($rows, fn($a, $b) => $b['overdue'] <=> $a['overdue']);
            $r->page($rows, $args);
            $r->figures = ['required_courses' => count($rows), 'overdue' => array_sum(array_column($rows, 'overdue')),
                'due_within_30_days' => array_sum(array_column($rows, 'due_within_30_days'))];
        }
        $r->data_of('overdue');
        $r->source(
            get_string('report:overduetraining:name', 'local_chronifycompliance'),
            context::url('reports.php', ['report' => 'overduetraining'])
        );
        return $r;
    }
}
