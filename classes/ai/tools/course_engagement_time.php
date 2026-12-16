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
use local_chronifycompliance\course\engagement;
use local_chronifycompliance\course\summary;
use local_chronifycompliance\course\timing;

/**
 * Tool: activity, forums, feedback and time spent in one course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_engagement_time extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_engagement_time';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Engagement in one course: learners active each week over 13 weeks and the trend, forum posts and  ' .
            'unanswered discussions, H5P attempts, feedback responses and rating, badges; and time: each  ' .
            'learner\'s measured time in bands, the median, and the weekly total. Time is shown only when time  ' .
            'tracking is on; otherwise the note says so.';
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
        $weeks = engagement::weekly_active($id, $context->now);
        $counts = engagement::counts($id, $context->now);
        $unanswered = engagement::unanswered($id, $context->now);
        $rows = [];
        foreach ($weeks as $w) {
            $rows[] = ['week_of' => self::day((int) $w['start']), 'active_learners' => (int) $w['count']];
        }
        $r = (new result())->page($rows, ['limit' => result::MAX_ROWS]);
        $r->figures = ['course' => context::course_name($course),
            'weeks_down' => max(0, engagement::trend(array_column($weeks, 'count'))),
            'weeks_up' => max(0, -engagement::trend(array_column($weeks, 'count'))),
            'forum_posts_90_days' => (int) $counts['posts'], 'unanswered_discussions' => (int) $unanswered['total'],
            'h5p_attempts' => (int) $counts['h5p'], 'feedback_responses' => (int) $counts['responses'],
            'feedback_rating' => $counts['rating'], 'badges_issued' => (int) $counts['badges']];
        if (\local_chronifycompliance\local\timetrack::enabled()) {
            $time = timing::learners($id);
            $seconds = array_values($time['seconds']);
            sort($seconds);
            $r->figures += ['learners_with_time' => count($seconds),
                'median_minutes' => $seconds ? (int) round(summary::median($seconds) / MINSECS) : null,
                'median_minutes_of_completers' => $time['completed'] ? (int) round(summary::median(array_values($time['completed']))
                    / MINSECS) : null];
        } else {
            $r->notes[] = 'Time tracking is off on this site, so no measured time is available.';
        }
        $r->data_of('forums', 'progress');
        $r->source(
            get_string('coursereport:tab:engagement', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $id, 'tab' => 'engagement'])
        );
        return $r;
    }
}
