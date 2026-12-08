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

namespace local_chronifycompliance\data;

use local_chronifycompliance\course\risk_explain;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\fix\fixer;
use local_chronifycompliance\fix\label_dismiss;

#[\PHPUnit\Framework\Attributes\CoversClass(progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(label_dismiss::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(risk_explain::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\learners::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\teacher\block::class)]
/**
 * Step V1: the risk score's reasons, finish by and next step in the progress data, dismissed labels and the panel
 * that explains a label.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\data\datasets\progress
 * @covers \local_chronifycompliance\fix\label_dismiss
 * @covers \local_chronifycompliance\course\risk_explain
 * @covers \local_chronifycompliance\course\learners
 * @covers \local_chronifycompliance\teacher\block
 */
final class risk_data_test extends \advanced_testcase {
    /** @var int Pass of the other datasets' facts. */
    private const PASS = 1700000000;

    /** @var \stdClass Course of the test. */
    private \stdClass $course;
    /** @var array Course modules with completion, in course order. */
    private array $cms = [];

    /**
     * A course of four tracked pages, its start 40 days ago and end in 20 days, and the facts other datasets keep.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $now = time();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1,
            'startdate' => $now - 40 * DAYSECS, 'enddate' => $now + 20 * DAYSECS, 'fullname' => 'Fire safety refresher']);
        foreach ([1, 2, 3, 4] as $i) {
            $this->cms[] = (int) $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
                'name' => 'Module ' . $i], ['completion' => COMPLETION_TRACKING_MANUAL])->cmid;
        }
        foreach (['overdue', 'assignments', 'quizzes', 'dropoff', 'cmtime', 'completiontime'] as $id) {
            set_config('pass_' . $id, self::PASS, 'local_chronifycompliance');
        }
    }

    /**
     * A learner enrolled days ago, with completions, a last access and facts in the other datasets.
     *
     * @param array $o enrolled, access (days ago), done (activities), missed, late, quiz (scores in order), furthest,
     *                 firstseen (days ago).
     * @return \stdClass The user.
     */
    private function learner(array $o): \stdClass {
        global $DB;
        $now = time();
        $user = $this->getDataGenerator()->create_user(['firstname' => $o['firstname'] ?? 'James', 'lastname' => 'Okafor']);
        $courseid = (int) $this->course->id;
        $this->getDataGenerator()->enrol_user($user->id, $courseid, 'student', 'manual', $now - $o['enrolled'] * DAYSECS);
        foreach (array_slice($this->cms, 0, $o['done'] ?? 0) as $cmid) {
            $DB->insert_record('course_modules_completion', ['coursemoduleid' => $cmid, 'userid' => $user->id,
                'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $now - ($o['access'] ?? 0) * DAYSECS]);
        }
        if (isset($o['access'])) {
            $DB->insert_record('user_lastaccess', ['userid' => $user->id, 'courseid' => $courseid,
                'timeaccess' => $now - $o['access'] * DAYSECS]);
        }
        for ($i = 0; $i < ($o['missed'] ?? 0); $i++) {
            $DB->insert_record('local_chronifycompliance_odue', ['pass' => self::PASS, 'courseid' => $courseid,
                'userid' => $user->id, 'kind' => 'required', 'name' => 'Required ' . $i, 'due' => $now - DAYSECS,
                'timecompleted' => 0, 'progress' => 0, 'lastaccess' => 0]);
        }
        for ($i = 0; $i < ($o['late'] ?? 0); $i++) {
            $DB->insert_record('local_chronifycompliance_asub', ['pass' => self::PASS, 'assignid' => $i + 1, 'cmid' => 0,
                'courseid' => $courseid, 'userid' => $user->id, 'timesubmitted' => $now - DAYSECS,
                'duedate' => $now - 2 * DAYSECS, 'late' => 1, 'waiting' => 0, 'timegraded' => 0, 'graderid' => 0]);
        }
        foreach ($o['quiz'] ?? [] as $i => $score) {
            $DB->insert_record('local_chronifycompliance_qatt', ['pass' => self::PASS, 'quizid' => 1, 'cmid' => 0,
                'courseid' => $courseid, 'userid' => $user->id, 'attempt' => $i + 1, 'score' => $score, 'passed' => 0,
                'timefinish' => $now - (10 - $i) * DAYSECS, 'duration' => 600]);
        }
        if (isset($o['furthest'])) {
            $DB->insert_record('local_chronifycompliance_dropuser', ['pass' => self::PASS, 'courseid' => $courseid,
                'userid' => $user->id, 'furthest' => $o['furthest'], 'steps' => 4, 'lastseen' => $now]);
        }
        if (isset($o['firstseen'])) {
            $DB->insert_record('local_chronifycompliance_modview', ['courseid' => $courseid, 'userid' => $user->id,
                'cmid' => $this->cms[0], 'timefirst' => $now - $o['firstseen'] * DAYSECS, 'timelast' => $now]);
        }
        return $user;
    }

    /**
     * Steps in course order with their usual minutes, and one completion that took 20 days.
     */
    private function course_facts(): void {
        global $DB;
        $now = time();
        foreach ($this->cms as $i => $cmid) {
            $DB->insert_record('local_chronifycompliance_dropstep', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'position' => $i + 1, 'cmid' => $cmid, 'name' => 'Module ' . ($i + 1), 'reached' => 1]);
            $DB->insert_record('local_chronifycompliance_timecm', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'cmid' => $cmid, 'modname' => 'page', 'instance' => $i + 1, 'people' => 5, 'median' => 25 * MINSECS]);
        }
        $DB->insert_record('local_chronifycompliance_ctime', ['pass' => self::PASS, 'courseid' => $this->course->id,
            'userid' => 1, 'timeenrolled' => $now - 60 * DAYSECS, 'timecompleted' => $now - 40 * DAYSECS, 'expected' => 0]);
    }

