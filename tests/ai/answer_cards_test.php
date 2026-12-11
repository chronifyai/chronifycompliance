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

namespace local_chronifycompliance\ai;

/**
 * Summary cards and charts on answers: a summary always gets its card, a chart asked for is drawn or the answer says it
 * could not be.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\ai\answer
 */
final class answer_cards_test extends \advanced_testcase {
    /**
     * A course summary as the tool gives it: figures only.
     *
     * @return result
     */
    private static function course_summary(): result {
        $r = new result();
        $r->figures = ['course_id' => 5, 'course' => 'Fire safety refresher', 'learners' => 212, 'completed' => 144,
            'completed_percent' => 68, 'overdue' => 9, 'stuck' => 4, 'health_score' => 84, 'target_percent' => 95,
            'more_needed_for_target' => 58];
        return $r->source('Summary', 'https://example.com/course.php?id=5');
    }

    public function test_a_course_summary_gets_its_card_without_being_asked(): void {
        $this->resetAfterTest();
        $results = ['c1' => ['name' => 'course_summary', 'args' => ['course' => 5], 'result' => self::course_summary()]];
        $out = answer::build(
            '{"text": "Fire safety refresher has 212 learners.", "report": null}',
            $results,
            'show the course summary'
        );
        $report = $out['report'];
        $this->assertSame('Fire safety refresher: summary', $report['title']);
        $this->assertSame(['Learners', 'Completed', 'Overdue', 'Health score'], array_column($report['figures'], 'label'));
        $this->assertSame('68%', $report['figures'][1]['value']);
        $this->assertSame(['percent' => 68, 'goal' => 95], array_intersect_key($report['target'], ['percent' => 1, 'goal' => 1]));
        $this->assertSame('68% of 95%', $report['target']['value']);
        $this->assertSame('58 more completions reach the target.', $report['target']['note']);
        // Saved as a dashboard, it reads the same summary again.
        $item = saved::clean(['t' => 'course_summary', 'a' => ['course' => 5], 's' => $report['spec']]);
        $this->assertSame(
            ['value' => 'completed_percent', 'goal' => 'target_percent', 'more' => 'more_needed_for_target'],
            $item['s']['target']
        );
    }

    public function test_a_report_the_model_chose_from_another_read_stays(): void {
        $this->resetAfterTest();
        $rows = new result();
        $rows->rows = [['name' => 'Ana', 'progress' => 40], ['name' => 'Ben', 'progress' => 70]];
        $results = ['c1' => ['name' => 'course_summary', 'args' => [], 'result' => self::course_summary()],
            'c2' => ['name' => 'course_learners', 'args' => [], 'result' => $rows]];
        $out = answer::build(
            '{"text": "Two learners.", "report": {"title": "Learners", "call": "c2", "chart": "progress"}}',
            $results,
            'who is in fire safety'
        );
        $this->assertSame('Learners', $out['report']['title']);
        $this->assertSame(['70', '40'], array_column($out['report']['chart'], 'value'));
    }

    public function test_a_chart_asked_for_is_drawn_from_what_was_read(): void {
        $this->resetAfterTest();
        // Weeks stay in their order; the model gave no report.
        $weeks = new result();
        $weeks->rows = [['week' => '1 Dec', 'completions' => 4], ['week' => '8 Dec', 'completions' => 9],
            ['week' => '15 Dec', 'completions' => 2]];
        $out = answer::build(
            '{"text": "Completions went up then down.", "report": null}',
            ['c1' => ['name' => 'course_timeline', 'args' => [], 'result' => $weeks]],
            'show me a graph of completions'
        );
        $this->assertSame(['1 Dec', '8 Dec', '15 Dec'], array_column($out['report']['chart'], 'label'));
        $this->assertStringNotContainsString('No chart', $out['text']);

        // A number some rows leave out: those rows are not drawn.
        $events = new result();
        $events->rows = [['day' => '11 Dec', 'kind' => 'messages'], ['day' => '8 Dec', 'kind' => 'due', 'count' => 12],
            ['day' => '1 Dec', 'kind' => 'due', 'count' => 3]];
        $out = answer::build(
            '{"text": "Two days with overdue learners.", "report": null}',
            ['c1' => ['name' => 'course_timeline', 'args' => [], 'result' => $events]],
            'graph the timeline'
        );
        $this->assertSame(['8 Dec', '1 Dec'], array_column($out['report']['chart'], 'label'));

        // Totals only: drawn as bars.
        $totals = new result();
        $totals->figures = ['valid' => 120, 'expiring_soon' => 14, 'lapsed' => 6];
        $out = answer::build(
            '{"text": "Most are valid.", "report": null}',
            ['c1' => ['name' => 'renewals', 'args' => [], 'result' => $totals]],
            'chart the renewals'
        );
        $this->assertSame(['Valid', 'Expiring soon', 'Lapsed'], array_column($out['report']['chart'], 'label'));
        $this->assertSame(answer::FIGURE_BARS, $out['report']['spec']['chart']);
    }

    public function test_a_chart_that_cannot_be_drawn_is_said(): void {
        $this->resetAfterTest();
        $words = new result();
        $words->figures = ['course' => 'Fire safety refresher'];
        $out = answer::build(
            '{"text": "Here it is.", "report": null}',
            ['c1' => ['name' => 'find_course', 'args' => [], 'result' => $words]],
            'plot it'
        );
        $this->assertStringEndsWith('No chart could be drawn from this data.', $out['text']);
    }
}
