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
use local_chronifycompliance\course\assessment;

/**
 * Tool: grades, assignments and quiz questions of one course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_assessment extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_assessment';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Assessment in one course: the median final grade, the pass mark and how many are below it,  ' .
            'assignments with submissions, late ones and work waiting for a grade (and the oldest wait in days),  ' .
            'quiz attempts, and the quiz questions that need a look with the share answering right and the  ' .
            'discrimination (how well a question tells strong from weak learners, from -1 to 1; under 0.1 is  ' .
            'poor). Suggestion codes: key (check the answer key), easy, fair, reversed.';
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
        $grades = assessment::grades($id);
        $questions = assessment::questions($id);
        $r = new result();
        $assignments = [];
        foreach (assessment::assignments($id, $context->now) as $a) {
            $assignments[] = ['assignment' => $a->name, 'due' => self::day($a->due), 'submitted' => $a->submitted,
                'late' => $a->late,
                'waiting_for_a_grade' => $a->waiting, 'oldest_wait_days' => $a->oldestdays];
        }
        $rows = [];
        foreach ($questions['questions'] as $q) {
            $rows[] = ['question' => $q->name, 'quiz' => $q->quiz, 'answers' => $q->attempts, 'right_percent' => $q->correct,
                'discrimination' => round($q->discrim / 100, 2), 'suggestion' => $q->suggestion ?: null];
        }
        $r->page($rows, $args);
        $r->figures = ['course' => context::course_name($course), 'final_grades' => count($grades['percents']),
            'median_grade_percent' => $grades['median'] === null ? null : round($grades['median'], 1),
            'pass_mark_percent' => $grades['gradepass'] ?: null, 'below_pass_mark' => $grades['below'],
            'category_median_grade_percent' => ($m = assessment::category_median($course)) === null ? null : round($m, 1),
            'question_answers' => $questions['attempts'], 'quiz_attempts' => assessment::quiz_attempts($id),
            'assignments' => $assignments];
        $r->data_of('grades', 'quizzes', 'assignments');
        $r->source(
            get_string('coursereport:tab:assessment', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $id, 'tab' => 'assessment'])
        );
        return $r;
    }
}