    /**
     * Load the progress data and return the learner's row.
     *
     * @param int $userid
     * @return \stdClass
     */
    private function load(int $userid): \stdClass {
        global $DB;
        $outcome = refresher::refresh(new progress(), ['pace' => 0]);
        $this->assertSame(refresher::RESULT_DONE, $outcome->result, $outcome->error ?? '');
        return $DB->get_record(progress::TABLE, ['pass' => dataset::get_complete_pass('progress'),
            'courseid' => $this->course->id, 'userid' => $userid], '*', MUST_EXIST);
    }

    /**
     * The facts from the other datasets reach the score and its reasons; finish by and the next step are kept.
     */
    public function test_reasons_finish_and_next(): void {
        $this->preventResetByRollback();
        $this->course_facts();
        $james = $this->learner(['enrolled' => 32, 'access' => 22, 'done' => 1, 'missed' => 1, 'late' => 1,
            'quiz' => [80.0, 76.0, 40.0, 40.0], 'furthest' => 1, 'firstseen' => 31]);
        $row = $this->load((int) $james->id);
        $parts = \local_chronifycompliance\report\risk_score::decode($row->parts);
        $this->assertSame(['count' => 2], $parts['missed']['facts'], 'One overdue and one late assignment');
        $this->assertSame(['last' => 40, 'earlier' => 78], $parts['quiztrend']['facts']);
        // Pace: a quarter done where 62% is expected, 14.8 points, just under the 15 for two missed deadlines.
        $this->assertSame('access,missed,pace', $row->reasons);
        $this->assertSame(0, (int) $row->dismissed);
        $this->assertSame($this->cms[1], (int) $row->nextcmid, 'The activity after the furthest reached');
        $this->assertSame(25, (int) $row->nextmins);
        // One of four in 32 days at his own pace: three more take 96 days.
        $this->assertEquals(usergetmidnight(time() + 96 * DAYSECS), (int) $row->finishby, '', DAYSECS);

        // A learner who has not started yet finishes at the usual 20 days.
        $new = $this->learner(['enrolled' => 3, 'firstname' => 'Ava']);
        $row = $this->load((int) $new->id);
        $this->assertEquals(usergetmidnight(time() + 20 * DAYSECS), (int) $row->finishby, '', DAYSECS);
        $this->assertSame($this->cms[0], (int) $row->nextcmid, 'Nothing reached: the first activity');
    }

