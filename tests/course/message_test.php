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

namespace local_chronifycompliance\course;

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\required;
use local_chronifycompliance\output\course_view;

#[\PHPUnit\Framework\Attributes\CoversClass(message::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\task\send_course_message::class)]
/**
 * Tests for prepared messages from the course report.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\course\message
 * @covers     \local_chronifycompliance\task\send_course_message
 */
final class message_test extends \advanced_testcase {
    /**
     * A course with overdue learners, a manager profile field and the datasets read.
     *
     * @param int $learners
     * @return array course, learners, manager
     */
    private function setup_course(int $learners): array {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $gen->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'manager', 'name' => 'Manager']);
        set_config(message::MANAGER_SETTING, 'manager', 'local_chronifycompliance');
        $manager = $gen->create_user(['email' => 'boss@example.com', 'firstname' => 'Bo', 'lastname' => 'Boss']);
        $course = $gen->create_course(['fullname' => 'Fire safety', 'enablecompletion' => 1]);
        $users = [];
        for ($i = 0; $i < $learners; $i++) {
            $users[] = $user = $gen->create_user(['firstname' => 'Learner' . $i, 'profile_field_manager' => $i === 0
                ? 'BOSS@example.com' : '']);
            $gen->enrol_user($user->id, $course->id, 'student', 'manual', time() - 40 * DAYSECS);
        }
        required::set([$course->id => ['days' => 30]]);
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        foreach (['people', 'progress', 'grading', 'overdue'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            do {
                $outcome = refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === refresher::RESULT_MORE);
        }
        return [$course, $users, $manager];
    }

    /**
     * Recipients, placeholders, sending now with a copy to the manager, the log, the event and the timeline.
     */
    public function test_send_now(): void {
        global $DB;
        [$course, $users, $manager] = $this->setup_course(3);
        $this->setAdminUser();
        $sender = get_admin();
        $recipients = message::recipients($course, message::OVERDUE);
        $this->assertCount(3, $recipients);
        $text = message::default_text($course, message::OVERDUE, $sender);
        $this->assertStringContainsString('Fire safety', $text);
        $filled = message::fill($text, $course, $recipients[$users[0]->id]);
        $this->assertStringContainsString('Hi Learner0,', $filled);
        $this->assertStringNotContainsString('{courselink}', $filled);
        $this->assertSame([(int) $manager->id], array_keys(message::managers(array_keys($recipients))));

        $sink = $this->redirectMessages();
        $events = $this->redirectEvents();
        $result = message::send($course, $sender, message::OVERDUE, $text, true);
        $this->assertSame(['queued' => false, 'count' => 3, 'now' => 3, 'later' => 0, 'by' => 0], $result);
        $messages = $sink->get_messages();
        $this->assertCount(4, $messages);
        $tomanager = array_values(array_filter($messages, fn($m) => (int) $m->useridto === (int) $manager->id));
        $this->assertCount(1, $tomanager);
        $this->assertStringContainsString('Learner0', $tomanager[0]->fullmessage);
        $log = $DB->get_record(message::TABLE, ['courseid' => $course->id]);
        $this->assertSame([3, 1, 'overdue'], [(int) $log->recipients, (int) $log->managers, $log->kind]);
        $sent = array_filter($events->get_events(), fn($e) => $e instanceof \local_chronifycompliance\event\course_message_sent);
        $this->assertCount(1, $sent);
        $timeline = timeline::events($course, 7, [timeline::MESSAGES]);
        $this->assertSame('message', $timeline[0]['type']);
        $this->assertSame(3, $timeline[0]['extra']['count']);
    }

    /**
     * A message written in the editor goes out as HTML: its placeholders filled as words, links only to the course,
     * and nothing a person typed or a learner's name can carry runs or links elsewhere.
     */
    public function test_html_message_is_safe(): void {
        global $DB;
        [$course, $users] = $this->setup_course(1);
        $DB->set_field('user', 'firstname', '<img src=x onerror=alert(1)>Ann', ['id' => $users[0]->id]);
        $this->setAdminUser();
        $text = '<p onclick="x()">Hi <strong>{firstname}</strong></p><script>alert(1)</script>'
            . '<p><a href="{courselink}">Open the course</a> <a href="javascript:alert(1)">bad</a>'
            . ' <a href="{firstname}">name</a></p><iframe src="https://evil.example"></iframe>';
        $html = message::prepare($text);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('iframe', $html);
        $this->assertStringNotContainsString('javascript:', $html);

        $sink = $this->redirectMessages();
        message::send($course, get_admin(), message::OVERDUE, $text, false);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $body = $messages[0]->fullmessagehtml;
        $this->assertStringContainsString('<strong>&lt;img src=x onerror=alert(1)&gt;Ann</strong>', $body);
        $this->assertStringNotContainsString('<img', $body);
        $this->assertStringContainsString('href="' . (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(), $body);
        $this->assertStringNotContainsString('href="&lt;img', $body);
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringContainsString('Open the course', $messages[0]->fullmessage);
    }

    /**
     * Plain text from before the editor still reads the same, as paragraphs.
     */
    public function test_plain_text_becomes_paragraphs(): void {
        $html = message::prepare("Hi {firstname},\n\nPlease finish <soon> & go to {courselink}.");
        $this->assertStringStartsWith('<p>Hi {firstname},</p>', $html);
        $this->assertStringContainsString('<a href="{courselink}">{courselink}</a>', $html);
    }

    /**
     * More than 50 people go to a background task, which works out who gets it again.
     */
    public function test_queued(): void {
        global $DB;
        [$course] = $this->setup_course(message::SEND_NOW + 1);
        $this->setAdminUser();
        $sink = $this->redirectMessages();
        $result = message::send($course, get_admin(), message::OVERDUE, 'Hi {firstname}', false);
        $this->assertSame(['queued' => true, 'count' => message::SEND_NOW + 1, 'now' => message::SEND_NOW + 1, 'later' => 0,
            'by' => 0], $result);
        $this->assertCount(0, $sink->get_messages());
        $this->expectOutputRegex("/prepared message sent to 51 people/");
        $this->runAdhocTasks(\local_chronifycompliance\task\send_course_message::class);
        $this->assertCount(message::SEND_NOW + 1, $sink->get_messages());
        $this->assertSame(message::SEND_NOW + 1, (int) $DB->get_field(message::TABLE, 'recipients', ['courseid' => $course->id]));
    }

    /**
     * Change who gets it: people left out get nothing, also when the rest go to a background task.
     */
    public function test_left_out(): void {
        [$course] = $this->setup_course(message::SEND_NOW + 3);
        $this->setAdminUser();
        $sink = $this->redirectMessages();
        $all = array_keys(message::recipients($course, message::OVERDUE));
        $skip = array_slice($all, 0, 2);
        $result = message::send($course, get_admin(), message::OVERDUE, 'Hi {firstname}', false, 0, false, null, $skip);
        $this->assertSame(message::SEND_NOW + 1, $result['count']);
        $this->assertTrue($result['queued']);
        $this->expectOutputRegex("/prepared message sent to 51 people/");
        $this->runAdhocTasks(\local_chronifycompliance\task\send_course_message::class);
        $to = array_map(fn($m) => (int) $m->useridto, $sink->get_messages());
        $this->assertCount(message::SEND_NOW + 1, $to);
        $this->assertSame([], array_intersect($skip, $to));
        // Everyone left out: nothing is sent.
        $this->assertSame(0, message::send($course, get_admin(), message::OVERDUE, 'Hi', false, 0, false, null, $all)['count']);
    }

    /**
     * The panel's Change who gets it step lists the group, ticked unless left out, and the message keeps its text.
     */
    public function test_choose_who(): void {
        global $PAGE;
        [$course] = $this->setup_course(3);
        $this->setAdminUser();
        $all = array_keys(message::recipients($course, message::OVERDUE));
        $view = (new \local_chronifycompliance\output\course_view($course, 'learners', 'overdue', 0, 7, null, message::OVERDUE))
            ->with_draft(['text' => 'Edited', 'skip' => [$all[0]], 'choose' => true]);
        $data = $view->export_message();
        $this->assertSame('Edited', $data['text']);
        $this->assertSame((string) $all[0], $data['skip']);
        $this->assertSame(3, $data['choose']['total']);
        $this->assertSame('2 of 3 chosen', $data['choose']['chosen']);
        $checked = array_column($data['choose']['people'], 'checked', 'id');
        $this->assertFalse($checked[$all[0]]);
        $this->assertSame(['overdue', 'stuck', 'atrisk'], array_column($data['choose']['groups'], 'kind'));
        $this->assertStringContainsString('Send to 2', $data['send']);
        $html = $PAGE->get_renderer('core')->render_from_template('local_chronifycompliance/course_message', $data);
        $this->assertStringContainsString('name="keep[]"', $html);
    }

    /**
     * The panel shows only with the capability, and the Learners tab offers the reminder.
     */
    public function test_panel(): void {
        global $PAGE;
        [$course, $users] = $this->setup_course(2);
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $this->setAdminUser();
        $renderer = $PAGE->get_renderer('local_chronifycompliance');
        $html = $renderer->render(new course_view($course, 'learners'));
        $this->assertStringContainsString('Prepare a reminder to 2 overdue', $html);
        $html = $renderer->render(new course_view($course, 'learners', 'overdue', 0, 90, null, 'overdue'));
        $this->assertStringContainsString('data-region="course-message"', $html);
        $this->assertStringContainsString('Send to 2 people', $html);
        $this->assertStringContainsString('profile field Manager', $html);

        $viewer = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance());
        $this->getDataGenerator()->role_assign($role, $viewer->id);
        $this->setUser($viewer);
        $html = $renderer->render(new course_view($course, 'learners', 'overdue', 0, 90, null, 'overdue'));
        $this->assertStringNotContainsString('data-region="course-message"', $html);
        $this->assertStringNotContainsString('Prepare a reminder', $html);
    }
}
