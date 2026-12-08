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

namespace local_chronifycompliance\learner;

#[\PHPUnit\Framework\Attributes\CoversClass(activity_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(timeline_data::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_export::class)]
/**
 * Tests for one person's grades, quizzes, assignments, forums, badges, competencies and messages.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\learner\activity_data
 * @covers     \local_chronifycompliance\learner\timeline_data
 * @covers     \local_chronifycompliance\learner\report_export
 */
final class activity_data_test extends \advanced_testcase {
    /**
     * Rows of the datasets read back for one person, and the Assessment and Engagement tabs.
     */
    public function test_activity(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Safeguarding']);
        $user = $gen->create_and_enrol($course, 'student');
        $other = $gen->create_and_enrol($course, 'student');
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Final check', 'attempts' => 3]);
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Reflection log',
            'duedate' => time() - DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Risk upload', 'duedate' => time() - 3 * DAYSECS]);
        $forum = $gen->create_module('forum', ['course' => $course->id, 'name' => 'Questions']);
        foreach (['grades', 'quizzes', 'assignments', 'forums', 'badges', 'competencies', 'messages', 'progress'] as $id) {
            set_config('pass_' . $id, 1, 'local_chronifycompliance');
        }
        $p = 'local_chronifycompliance_';
        $DB->insert_record($p . 'progress', ['pass' => 1, 'userid' => $user->id, 'courseid' => $course->id, 'timeenrolled' => 1,
            'timecompleted' => 0, 'done' => 1, 'total' => 3, 'progress' => 33, 'lastaccess' => time(), 'lastactivity' => time(),
            'risk' => 20]);
        $DB->insert_records($p . 'gfact', [
            ['pass' => 1, 'courseid' => $course->id, 'userid' => $user->id, 'percent' => 41, 'gradepass' => 70, 'passed' => 0,
                'timemodified' => time()],
            ['pass' => 1, 'courseid' => $course->id, 'userid' => $other->id, 'percent' => 81, 'gradepass' => 70, 'passed' => 1,
                'timemodified' => time()],
        ]);
        $DB->insert_record($p . 'qitem', ['pass' => 1, 'quizid' => $quiz->id, 'cmid' => $quiz->cmid, 'courseid' => $course->id,
            'name' => 'Final check']);
        foreach ([1 => 40, 2 => 60] as $attempt => $score) {
            $DB->insert_record($p . 'qatt', ['pass' => 1, 'quizid' => $quiz->id, 'cmid' => $quiz->cmid, 'courseid' => $course->id,
                'userid' => $user->id, 'attempt' => $attempt, 'score' => $score, 'passed' => 0, 'timefinish' => time() - $attempt,
                'duration' => 60]);
        }
        $DB->insert_record($p . 'asub', ['pass' => 1, 'assignid' => $assign->id, 'cmid' => $assign->cmid, 'courseid' => $course->id,
            'userid' => $user->id, 'timesubmitted' => time(), 'duedate' => time() - DAYSECS, 'late' => 1, 'waiting' => 1,
            'timegraded' => 0, 'graderid' => 0]);
        $DB->insert_record($p . 'fitem', ['pass' => 1, 'forumid' => $forum->id, 'cmid' => $forum->cmid, 'courseid' => $course->id,
            'name' => 'Questions', 'type' => 'general']);
        $DB->insert_records($p . 'fpost', [
            ['pass' => 1, 'forumid' => $forum->id, 'courseid' => $course->id, 'discussionid' => 7, 'userid' => $user->id,
                'isstart' => 1, 'created' => time() - 100, 'replytime' => 0],
            ['pass' => 1, 'forumid' => $forum->id, 'courseid' => $course->id, 'discussionid' => 7, 'userid' => $other->id,
                'isstart' => 0, 'created' => time() - 50, 'replytime' => 0],
        ]);
        $DB->insert_record($p . 'bitem', ['pass' => 1, 'badgeid' => 9, 'name' => 'Helpful reply', 'type' => 1, 'courseid' => 0,
            'active' => 1, 'criteria' => '', 'issued' => 1, 'lastissued' => time()]);
        $DB->insert_record($p . 'bissue', ['pass' => 1, 'badgeid' => 9, 'userid' => $user->id, 'courseid' => 0, 'type' => 1,
            'dateissued' => time()]);
        $DB->insert_record($p . 'citem', ['pass' => 1, 'competencyid' => 4, 'frameworkid' => 1, 'name' => 'Infection control',
            'framework' => 'Care']);
        $DB->insert_record($p . 'ucomp', ['pass' => 1, 'userid' => $user->id, 'competencyid' => 4, 'frameworkid' => 1,
            'templateid' => 0, 'state' => 2]);
        $DB->insert_record($p . 'msgfact', ['pass' => 1, 'day' => usergetmidnight(time()), 'courseid' => $course->id,
            'userid' => $user->id, 'kind' => 1, 'messages' => 12, 'older' => 0, 'unread' => 0]);

        $grades = activity_data::grades((int) $user->id, [(int) $course->id]);
        $this->assertEquals(61, $grades[0]->average);
        $quizzes = activity_data::quizzes((int) $user->id);
        $this->assertSame([2, 3], [$quizzes[0]->attempts, $quizzes[0]->allowed]);
        $this->assertEquals(60, $quizzes[0]->best);
        $assigns = activity_data::assignments((int) $user->id, [(int) $course->id]);
        $this->assertSame([activity_data::MISSING, activity_data::LATE], array_column($assigns, 'state'));
        $forums = activity_data::forums((int) $user->id, time() - DAYSECS);
        $this->assertSame([1, 1, 1], [$forums[0]->posts, $forums[0]->started, $forums[0]->replies]);
        $this->assertSame('Helpful reply', activity_data::badges((int) $user->id)[0]->name);
        $this->assertSame(2, activity_data::competencies((int) $user->id)[0]->state);
        $this->assertSame(12, activity_data::messages_sent((int) $user->id, time() - DAYSECS));

        $events = timeline_data::events(new person((int) $user->id), time() - 90 * DAYSECS);
        $kinds = array_column($events, 'kind');
        foreach (['quiz', 'submittedlate', 'badge'] as $kind) {
            $this->assertContains($kind, $kinds);
        }
        $this->assertSame([], timeline_data::events(
            new person((int) $user->id),
            time() - 90 * DAYSECS,
            [timeline_data::TEACHING]
        ));

        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/person.php');
        $PAGE->set_context(\context_system::instance());
        $renderer = $PAGE->get_renderer('local_chronifycompliance');
        $html = $renderer->render(new \local_chronifycompliance\output\learner_person((int) $user->id, 'assessment'));
        foreach (['Final check', '2 of 3', 'Risk upload', 'data-status="missing"', 'Course average 61%'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $html = $renderer->render(new \local_chronifycompliance\output\learner_person((int) $user->id, 'engagement'));
        foreach (['Questions', 'Helpful reply', 'Site badge', 'Infection control', 'Proficient', '1 of 1'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('[[', $html);
        // Exports: the PDF, its preview and the two CSV files.
        $export = new report_export(new person((int) $user->id), $renderer);
        $preview = $export->html(report_export::DEFAULT_TABS, true);
        foreach (['Safeguarding', 'Final check', 'Risk upload', 'Manager signature and date'] as $text) {
            $this->assertStringContainsString(\core_text::strtoupper($text), \core_text::strtoupper($preview));
        }
        $this->assertStringStartsWith('%PDF', $export->pdf(report_export::DEFAULT_TABS, true));
        [$columns, $rows] = $export->courses_rows();
        $this->assertSame('Safeguarding', $rows[0][0]);
        $this->assertCount(count($columns), $rows[0]);
        [, $rows] = $export->timeline_rows();
        $this->assertContains('Reflection log submitted late', array_column($rows, 2));
        $html = $renderer->render(new \local_chronifycompliance\output\learner_person((int) $user->id, 'summary', '', true));
        $this->assertStringContainsString('data-region="learner-export-form"', $html);

        $html = $renderer->render(new \local_chronifycompliance\output\learner_person((int) $user->id, 'timeline'));
        foreach (['Final check, attempt 2: 60%', 'Reflection log submitted late', 'Earned the badge Helpful reply'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('[[', $html);
    }
}
