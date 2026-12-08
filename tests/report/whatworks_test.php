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

namespace local_chronifycompliance\report;

use local_chronifycompliance\data\datasets\patterns;
use local_chronifycompliance\local\activehours;

#[\PHPUnit\Framework\Attributes\CoversClass(whatworks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(patterns::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(activehours::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\message::class)]
/**
 * Step V5: course patterns and What works, the hint on the course report, usual hours and sending at the usual time.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\whatworks
 * @covers \local_chronifycompliance\data\datasets\patterns
 * @covers \local_chronifycompliance\local\activehours
 * @covers \local_chronifycompliance\course\message
 */
final class whatworks_test extends \advanced_testcase {
    /** @var int Pass of the datasets. */
    private const PASS = 1700000000;

    public function test_dataset_finds_patterns(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $now = time();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'startdate' => $now - 60 * DAYSECS,
            'enddate' => $now - DAYSECS]);
        // Section 1 quiz with a close date, an assignment with a due date, every activity tracked: three activities in
        // nine weeks.
        $this->getDataGenerator()->create_module(
            'quiz',
            ['course' => $course->id, 'section' => 1, 'timeclose' => $now],
            ['completion' => COMPLETION_TRACKING_MANUAL]
        );
        $this->getDataGenerator()->create_module(
            'assign',
            ['course' => $course->id, 'section' => 2, 'duedate' => $now],
            ['completion' => COMPLETION_TRACKING_MANUAL]
        );
        $this->getDataGenerator()->create_module(
            'page',
            ['course' => $course->id, 'section' => 3],
            ['completion' => COMPLETION_TRACKING_MANUAL]
        );
        set_config('pass_progress', self::PASS, 'local_chronifycompliance');
        foreach (range(1, 12) as $u) {
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => self::PASS, 'courseid' => $course->id,
                'userid' => 100 + $u, 'timeenrolled' => $now - 50 * DAYSECS, 'timecompleted' => $u <= 9 ? $now : 0,
                'lastaccess' => $u === 12 ? $now - 48 * DAYSECS : $now]);
        }
        $outcome = \local_chronifycompliance\data\refresher::refresh(new patterns(), ['pace' => 0]);
        $this->assertSame(\local_chronifycompliance\data\refresher::RESULT_DONE, $outcome->result, $outcome->error ?? '');
        $row = $DB->get_record(patterns::TABLE, ['courseid' => $course->id], '*', MUST_EXIST);
        $this->assertSame('duedates,fewactivities,tracking,weekonequiz', $row->flags);
        $this->assertSame(12, (int) $row->learners);
        $this->assertEquals(75.0, (float) $row->completion);
        $this->assertEquals(8.3, (float) $row->dropoff, '1 of 12 stopped in their first week');
    }

    /**
     * Patterns rows: twelve courses with a week one quiz finishing at 80%, twelve without at 60%.
     *
     * @return int[] Course ids, those without the quiz first.
     */
    private function compared_courses(): array {
        global $DB;
        set_config('pass_patterns', self::PASS, 'local_chronifycompliance');
        $ids = [];
        foreach (range(1, 24) as $i) {
            $c = $this->getDataGenerator()->create_course(['fullname' => 'Course ' . $i]);
            $quiz = $i > 12;
            $DB->insert_record(patterns::TABLE, ['pass' => self::PASS, 'courseid' => $c->id, 'category' => $c->category,
                'format' => 'topics', 'startdate' => time() - 200 * DAYSECS, 'enddate' => time() - 10 * DAYSECS,
                'learners' => 20, 'completion' => $quiz ? 80 : 60 + ($i % 3), 'dropoff' => $quiz ? 9 : 21,
                'flags' => $quiz ? 'tracking,weekonequiz' : 'tracking']);
            $ids[] = (int) $c->id;
        }
        return $ids;
    }

    public function test_stats_and_hint(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $ids = $this->compared_courses();
        $stats = whatworks::stats(whatworks::courses());
        $this->assertCount(1, $stats['shown'], 'Only the week one quiz has 10 courses on each side');
        $this->assertSame(patterns::WEEKONEQUIZ, $stats['shown'][0]['pattern']);
        $this->assertSame(19, $stats['shown'][0]['diff']);
        $this->assertSame([12, 12], [$stats['shown'][0]['with'], $stats['shown'][0]['without']]);
        $this->assertContains(patterns::TRACKING, array_column($stats['hidden'], 'pattern'), 'Every course has it');

        $this->assertSame(['pattern' => patterns::WEEKONEQUIZ, 'diff' => 19, 'courses' => 24], whatworks::hint($ids[0]));
        $this->assertNull(whatworks::hint($ids[20]), 'It has the quiz already');

        $report = new reports\whatworks();
        $f = filters::from_array([]);
        $this->assertSame('Courses with a quiz in the first week finish 19 points higher', $report->get_headline($f));
        $this->assertSame('12', $report->get_numbers($f)[3]['value']);
        [$template, $context] = $report->get_lead_panel($f);
        $this->assertSame('local_chronifycompliance/whatworks_panel', $template);
        $this->assertSame('+19', $context['rows'][0]['diff']);
        $this->assertCount(3, $context['courses']);
        $this->assertSame('A quiz in the first week', $context['courses'][0]['missing']);
        $this->assertFalse($report->has_table());

        // Courses that ended over a year ago are left out unless every course is chosen.
        $this->assertCount(0, whatworks::courses(0, '', whatworks::ENDED, time() + 400 * DAYSECS));
        $this->assertCount(24, whatworks::courses(0, '', whatworks::ALL, time() + 400 * DAYSECS));
    }

    public function test_usual_hours(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Maria']);
        $tz = \core_date::get_server_timezone_object();
        // 30 events on Tuesday evenings at 7 PM, 3 on a Monday morning.
        $tuesday = (new \DateTime('last tuesday', $tz))->setTime(19, 10);
        $monday = (new \DateTime('last monday', $tz))->setTime(9, 0);
        foreach (range(1, 30) as $i) {
            $DB->insert_record('logstore_standard_log', ['eventname' => '\\core\\event\\course_viewed', 'component' => 'core',
                'action' => 'viewed', 'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => 1,
                'contextlevel' => CONTEXT_SYSTEM, 'contextinstanceid' => 0, 'userid' => $user->id, 'anonymous' => 0,
                'timecreated' => $tuesday->getTimestamp() + $i]);
        }
        foreach (range(1, 3) as $i) {
            $DB->insert_record('logstore_standard_log', ['eventname' => '\\core\\event\\course_viewed', 'component' => 'core',
                'action' => 'viewed', 'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => 1,
                'contextlevel' => CONTEXT_SYSTEM, 'contextinstanceid' => 0, 'userid' => $user->id, 'anonymous' => 0,
                'timecreated' => $monday->getTimestamp() + $i]);
        }
        $this->assertGreaterThanOrEqual(1, activehours::note());
        $h = activehours::get((int) $user->id);
        $this->assertSame(33, (int) $h->total);
        $this->assertSame(19, (int) $h->usualhour);
        $this->assertSame(30, $h->counts[24 + 19], 'Tuesday 7 PM');
        $this->assertSame([(int) $user->id => 19], activehours::usual_hours([(int) $user->id, 999]));

        $data = activehours::export((int) $user->id, 'Maria', time());
        $this->assertCount(7, $data['rows']);
        $this->assertSame(3, $data['rows'][1]['cells'][19]['level']);
        $this->assertStringStartsWith('Most active Tuesday, 7 PM to 9 PM.', $data['text']);

        $at = activehours::next_at(19, time());
        $this->assertGreaterThan(time(), $at);
        $this->assertLessThanOrEqual(time() + DAYSECS, $at);
        $this->assertSame('19', (new \DateTime('@' . $at))->setTimezone($tz)->format('G'));
    }

    public function test_send_at_usual_time_and_cancel(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $sender = get_admin();
        $now = time();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety']);
        set_config('pass_progress', self::PASS, 'local_chronifycompliance');
        set_config('pass_overdue', self::PASS, 'local_chronifycompliance');
        $users = [];
        foreach (range(1, 3) as $i) {
            $u = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $users[] = (int) $u->id;
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => self::PASS, 'courseid' => $course->id,
                'userid' => $u->id, 'timeenrolled' => $now - 40 * DAYSECS, 'timecompleted' => 0, 'progress' => 20]);
            $DB->insert_record('local_chronifycompliance_odue', ['pass' => self::PASS, 'courseid' => $course->id,
                'userid' => $u->id, 'kind' => 'required', 'name' => 'Fire safety', 'due' => $now - DAYSECS,
                'timecompleted' => 0, 'progress' => 20, 'lastaccess' => 0]);
        }
        // Two of the three have a usual hour.
        foreach (array_slice($users, 0, 2) as $i => $userid) {
            $DB->insert_record(activehours::TABLE, ['userid' => $userid, 'counts' => implode(',', array_fill(0, 168, 0)),
                'total' => 50, 'usualhour' => 7 + $i * 12, 'timemodified' => $now]);
        }
        $sink = $this->redirectMessages();
        $result = \local_chronifycompliance\course\message::send(
            $course,
            $sender,
            'overdue',
            'Hi {firstname}',
            false,
            0,
            true,
            $now
        );
        $this->assertSame(['queued' => false, 'count' => 3, 'now' => 1, 'later' => 2], array_slice($result, 0, 4));
        $this->assertSame(1, $sink->count(), 'The one without a usual hour gets it now');
        $log = $DB->get_record('local_chronifycompliance_msglog', ['courseid' => $course->id]);
        $this->assertSame([1, 2], [(int) $log->recipients, (int) $log->pending]);
        $tasks = \core\task\manager::get_adhoc_tasks(\local_chronifycompliance\task\send_course_message::class);
        $this->assertCount(2, $tasks);
        foreach ($tasks as $task) {
            $this->assertGreaterThan($now, $task->get_next_run_time());
        }

        // The timeline says how many are still to send, with Cancel the rest.
        $events = \local_chronifycompliance\course\timeline::events(
            $course,
            30,
            \local_chronifycompliance\course\timeline::KINDS
        );
        $message = array_values(array_filter($events, fn($e) => $e['type'] === 'message'))[0];
        $this->assertSame(2, $message['extra']['pending']);

        // One goes at its time; the other is cancelled.
        $first = reset($tasks);
        $this->expectOutputRegex('/sent to 1 people/');
        $first->execute();
        $this->assertSame(2, $sink->count());
        $log = $DB->get_record('local_chronifycompliance_msglog', ['id' => $log->id]);
        $this->assertSame([2, 1], [(int) $log->recipients, (int) $log->pending]);
        $DB->delete_records('task_adhoc', ['id' => $first->get_id()]);
        $this->assertSame(1, \local_chronifycompliance\course\message::cancel((int) $log->id, (int) $course->id));
        $log = $DB->get_record('local_chronifycompliance_msglog', ['id' => $log->id]);
        $this->assertSame([0, 1], [(int) $log->pending, (int) $log->cancelled]);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(\local_chronifycompliance\task\send_course_message::class));
        $sink->close();
    }
}
