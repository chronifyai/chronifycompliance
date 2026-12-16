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
use local_chronifycompliance\course\timeline;

/**
 * Tool: what happened in one course: completions, enrolments, due dates, teacher changes, health, messages.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_timeline extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_timeline';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Events of one course, newest first, over 7, 30, 90 or 365 days: completions, enrolments, due dates  ' .
            'passed, changes teachers made, forum activity, health changes and prepared messages sent (kind and  ' .
            'count only).';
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
        return self::course_param() + [
            'days' => [self::INT, 'Period in days: 7, 30, 90 (default) or 365.', false, 'enum' => timeline::PERIODS],
        ] + self::paging();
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
        $days = $args['days'] ?? timeline::DEFAULT_PERIOD;
        $rows = [];
        foreach (timeline::events($course, $days, timeline::KINDS, $context->now) as $e) {
            $row = ['day' => self::day((int) $e['time']), 'kind' => $e['kind'], 'type' => $e['type'],
                'count' => $e['count'] ?? null,
                'name' => isset($e['name']) ? strip_tags((string) $e['name']) : null];
            if (!empty($e['userid'])) {
                $row['person'] = $context->name((object) ['id' => (int) $e['userid']]);
            }
            $rows[] = array_filter($row, fn($v) => $v !== null);
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['course' => context::course_name($course), 'days' => $days, 'events' => count($rows)];
        $r->data_of('progress', 'coursechanges');
        $r->source(
            get_string('coursereport:tab:timeline', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $course->id, 'tab' => 'timeline'])
        );
        return $r;
    }
}