    /**
     * A dismissed label holds while the reasons stay, ends when a new one appears, and can be undone.
     */
    public function test_dismiss(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->setAdminUser();
        $leo = $this->learner(['enrolled' => 32, 'access' => 22, 'done' => 1, 'firstname' => 'Leo']);
        $row = $this->load((int) $leo->id);
        $reasons = explode(',', $row->reasons);
        $this->assertNotContains('missed', $reasons);

        $fixlogid = fixer::dismiss_label(
            label_dismiss::KIND_RISK,
            (int) $this->course->id,
            (int) $leo->id,
            0,
            $reasons,
            'On leave until 15 Dec',
            2
        );
        $this->assertSame(1, (int) $DB->get_field(progress::TABLE, 'dismissed', ['id' => $row->id]), 'Marked at once');
        $current = label_dismiss::current(label_dismiss::KIND_RISK, (int) $this->course->id, (int) $leo->id);
        $this->assertSame('On leave until 15 Dec', $current->note);
        $this->assertSame((int) $fixlogid, (int) $current->fixlogid);
        $this->waitForSecond();
        $this->assertSame(1, (int) $this->load((int) $leo->id)->dismissed, 'Same reasons: still dismissed');

        // A new reason: the label comes back and the dismissal ends.
        $DB->insert_record('local_chronifycompliance_odue', ['pass' => self::PASS, 'courseid' => $this->course->id,
            'userid' => $leo->id, 'kind' => 'required', 'name' => 'Due', 'due' => time() - DAYSECS, 'timecompleted' => 0,
            'progress' => 0, 'lastaccess' => 0]);
        set_config('risk_missed_count', 1, 'local_chronifycompliance');
        $this->waitForSecond();
        $row = $this->load((int) $leo->id);
        $this->assertContains('missed', explode(',', $row->reasons));
        $this->assertSame(0, (int) $row->dismissed);
        $this->assertNull(label_dismiss::current(label_dismiss::KIND_RISK, (int) $this->course->id, (int) $leo->id));

        // Undo from the fix history shows the label again.
        $fixlogid = fixer::dismiss_label(
            label_dismiss::KIND_RISK,
            (int) $this->course->id,
            (int) $leo->id,
            0,
            explode(',', $row->reasons),
            '',
            2
        );
        $this->assertSame(1, (int) $DB->get_field(progress::TABLE, 'dismissed', ['id' => $row->id]));
        $this->assertTrue(fixer::undo($fixlogid, 2)->success);
        $this->assertSame(0, (int) $DB->get_field(progress::TABLE, 'dismissed', ['id' => $row->id]));
        $this->assertNull(label_dismiss::current(label_dismiss::KIND_RISK, (int) $this->course->id, (int) $leo->id));
        $this->assertCount(2, label_dismiss::history(label_dismiss::KIND_RISK, (int) $this->course->id, (int) $leo->id));

        // Cleanup forgets dismissals that ended over a year ago.
        $DB->set_field_select(label_dismiss::TABLE, 'timeended', time() - 400 * DAYSECS, 'timeended > 0');
        $this->assertSame(2, label_dismiss::cleanup(time()));
    }

