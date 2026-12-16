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
use local_chronifycompliance\course\summary;

/**
 * Tool: one course next to its category, the site and its last run.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_compare extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_compare';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Compares one course with others: its completion percent against the median of its category\'s other  ' .
            'courses and of the site, the number of courses in the category, its median time against the usual,  ' .
            'and its last run (the previous term or the same weeks a year ago) when that was kept. Comparisons  ' .
            'are associations, not causes.';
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
        return self::course_param();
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
        $c = summary::compare($course);
        $learners = summary::learners((int) $course->id, $context->now)['learners'];
        $forecast = summary::forecast($course, $learners, $context->now);
        $time = summary::time($course);
        $r = new result();
        $r->figures = ['course' => context::course_name($course), 'completed_percent' => $c['percent'],
            'category_median_percent' => $c['category'], 'site_median_percent' => $c['site'],
                'other_courses_in_category' => $c['peers'],
            'median_minutes' => $time['median'] ? (int) round($time['median'] / MINSECS) : null,
            'usual_median_minutes' => $time['usual'] ? (int) round($time['usual'] / MINSECS) : null];
        $last = $forecast['lastrun'];
        if ($last) {
            $r->figures += ['last_run' => (string) $last['name'], 'last_run_percent_at_this_point' => $last['then'],
                'last_run_percent_at_end' => $last['end']];
        } else {
            $r->notes[] = 'No last run was kept for this course yet.';
        }
        $r->data_of('progress');
        $r->source(get_string('coursereport:tab:summary', 'local_chronifycompliance'), context::url(
            'course.php',
            ['id' => $course->id]
        ));
        return $r;
    }
}
