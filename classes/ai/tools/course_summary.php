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
 * Tool: one course in numbers, as on the Summary tab of the course report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_summary extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_summary';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'One course in numbers: learners (teachers left out), completed and the share completed, active in 30  ' .
            'days, overdue on required training and the earliest due date, stuck learners and where most stopped,  ' .
            'work waiting for a grade, open critical problems, health score now and a month ago, the forecast to  ' .
            'the end date against the target, and the quiz question that most needs a look.';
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
        $id = (int) $course->id;
        $learners = summary::learners($id, $context->now);
        $overdue = summary::overdue($id, $context->now);
        $stuck = summary::stuck($id, $context->now);
        $grading = summary::grading($id, $context->now);
        $health = summary::health($id);
        $forecast = summary::forecast($course, $learners['learners'], $context->now);
        $question = summary::weakest_question($id);
        $criticals = summary::criticals($id);
        $r = new result();
        $r->figures = [
            'course_id' => $id,
            'course' => context::course_name($course),
            'start' => self::day((int) $course->startdate),
            'end' => self::day((int) $course->enddate),
            'learners' => $learners['learners'],
            'completed' => $learners['completed'],
            'completed_percent' => $learners['percent'],
            'active_in_30_days' => $learners['active'],
            'overdue' => $overdue['count'],
            'overdue_since' => self::day($overdue['due']),
            'stuck' => $stuck['count'],
            'most_stuck_at' => $stuck['top'] ? $stuck['top']['name'] : null,
            'most_stuck_count' => $stuck['top'] ? $stuck['top']['count'] : null,
            'waiting_for_a_grade' => $grading['waiting'],
            'waiting_over_a_week' => $grading['week'],
            'critical_problems' => count($criticals),
            'health_score' => $health['score'],
            'health_score_a_month_ago' => $health['monthago'],
            'forecast_percent_by_end' => $forecast['projected'],
            'target_percent' => $forecast['target'],
            'more_needed_for_target' => $forecast['needed'],
        ];
        if ($question) {
            $r->figures += ['question_to_review' => (string) $question->name, 'question_quiz' => (string) $question->quiz,
                'question_wrong_percent' => (int) $question->wrongpercent,
                'question_discrimination' => $question->discrim === null ? null : round((int) $question->discrim / 100, 2)];
        }
        $rows = [];
        foreach ($criticals as $f) {
            $rows[] = ['problem' => $f->get_message(), 'check' => $f->checkid];
        }
        $r->page($rows, ['limit' => 20]);
        $r->data_of('progress', 'overdue', 'dropoff');
        $r->source(get_string('coursereport:tab:summary', 'local_chronifycompliance'), context::url('course.php', ['id' => $id]));
        return $r;
    }
}