    /**
     * The panel says why, part by part, and changes once dismissed.
     */
    public function test_panel(): void {
        global $PAGE;
        $this->preventResetByRollback();
        $this->setAdminUser();
        $james = $this->learner(['enrolled' => 32, 'access' => 22, 'missed' => 2, 'quiz' => [80.0, 76.0, 40.0, 40.0]]);
        $row = $this->load((int) $james->id);
        $data = risk_explain::explain($this->course, $james);
        $this->assertSame('Why James Okafor is At risk', $data['title']);
        $this->assertSame('high', $data['band']);
        $this->assertCount(7, $data['parts']);
        $this->assertSame('Not back for 22 days', $data['parts'][1]['seen']);
        $this->assertTrue($data['candismiss']);
        $this->assertSame('Not back for 22 days', $data['reasons'][0]['text']);

        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $this->course->id]);
        $PAGE->set_context(\context_course::instance($this->course->id));
        $view = (new \local_chronifycompliance\output\course_view($this->course, 'learners'))->with_why((int) $james->id);
        $html = $PAGE->get_renderer('local_chronifycompliance')->render($view);
        $this->assertStringContainsString('Why James Okafor is At risk', $html);
        $this->assertStringContainsString('name="action" value="dismissrisk"', $html);

        fixer::dismiss_label(
            label_dismiss::KIND_RISK,
            (int) $this->course->id,
            (int) $james->id,
            0,
            explode(',', $row->reasons),
            'Off sick',
            2
        );
        $data = risk_explain::explain($this->course, $james);
        $this->assertSame('Why James Okafor is On track', $data['title']);
        $this->assertFalse($data['candismiss']);
        $this->assertStringContainsString('Off sick', $data['dismissed']['text']);
        $this->assertNull(risk_explain::explain($this->course, $this->getDataGenerator()->create_user()), 'No data, no panel');
    }

    /**
     * Step V2: risk, reasons, Finish by and Next step in the Learners tab, the learner report, the two reports and the
     * teacher block; a dismissed label leaves At risk.
     */
    public function test_screens(): void {
        global $PAGE;
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->course_facts();
        set_config('risk_band_high', 60, 'local_chronifycompliance');
        $james = $this->learner(['enrolled' => 32, 'access' => 22, 'done' => 1, 'missed' => 1, 'late' => 1, 'furthest' => 1,
            'quiz' => [80.0, 76.0, 40.0, 40.0]]);
        $ava = $this->learner(['enrolled' => 3, 'firstname' => 'Ava']);
        $row = $this->load((int) $james->id);
        $this->assertGreaterThanOrEqual(60, (int) $row->risk);

        // Learners tab: the risk tag with reasons, Finish by, and the next step for the open learner.
        $learners = new \local_chronifycompliance\course\learners($this->course);
        $rows = array_column($learners->all(), null, 'userid');
        $this->assertSame('high', $rows[$james->id]->band);
        $this->assertSame(explode(',', $row->reasons), $rows[$james->id]->reasons);
        $this->assertSame('overdue', $rows[$james->id]->status, 'Missed deadlines: Overdue comes before At risk');
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $this->course->id]);
        $PAGE->set_context(\context_course::instance($this->course->id));
        $view = (new \local_chronifycompliance\output\course_view($this->course, 'learners'))->with_open((int) $james->id);
        $html = $PAGE->get_renderer('local_chronifycompliance')->render($view);
        $this->assertStringContainsString('Not back for 22 days', $html);
        $this->assertStringContainsString('Finish by', $html);
        $this->assertStringContainsString('Module 2', $html, 'The next step names the activity');

        // Course progress and User access say why and when.
        $parts = (object) ['riskparts' => $row->parts, 'riskdismissed' => 0, 'riskvalue' => $row->risk];
        $text = \local_chronifycompliance\report\reports\courseprogress::reasons_text($row->reasons, $parts);
        $this->assertStringContainsString('Not back for 22 days', $text);
        $this->assertSame('', \local_chronifycompliance\report\reports\courseprogress::finish_text(time(), time()));
        $this->assertSame('Not at this pace', \local_chronifycompliance\report\reports\courseprogress::finish_text(-1, 0));
        $top = \local_chronifycompliance\report\reports\useraccess::top_risk((int) $james->id);
        $this->assertSame($text, $top->reasons);
        $this->assertSame(userdate((int) $row->finishby, get_string('strftimedate', 'langconfig')), $top->finishby);

        // Teacher block: the At risk box with the most common first reason.
        $f = \local_chronifycompliance\teacher\block::figures((int) $this->course->id);
        $this->assertSame(1, $f['atrisk']['count']);
        $block = \local_chronifycompliance\teacher\block::for_course($this->course);
        $this->assertSame('1', $block['atrisk']['count']);
        $this->assertStringStartsWith('Most ', $block['atrisk']['why']);

        // Learner report: the tag in the learning table, and a next step.
        $person = new \local_chronifycompliance\learner\person((int) $james->id);
        $summary = (new \local_chronifycompliance\output\learner_tabs($person, $PAGE->get_renderer('core')))->export('summary');
        $this->assertSame('high', $summary['learning'][0]['risk']['band']);
        $this->assertNotEmpty($summary['learning'][0]['finish']);

        // Dismissed: no longer At risk anywhere, Ava untouched.
        fixer::dismiss_label(
            label_dismiss::KIND_RISK,
            (int) $this->course->id,
            (int) $james->id,
            0,
            explode(',', $row->reasons),
            '',
            2
        );
        $rows = array_column((new \local_chronifycompliance\course\learners($this->course))->all(), null, 'userid');
        $this->assertSame('low', $rows[$james->id]->band);
        $this->assertSame(0, \local_chronifycompliance\teacher\block::figures((int) $this->course->id)['atrisk']['count']);
        $this->assertNull(\local_chronifycompliance\teacher\block::for_course($this->course)['atrisk']);
        $this->assertSame('', \local_chronifycompliance\report\reports\useraccess::top_risk((int) $ava->id)->reasons);
    }
}
