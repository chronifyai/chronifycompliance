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

namespace local_chronifycompliance\recert;

use local_chronifycompliance\fix\completion_reset;
use local_chronifycompliance\fix\fix_log;
use local_chronifycompliance\fix\fixer;
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\task\recertify;

#[\PHPUnit\Framework\Attributes\CoversClass(due::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(history::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(completion_reset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(recertify::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(ready::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\output\renewals_view::class)]
/**
 * Tests of opening courses again for renewal.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\recert\due
 * @covers \local_chronifycompliance\recert\history
 * @covers \local_chronifycompliance\fix\completion_reset
 * @covers \local_chronifycompliance\task\recertify
 * @covers \local_chronifycompliance\recert\ready
 * @covers \local_chronifycompliance\output\renewals_view
 */
final class recert_test extends \advanced_testcase {
    /**
     * A course with one activity the course needs, and a learner who completed it at a time.
     *
     * @param int $completed
     * @return array course, cm, user
     */
    private function course_with_completion(int $completed): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $page = $gen->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $user = $gen->create_and_enrol($course, 'student');
        $DB->insert_record('course_completion_criteria', ['course' => $course->id,
            'criteriatype' => COMPLETION_CRITERIA_TYPE_ACTIVITY, 'module' => 'page', 'moduleinstance' => $page->cmid]);
        $DB->delete_records('course_completions', ['course' => $course->id, 'userid' => $user->id]);
        $DB->insert_record('course_completions', ['course' => $course->id, 'userid' => $user->id,
            'timeenrolled' => $completed - 100, 'timestarted' => $completed - 50, 'timecompleted' => $completed,
            'reaggregate' => 0]);
        $DB->insert_record('course_modules_completion', ['coursemoduleid' => $page->cmid, 'userid' => $user->id,
            'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $completed]);
        return [$course, $page, $user];
    }

    /**
     * Reset when due resets people whose renewal lapses within 30 days, keeps the past completion, and undo puts it back.
     */
    public function test_reset_when_due_and_undo(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        // Completed 11 months and 10 days ago: a 12 month renewal lapses in about 20 days.
        [$course, $page, $user] = $this->course_with_completion(strtotime('-11 months -10 days', $now));
        [$course2, , $user2] = $this->course_with_completion(strtotime('-2 months', $now));
        renewals::set([$course->id => 12, $course2->id => 12]);

        // Nothing happens while Reset when due is off.
        $this->assertSame([], recertify::run($now));

        renewals::set_resets([$course->id => renewals::ONDAY, $course2->id => renewals::BEFORE]);
        $this->assertSame([$course->id => 0, $course2->id => 0], recertify::run($now), 'On the day: not due yet');

        renewals::set_resets([$course->id => renewals::BEFORE]);
        $this->assertSame([], due::now($course2->id, 12, renewals::BEFORE, $now));
        $this->assertSame([$course->id => 1, $course2->id => 0], recertify::run($now));
        $this->assertFalse($DB->record_exists('course_completions', ['course' => $course->id, 'userid' => $user->id]));
        $this->assertFalse($DB->record_exists('course_modules_completion', ['coursemoduleid' => $page->cmid]));
        $this->assertTrue($DB->record_exists('course_completions', ['course' => $course2->id, 'userid' => $user2->id]));

        $past = history::for_course($course->id);
        $this->assertCount(1, $past);
        $this->assertSame(history::DUE, $past[0]->how);
        $this->assertSame(0, (int) $past[0]->resetby);
        $this->assertSame(1, history::count_course($course->id));
        $this->assertCount(1, history::for_user($user->id));
        $this->assertSame(1, history::last_resets()[$course->id]['people']);

        // Run again: nothing more to reset.
        $this->assertSame([$course->id => 0, $course2->id => 0], recertify::run($now));

        // Undo puts the completion back.
        $result = fixer::undo((int) $past[0]->fixlogid, 2);
        $this->assertTrue($result->success);
        $this->assertTrue($DB->record_exists('course_completions', ['course' => $course->id, 'userid' => $user->id]));
        $this->assertTrue($DB->record_exists('course_modules_completion', ['coursemoduleid' => $page->cmid]));
        $this->assertSame([], history::for_course($course->id));
        $this->assertSame(1, (int) fix_log::get((int) $past[0]->fixlogid)->undone);
    }

    /**
     * Reset now by an administrator, and undo refused once the person started again.
     */
    public function test_reset_now_and_started_again(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        [$course, $page, $user] = $this->course_with_completion($now - 30 * DAYSECS);
        $this->assertNull(fixer::reset_completion($course->id, 999999, history::NOW, 2, $now));

        $fixlogid = fixer::reset_completion($course->id, $user->id, history::NOW, 2, $now);
        $this->assertNotNull($fixlogid);
        $row = history::for_course($course->id)[0];
        $this->assertSame(history::NOW, $row->how);
        $this->assertSame(2, (int) $row->resetby);
        $this->assertSame((int) $fixlogid, (int) $row->fixlogid);

        // The person completes the activity again.
        $DB->insert_record('course_modules_completion', ['coursemoduleid' => $page->cmid, 'userid' => $user->id,
            'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $now + 10]);
        $result = fixer::undo($fixlogid, 2);
        $this->assertFalse($result->success);
        $this->assertSame(get_string('recert:undo:started', 'local_chronifycompliance'), $result->message);
        $this->assertCount(1, history::for_course($course->id));
    }

    /**
     * The preview and the counts read the Certifications data.
     */
    public function test_preview_and_counts(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        $pass = 1000;
        set_config('pass_certifications', $pass, 'local_chronifycompliance');
        $this->assertSame($pass, \local_chronifycompliance\data\dataset::get_complete_pass('certifications'));
        foreach ([[1, $now - DAYSECS], [2, $now + 20 * DAYSECS], [3, $now + 45 * DAYSECS], [4, $now + 90 * DAYSECS]] as [$u, $e]) {
            $DB->insert_record('local_chronifycompliance_cert', ['pass' => $pass, 'certkey' => 'c7', 'name' => 'Fire',
                'courseid' => 7, 'userid' => $u, 'timecompleted' => $e - YEARSECS, 'expires' => $e]);
        }
        $before = due::preview(7, renewals::BEFORE, $now);
        $this->assertSame([1, 2, 3], array_map(fn($r) => (int) $r->userid, $before));
        $this->assertSame([true, true, false], array_map(fn($r) => $r->tonight, $before));
        $this->assertCount(2, due::preview(7, renewals::ONDAY, $now));
        $this->assertSame([7 => 3], due::counts([7], [7 => renewals::BEFORE], $now));
        $this->assertSame([7 => 2], due::counts([7], [7 => renewals::ONDAY], $now));
    }

    /**
     * Learners hear that their training is open again.
     */
    public function test_open_again_notification(): void {
        $this->resetAfterTest();
        $now = time();
        [$course, , $user] = $this->course_with_completion($now - 30 * DAYSECS);
        fixer::reset_completion($course->id, $user->id, history::NOW, 2, $now);
        $notification = new \local_chronifycompliance\notify\notifications\certlapse();
        $items = array_values(array_filter($notification->find([], $now), fn($i) => ($i->a['variant'] ?? '') === 'open'));
        $this->assertCount(1, $items);
        $this->assertSame([(int) $user->id], $items[0]->userids);
        $message = $notification->compose($items[0], $user, ['text' => 'Edited {course}']);
        $this->assertStringContainsString('is open again for you', $message['subject']);
        $this->assertStringContainsString('Your training is open again', $message['text']);
        $this->assertSame(['value' => 0, 'display' => '0'], $notification->measure($now));
    }

    /**
     * The Renewal periods page, its confirm dialog, and the course report's Training tab.
     */
    public function test_screens(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $now = time();
        [$course, , $user] = $this->course_with_completion(strtotime('-11 months -20 days', $now));
        renewals::set([$course->id => 12]);
        set_config('pass_certifications', 1000, 'local_chronifycompliance');
        $DB->insert_record('local_chronifycompliance_cert', ['pass' => 1000, 'certkey' => 'c' . $course->id, 'name' => 'Fire',
            'courseid' => $course->id, 'userid' => $user->id, 'timecompleted' => strtotime('-11 months -20 days', $now),
            'expires' => renewals::expiry(strtotime('-11 months -20 days', $now), 12)]);
        $output = $PAGE->get_renderer('core');

        $view = new \local_chronifycompliance\output\renewals_view('', [], $now);
        $data = $view->export_for_template($output);
        $this->assertSame('1 courses renew. Reset when due is on for 0.', $data['heading']);
        $this->assertSame((int) $course->id, $data['rows'][0]['id']);
        $this->assertFalse($data['rows'][0]['on']);
        $this->assertSame('1 due', $data['rows'][0]['due']);
        $this->assertNull($data['confirm']);

        $confirm = [$course->id => renewals::BEFORE];
        $this->assertSame($confirm, \local_chronifycompliance\output\renewals_view::parse_confirm(
            \local_chronifycompliance\output\renewals_view::confirm_param($confirm)
        ));
        $data = (new \local_chronifycompliance\output\renewals_view('', $confirm, $now))->export_for_template($output);
        $this->assertSame('1 person will have the course opened again in the next 30 days', $data['confirm']['heading']);
        $this->assertTrue($data['confirm']['rows'][0]['tonight']);
        $this->assertSame('', $data['confirm']['rest']);
        [, $header, $rows] = (new \local_chronifycompliance\output\renewals_view('', $confirm, $now))->confirm_csv();
        $this->assertCount(4, $header);
        $this->assertCount(1, $rows);

        // Course report, Training tab: ready to take it again, then past completions after Reset now.
        $this->assertSame(1, ready::count($course->id, $now));
        $tab = (new \local_chronifycompliance\output\course_view($course, 'training'))->export_training();
        $this->assertSame(1, $tab['ready']['total']);
        $this->assertTrue((bool) $tab['ready']['canreset']);
        $this->assertFalse($tab['past']['hasrows']);
        fixer::reset_completion($course->id, $user->id, history::NOW, 2, $now);
        $this->assertSame(0, ready::count($course->id, $now));
        $tab = (new \local_chronifycompliance\output\course_view($course, 'training'))->export_training();
        $this->assertSame(0, $tab['ready']['total']);
        $this->assertSame('Reset now, by Admin User', $tab['past']['rows'][0]['how']);
    }
}
