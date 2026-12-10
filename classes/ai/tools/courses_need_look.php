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

/**
 * Tool: the courses that need a look this week, ranked by the nightly task.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courses_need_look extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'courses_need_look';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Courses that need a look this week, most urgent first, as ranked every night. Reasons: notready  ' .
            '(starting within 14 days and not ready), stuck (learners stopped at the same activity), atrisk  ' .
            '(required training due within 7 days and less than half done), behind (5 or more submissions waiting  ' .
            'over a week), worse (health down 10 points in 4 weeks). Details hold the figures behind the reason.  ' .
            'Only courses the asker sees.';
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
        return self::paging();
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
        $ranked = \local_chronifycompliance\course\week::get(0);
        $rows = [];
        foreach ($ranked['courses'] as $row) {
            if (!$context->scope->allows_course((int) $row->courseid)) {
                continue;
            }
            $course = $DB->get_record('course', ['id' => $row->courseid]);
            if (!$course) {
                continue;
            }
            $details = array_filter((array) $row->details, fn($v) => is_scalar($v));
            $rows[] = ['course_id' => (int) $course->id, 'course' => context::course_name($course),
                'reason' => (string) $row->reason,
                'details' => $details];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['courses_needing_a_look' => count($rows)];
        $time = $ranked['courses'] ? max(array_map(fn($c) => (int) $c->timecreated, $ranked['courses'])) : 0;
        $r->dataof = $time ?: null;
        $r->source(get_string('nav:completion', 'local_chronifycompliance'), context::url('completion.php'));
        return $r;
    }
}
