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

use local_chronifycompliance\dash\store;
use local_chronifycompliance\output\dash_view;
use local_chronifycompliance\tests\fake_connection;

/**
 * Tests of saving an answer of Chronify: on a dashboard that reads its tool again with new data, as a one page PDF,
 * and the people a task can be given to. Replies are recorded; nothing is sent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\saved
 * @covers \local_chronifycompliance\dash\store
 * @covers \local_chronifycompliance\output\plan_view
 */
final class saved_test extends \advanced_testcase {
    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    public function test_answer_saved_on_a_dashboard_reads_new_data(): void {
        global $USER;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_connection::reset();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Fire safety']);
        $gen->create_and_enrol($course, 'student', ['firstname' => 'Maria', 'lastname' => 'Lopez']);
        $refresh = fn() => \local_chronifycompliance\data\refresher::refresh(
            \local_chronifycompliance\data\dataset_registry::get_dataset('progress'),
            ['pace' => 0]
        );
        $refresh();
        connection::set_double(new fake_connection([
            fake_connection::calls(['course_learners' => ['course' => $course->id]]),
            fake_connection::text(json_encode(['text' => 'Fire safety has 1 learner.', 'report' => [
                'title' => 'Learners in Fire safety', 'call' => 'c1', 'figures' => ['learners'],
                'columns' => ['person', 'status']]])),
        ]));
        $out = chat::ask(null, 'Learners in Fire safety?', context::current());
        $message = chat::messages($out['conv'])[1];

        $item = saved::item_from_message((int) $message->id, (int) $USER->id);
        $this->assertEquals(['course_learners', ['course' => $course->id]], [$item['t'], $item['a']]);
        $this->assertSame('Learners in Fire safety', $item['s']['title']);
        // Not someone else's chat.
        $this->assertNull(saved::item_from_message((int) $message->id, (int) $USER->id + 1000));

        $id = store::create((int) $USER->id, $item['s']['title'], [$item]);
        $dash = store::get($id, (int) $USER->id);
        $this->assertSame('course_learners', $dash->items[0]['t']);

        // A second learner joins: the dashboard shows today's data without asking AI again.
        $gen->create_and_enrol($course, 'student', ['firstname' => 'Daniel', 'lastname' => 'Kim']);
        $refresh();
        connection::set_double(new fake_connection([]));
        $data = (new dash_view($dash->name, $dash->items, 'administrators', $id))->export_for_template(
            new \renderer_base(new \moodle_page(), null)
        );
        $this->assertSame('Learners in Fire safety', $data['panels'][0]['question']);
        $this->assertStringContainsString('2', $data['panels'][0]['sentence']);
        $names = array_column($data['panels'][0]['rows'], 'text');
        sort($names);
        $this->assertSame(['Daniel Kim', 'Maria Lopez'], $names);

        // Its one page briefing and PDF.
        $briefing = new \local_chronifycompliance\dash\briefing($dash->name, $dash->items, []);
        $this->assertStringContainsString('Learners in Fire safety', $briefing->export()['changed'][0]['text']);
        $this->assertStringStartsWith('%PDF', $briefing->pdf());
    }

    public function test_owners_a_task_can_be_given_to(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $manager = $gen->create_user(['firstname' => 'Ana', 'lastname' => 'Manager']);
        role_assign($gen->create_role(['archetype' => 'manager']), $manager->id, \context_system::instance());
        $owners = \local_chronifycompliance\output\plan_view::owners(
            (int) $USER->id,
            \local_chronifycompliance\local\scope::for_user()
        );
        $this->assertArrayHasKey((int) $manager->id, $owners);
        $this->assertArrayNotHasKey((int) $USER->id, $owners);
    }
}
