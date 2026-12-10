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
use local_chronifycompliance\content\view;
use local_chronifycompliance\course\activities;
use local_chronifycompliance\course\summary;

/**
 * Tool: the activities of one course: who reached them, where learners stop, and content findings.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_activities extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_activities';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Activities of one course in order: how many learners reached each and the share, the usual minutes  ' .
            'spent, work waiting for a grade, learners stuck before it. Then the content findings: dead ends  ' .
            '(learners stuck before an activity with an open problem), trouble (more learners leave there than  ' .
            'before), questions most get wrong, activities most skip, slow activities, each with why and the  ' .
            'number behind it.';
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
        $learners = summary::learners((int) $course->id, $context->now)['learners'];
        $rows = [];
        foreach (activities::all($course, $learners) as $a) {
            $rows[] = ['position' => $a->position, 'activity' => (string) $a->name, 'type' => (string) $a->modname,
                'reached' => $a->reached, 'reached_percent' => $a->percent,
                'usual_minutes' => $a->median ? (int) round($a->median / MINSECS) : null, 'waiting_for_a_grade' => $a->waiting,
                'stuck_before_it' => $a->stuck];
        }
        $r = (new result())->page($rows, $args);
        $findings = [];
        $csv = view::csv($course);
        array_shift($csv);
        foreach ($csv as $line) {
            $findings[] = ['kind' => $line[0], 'what' => $line[1], 'why' => $line[2], 'number' => $line[3],
                'dismissed' => $line[4] !== ''];
        }
        $r->figures = ['course' => context::course_name($course), 'activities' => count($rows), 'learners' => $learners,
            'content_findings' => count($findings), 'content_findings_list' => array_slice($findings, 0, 30)];
        $r->data_of('dropoff', 'cmtime');
        $r->source(
            get_string('coursereport:tab:activities', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $course->id, 'tab' => 'activities'])
        );
        $r->source(
            get_string('coursereport:tab:content', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $course->id, 'tab' => 'content'])
        );
        return $r;
    }
}
