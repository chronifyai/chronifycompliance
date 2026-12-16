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
use local_chronifycompliance\course\suggest;
use local_chronifycompliance\course\training;

/**
 * Tool: required training, renewals and suggested resets in one course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_training extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_training';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Required training in one course: whether it is required and its rule, the renewal period in months,  ' .
            'people it applies to, completed, overdue (a lapsed renewal included), due within 30 days and lapsing  ' .
            'within 60, and the suggested resets (kind activity: take the new version of a changed activity; kind  ' .
            'renewal: a lapsed renewal) with each person.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COURSES;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return self::course_param() + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $course = $context->course($args['course']);
        $id = (int) $course->id;
        $f = training::figures($id, $context->now);
        $rows = [];
        foreach (suggest::for_course($id, $context->now) as $s) {
            $rows[] = ['kind' => $s->kind, 'person_id' => (int) $s->userid,
                'person' => $context->name((object) ['id' => $s->userid]),
                'done_percent' => isset($s->done) ? (int) $s->done : null, 'due' => self::day((int) ($s->due ?? 0))];
        }
        $r = (new result())->page($rows, $args);
        $rule = $f['rule'];
        $r->figures = ['course' => context::course_name($course), 'required' => $rule !== null,
            'due_days_after_enrolment' => $rule['days'] ?? null, 'due_date' => self::day((int) ($rule['date'] ?? 0)),
            'renewal_months' => $f['months'] ?: null, 'people' => (int) $f['people'], 'completed' => (int) $f['completed'],
            'overdue' => (int) $f['overdue'], 'due_within_30_days' => (int) $f['duesoon'],
                'lapsing_within_60_days' => (int) $f['lapsing'],
            'suggested_resets' => count($rows)];
        $r->data_of('overdue', 'certifications');
        $r->source(
            get_string('coursereport:tab:training', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $id, 'tab' => 'training'])
        );
        return $r;
    }
}
