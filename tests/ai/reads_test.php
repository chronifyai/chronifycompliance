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

use local_chronifycompliance\ai\reads\reads;
use local_chronifycompliance\tests\fake_connection;

/**
 * Tests of prepared reads: the chat pauses on a card, reads Moodle's own records only after Allow once, goes on without
 * them on Not now, logs the choice, and never reads outside the person's scope. Replies are recorded; nothing is sent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\chat
 * @covers \local_chronifycompliance\ai\reads\read
 * @covers \local_chronifycompliance\ai\reads\reads
 * @covers \local_chronifycompliance\ai\tools\prepared_read
 */
final class reads_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_connection::reset();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['fullname' => 'Fire safety']);
        foreach (['Maria Lopez', 'Daniel Kim'] as $name) {
            [$first, $last] = explode(' ', $name);
            $gen->create_and_enrol($this->course, 'student', ['firstname' => $first, 'lastname' => $last]);
        }
    }

    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    public function test_allow_once_reads_and_answers(): void {
        global $DB;
        $fake = new fake_connection([
            fake_connection::calls(['prepared_read' => ['read' => 'enrolmethods', 'course' => $this->course->id]]),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'How do people get into Fire safety?', context::current());
        $this->assertSame(chat::PERMISSION, $out['status']);
        $card = chat::messages($out['conv'])[1];
        $this->assertSame('Read the enrolment methods of Fire safety?', $card->blocks['permission']['title']);
        // Nothing was read and nothing logged yet.
        $this->assertSame(0, $DB->count_records(usage::TABLE));

        $fake->replies = [fake_connection::text(json_encode(['text' => 'Fire safety has 3 enrolment methods.']))];
        $out = chat::resume((int) $card->id, true, context::current());
        $this->assertSame(chat::OK, $out['status']);
        // The read went to the model as a tool result, with its rows.
        $last = end(end($fake->sent)['messages']);
        $this->assertSame('tool', $last['role']);
        $this->assertStringContainsString('Manual enrolments', $last['results'][0]['content']);
        $answer = chat::messages($out['conv'])[2];
        $this->assertSame('Fire safety has 3 enrolment methods.', $answer->text);
        // The card shows the choice; the log says what was read.
        $card = chat::messages($out['conv'])[1];
        $this->assertSame(chat::ALLOWED, $card->status);
        $this->assertArrayNotHasKey('state', $card->blocks);
        $log = $DB->get_record(usage::TABLE, []);
        $this->assertSame(1, (int) $log->livereads);
        $this->assertStringStartsWith('Allowed: Read the enrolment methods of Fire safety?', $log->livestate);
        // A card is answered once.
        $this->expectException(\moodle_exception::class);
        chat::resume((int) $card->id, true, context::current());
    }

    public function test_not_now_goes_on_without_it(): void {
        global $DB;
        $fake = new fake_connection([
            fake_connection::calls(['prepared_read' => ['read' => 'gradebook', 'course' => $this->course->id]]),
            fake_connection::text(json_encode(['text' => 'I could not check each grade item.'])),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Grades in Fire safety?', context::current());
        $card = chat::messages($out['conv'])[1];
        $out = chat::resume((int) $card->id, false, context::current());
        $this->assertSame(chat::OK, $out['status']);
        $this->assertStringContainsString('Not now', end(end($fake->sent)['messages'])['results'][0]['content']);
        $this->assertSame(chat::DECLINED, chat::messages($out['conv'])[1]->status);
        $this->assertStringStartsWith('Not now:', $DB->get_field(usage::TABLE, 'livestate', []));
    }

    public function test_reads_stay_in_scope_and_run(): void {
        $gen = $this->getDataGenerator();
        $other = $gen->create_course(['fullname' => 'First aid']);
        $teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $role = $gen->create_role();
        foreach (['viewcoursereport', 'useai'] as $cap) {
            assign_capability('local/chronifycompliance:' . $cap, CAP_ALLOW, $role, \context_system::instance()->id, true);
        }
        role_assign($role, $teacher->id, \context_course::instance($this->course->id));
        \local_chronifycompliance\local\scope::reset();
        $this->setUser($teacher);
        $fake = new fake_connection([
            fake_connection::calls(['prepared_read' => ['read' => 'gradebook', 'course' => $other->id]]),
            fake_connection::text(json_encode(['text' => 'I cannot see First aid.'])),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Grades in First aid?', context::current());
        // No card: the course is outside what the teacher may see, and the model is told so.
        $this->assertSame(chat::OK, $out['status']);
        $this->assertStringContainsString('outside what they may see', end($fake->sent[1]['messages'])['results'][0]['content']);

        // Every read checks and runs on the teacher's own course.
        $context = context::current();
        foreach (reads::all() as $id => $read) {
            $args = $read->check(['course' => $this->course->id, 'from' => '2026-01-01'], $context);
            $this->assertNotEmpty($read->title($args, $context), $id);
            $this->assertGreaterThanOrEqual(0, $read->estimate($args, $context), $id);
            $this->assertSame(\local_chronifycompliance\ai\result::OK, $read->run($args, $context)->status, $id);
        }
        // The tool reads nothing by itself.
        $this->assertSame(result::ERROR, toolbox::call('prepared_read', ['read' => 'gradebook',
            'course' => $this->course->id], $context)->status);
    }
}
