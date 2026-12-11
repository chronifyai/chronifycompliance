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

use local_chronifycompliance\tests\fake_connection;

#[\PHPUnit\Framework\Attributes\CoversClass(chat::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(answer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(prompt::class)]
/**
 * Tests of chats with Chronify: the tool loop, the number check, report snapshots from the tools' rows, limits and
 * keeping chats. Replies are recorded; nothing is sent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\chat
 * @covers \local_chronifycompliance\ai\answer
 * @covers \local_chronifycompliance\ai\prompt
 */
final class chat_test extends \advanced_testcase {
    /**
     * A site with AI on, two courses with learners and the progress data read.
     *
     * @return array course, other (course objects), names (learner names in course)
     */
    private function site(): array {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_connection::reset();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Fire safety']);
        $other = $gen->create_course(['fullname' => 'First aid']);
        foreach (['Maria Lopez', 'Daniel Kim', 'Ana Ruiz'] as $name) {
            [$first, $last] = explode(' ', $name);
            $gen->create_and_enrol($course, 'student', ['firstname' => $first, 'lastname' => $last]);
        }
        $gen->create_and_enrol($other, 'student');
        \local_chronifycompliance\data\refresher::refresh(
            \local_chronifycompliance\data\dataset_registry::get_dataset('progress'),
            ['pace' => 0]
        );
        return ['course' => $course, 'other' => $other];
    }

    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    public function test_answer_from_tools_with_number_check_and_snapshot(): void {
        global $DB;
        $s = $this->site();
        $final = json_encode([
            'text' => 'Fire safety has 3 learners. Completion went up 40% this term. None have completed yet.',
            'report' => ['title' => 'Learners in Fire safety', 'call' => 'c2', 'figures' => ['learners', 'completed'],
                'columns' => ['person', 'status', 'progress_percent'], 'chart' => 'progress_percent'],
            'next' => ['text' => 'Open the course to see who is stuck.', 'actions' => [
                ['label' => 'Open Fire safety', 'url' => context::url('course.php', ['id' => $s['course']->id])],
                ['label' => 'Somewhere else', 'url' => 'https://example.org/steal'],
            ]],
            'followups' => ['Who is overdue?', 'Show 99 more courses'],
        ]);
        $fake = new fake_connection([
            fake_connection::calls(['find_course' => ['words' => 'Fire']]),
            fake_connection::calls(['course_learners' => ['course' => $s['course']->id]]),
            fake_connection::text($final),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'How many learners are in Fire safety?', context::current());
        $this->assertSame(chat::OK, $out['status']);

        // The tools ran here and their results went back to the model.
        $this->assertCount(3, $fake->sent);
        $this->assertSame('tool', end($fake->sent[2]['messages'])['role']);
        $this->assertStringContainsString('Maria Lopez', end($fake->sent[2]['messages'])['results'][0]['content']);
        $this->assertStringContainsString('Answer only from the results of your tools', $fake->sent[0]['system']);

        $messages = chat::messages($out['conv']);
        $this->assertCount(2, $messages);
        $answer = $messages[1]->blocks;
        // The invented 40% is left out; the backed sentences stay.
        $this->assertSame('Fire safety has 3 learners. None have completed yet.', $answer['text']);
        $this->assertSame(1, $answer['dropped']);
        // The snapshot is drawn from the tool's own rows.
        $report = $answer['report'];
        $this->assertSame('Learners in Fire safety', $report['title']);
        $this->assertSame(['Person', 'Status', 'Progress percent'], array_column($report['columns'], 'label'));
        $this->assertCount(3, $report['rows']);
        $names = array_map(fn($r) => $r['cells'][0]['value'], $report['rows']);
        sort($names);
        $this->assertSame(['Ana Ruiz', 'Daniel Kim', 'Maria Lopez'], $names);
        $this->assertSame('3', $report['figures'][0]['value']);
        // Only the plugin's own pages are offered; follow-ups with figures not in the data are dropped.
        $this->assertSame(['Open Fire safety'], array_column($answer['next']['actions'], 'label'));
        $this->assertSame(['Who is overdue?'], $answer['followups']);
        $this->assertNotEmpty($answer['sources']);

        $log = $DB->get_record(usage::TABLE, ['kind' => usage::ANSWER]);
        $this->assertSame([2, 'find_course,course_learners', 1], [(int) $log->tools, $log->toolnames, (int) $log->dropped]);

        // A follow-up in the same chat carries the earlier question and answer.
        $fake->replies = [fake_connection::text(json_encode(['text' => 'Nobody is overdue.']))];
        chat::ask($out['conv'], 'Who is overdue?', context::current());
        $sent = end($fake->sent)['messages'];
        $this->assertSame('How many learners are in Fire safety?', $sent[0]['text']);
        $this->assertStringContainsString('(Showed the report: Learners in Fire safety.)', $sent[1]['text']);
        $this->assertSame('Who is overdue?', end($sent)['text']);
    }

    public function test_a_reply_that_is_not_json_is_text(): void {
        $this->site();
        connection::set_double(new fake_connection([fake_connection::text('This is not in the plugin\'s data.')]));
        $out = chat::ask(null, 'What is the weather?', context::current());
        $answer = chat::messages($out['conv'])[1]->blocks;
        $this->assertSame('This is not in the plugin\'s data.', $answer['text']);
        $this->assertNull($answer['report']);
    }

    public function test_off_limit_and_error(): void {
        global $DB;
        $s = $this->site();
        settings::set(['aienabled' => 0]);
        $out = chat::ask(null, 'Hello', context::current());
        $this->assertSame(chat::OFF, $out['status']);
        $this->assertSame(0, $DB->count_records(usage::TABLE));

        settings::set(['aienabled' => 1, 'aiperday' => 1]);
        connection::set_double(new fake_connection([fake_connection::text('{"text": "Hi."}')]));
        $this->assertSame(chat::OK, chat::ask(null, 'Hello', context::current())['status']);
        $out = chat::ask(null, 'Again', context::current());
        $this->assertSame(chat::LIMIT, $out['status']);
        $this->assertSame(
            get_string('ai:chat:limit:day', 'local_chronifycompliance'),
            chat::messages($out['conv'])[1]->text
        );

        settings::set(['aiperday' => 40]);
        connection::set_double(new fake_connection([reply::failed('overloaded')]));
        $out = chat::ask(null, 'Hello', context::current());
        $this->assertSame(chat::ERROR, $out['status']);
        $this->assertSame('overloaded', $DB->get_field(usage::TABLE, 'error', ['status' => chat::ERROR]));
    }

    public function test_tools_stop_after_the_last_round(): void {
        $s = $this->site();
        $replies = [];
        for ($i = 0; $i < chat::MAX_ROUNDS; $i++) {
            $replies[] = fake_connection::calls(['find_course' => ['words' => 'Fire']]);
        }
        $replies[] = fake_connection::text('{"text": "Found it."}');
        $fake = new fake_connection($replies);
        connection::set_double($fake);
        $out = chat::ask(null, 'Find Fire', context::current());
        $this->assertSame(chat::OK, $out['status']);
        $this->assertCount(chat::MAX_ROUNDS + 1, $fake->sent);
        // The last request keeps the tools defined (earlier calls refer to them) but allows none, so the model answers.
        $this->assertNotEmpty(end($fake->sent)['tools']);
        $this->assertTrue(end($fake->sent)['answernow']);
        $this->assertFalse($fake->sent[0]['answernow']);
    }

    public function test_openai_and_claude_allow_no_tool_when_answering_now(): void {
        $tools = [['name' => 'find_course', 'description' => 'Find', 'input_schema' => ['type' => 'object']]];
        $openai = new \local_chronifycompliance\ai\providers\openai('gpt-6.2', 'sk');
        $openai->answernow = true;
        $this->assertSame('none', $openai->body('S', [], $tools, 10)['tool_choice']);
        $this->assertSame('none', $openai->responses_body('S', [], $tools, 10)['tool_choice']);
        $claude = new \local_chronifycompliance\ai\providers\anthropic('', 'sk');
        $claude->answernow = true;
        $this->assertSame(['type' => 'none'], $claude->body('S', [], $tools, 10)['tool_choice']);
        $claude->answernow = false;
        $this->assertArrayNotHasKey('tool_choice', $claude->body('S', [], $tools, 10));
    }

    public function test_teacher_cannot_reach_another_course(): void {
        $s = $this->site();
        $teacher = $this->getDataGenerator()->create_and_enrol($s['course'], 'editingteacher');
        $role = $this->getDataGenerator()->create_role();
        foreach (['viewcoursereport', 'useai'] as $cap) {
            assign_capability('local/chronifycompliance:' . $cap, CAP_ALLOW, $role, \context_system::instance()->id, true);
        }
        role_assign($role, $teacher->id, \context_course::instance($s['course']->id));
        \local_chronifycompliance\local\scope::reset();
        $this->setUser($teacher);
        $fake = new fake_connection([
            fake_connection::calls(['course_summary' => ['course' => $s['other']->id]]),
            fake_connection::text(json_encode(['text' => 'I cannot see First aid.', 'report' => ['call' => 'c1']])),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'How is First aid doing?', context::current());
        $this->assertStringContainsString('"status":"unavailable"', end($fake->sent[1]['messages'])['results'][0]['content']);
        $this->assertNull(chat::messages($out['conv'])[1]->blocks['report']);
        // Site tools are not even offered to a teacher.
        $this->assertNotContains('site_overview', array_column($fake->sent[0]['tools'], 'name'));
    }

    public function test_names_withheld_are_kept_for_the_screen(): void {
        $s = $this->site();
        settings::set([context::SENDNAMES => 0]);
        $fake = new fake_connection([
            fake_connection::calls(['find_person' => ['words' => 'Lopez']]),
            fake_connection::text('{"text": "Person 1 is in Fire safety."}'),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Where is Lopez?', context::current());
        $this->assertStringNotContainsString('Maria', end($fake->sent[1]['messages'])['results'][0]['content']);
        $answer = chat::messages($out['conv'])[1]->blocks;
        $this->assertSame(['Person 1'], array_keys($answer['aliases']));
    }

    public function test_cleanup_and_owner(): void {
        $this->site();
        connection::set_double(new fake_connection([fake_connection::text('{"text": "Hi."}')]));
        $out = chat::ask(null, 'Hello', context::current());
        $this->assertCount(1, chat::conversations((int) get_admin()->id));
        $this->assertSame(0, chat::cleanup(time()));
        $this->assertSame(1, chat::cleanup(time() + 31 * DAYSECS));
        $this->assertSame([], chat::conversations((int) get_admin()->id));
        $this->expectException(\moodle_exception::class);
        chat::conversation($out['conv'], 12345);
    }

    public function test_number_check(): void {
        $allowed = answer::allowed([], 'learners in 2026');
        [$text, $dropped] = answer::check('There are 2026 rows. Up 12.5% from 1,284. 3 courses. 1. Do this.', $allowed);
        $this->assertSame('There are 2026 rows. 3 courses. 1. Do this.', $text);
        $this->assertSame(1, $dropped);
        $r = new result();
        $r->figures = ['completed_percent' => 46.8, 'learners' => 1284];
        $allowed = answer::allowed(['c1' => ['name' => 'x', 'result' => $r]], '');
        $this->assertSame(['1,284 learners, 47% completed.', 0], answer::check('1,284 learners, 47% completed.', $allowed));
    }

    public function test_a_reply_cut_off_before_it_started_is_asked_again_with_more_room(): void {
        $this->site();
        $cut = new reply();
        $cut->stop = reply::MAX;
        $fake = new fake_connection([$cut, fake_connection::text('{"text": "Here it is."}')]);
        connection::set_double($fake);
        $out = chat::ask(null, 'How many learners?', context::current());
        $this->assertSame(chat::OK, $out['status']);
        $this->assertCount(2, $fake->sent);
    }

    public function test_an_answer_past_its_deadline_says_so(): void {
        $this->site();
        $fake = new fake_connection([reply::failed(connection::TOOSLOW)]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Where do learners get stuck?', context::current());
        $this->assertSame(chat::ERROR, $out['status']);
        $last = array_values(array_filter(chat::messages($out['conv']), fn($m) => $m->role === 'assistant'))[0];
        $this->assertStringContainsString('2:30 minutes', $last->text);
        $this->assertEqualsWithDelta(time() + chat::DEADLINE, $fake->deadline, 2);
    }

    public function test_a_question_is_kept_first_and_answered_in_a_request_of_its_own(): void {
        $this->site();
        $fake = new fake_connection([fake_connection::text('{"text": "Here it is."}')]);
        connection::set_double($fake);
        $out = chat::submit(null, 'How many learners?', context::current());
        $this->assertSame(chat::PENDING, $out['status']);
        $this->assertCount(0, $fake->sent);
        $this->assertGreaterThan(0, chat::waiting($out['conv']));
        $answer = chat::answer($out['conv'], context::current());
        $this->assertSame(chat::OK, $answer['status']);
        $this->assertSame(0, chat::waiting($out['conv']));
        // Asked again, nothing waits.
        $this->assertSame(chat::DONE, chat::answer($out['conv'], context::current())['status']);
        $this->assertCount(1, $fake->sent);
    }

    public function test_a_failed_run_is_written_into_the_chat(): void {
        $this->site();
        connection::set_double(new fake_connection([]));
        $out = chat::submit(null, 'How many learners?', context::current());
        $failed = chat::failed($out['conv'], context::current(), 'Out of memory');
        $this->assertSame(chat::ERROR, $failed['status']);
        $this->assertSame(0, chat::waiting($out['conv']));
        $this->assertSame(chat::DONE, chat::failed($out['conv'], context::current(), 'Again')['status']);
    }

    public function test_the_chat_page_asks_for_a_waiting_answer(): void {
        $this->site();
        connection::set_double(new fake_connection([]));
        $out = chat::submit(null, 'How many learners?', context::current());
        global $PAGE;
        $view = new \local_chronifycompliance\output\chat_view((int) $GLOBALS['USER']->id, $out['conv']);
        $data = $view->export_for_template($PAGE->get_renderer('core'));
        $pending = end($data['messages'])['pending'];
        $this->assertSame((int) $out['conv'], $pending['conv']);
        $this->assertTrue($pending['auto']);
    }

    public function test_run_tokens_name_the_person_and_chat_for_an_hour(): void {
        $this->resetAfterTest();
        $token = chat::run_token(5, 9, 1000);
        $this->assertSame([5, 9], chat::read_run_token($token, 1000 + 60));
        $this->assertNull(chat::read_run_token($token, 1000 + HOURSECS + 1));
        $this->assertNull(chat::read_run_token(str_replace('5.9.', '6.9.', $token), 1001));
        $this->assertNull(chat::read_run_token('nonsense', 1001));
    }
}
