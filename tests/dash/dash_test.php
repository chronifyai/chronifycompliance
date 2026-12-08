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

namespace local_chronifycompliance\dash;

use local_chronifycompliance\ask\builder;
use local_chronifycompliance\output\builder_view;
use local_chronifycompliance\output\dash_gallery;
use local_chronifycompliance\output\dash_view;

#[\PHPUnit\Framework\Attributes\CoversClass(store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(gallery::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(briefing::class)]
/**
 * Tests of the question builder, the dashboard gallery and saved dashboards.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\dash\store
 * @covers \local_chronifycompliance\dash\gallery
 * @covers \local_chronifycompliance\ask\builder
 * @covers \local_chronifycompliance\dash\briefing
 */
final class dash_test extends \advanced_testcase {
    /**
     * The builder picks the most specific question the details fill.
     */
    public function test_builder(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety refresher']);
        \local_chronifycompliance\ask\details::reset();

        $choice = builder::clean(['who' => 'nobody', 'what' => 'x', 'when' => 'never', 'by' => 'x']);
        $this->assertSame(['who' => 'learners', 'what' => 'notstarted', 'where' => '', 'where2' => '', 'when' => '',
            'by' => 'course'], $choice);
        $this->assertSame('hasntstartedterm', builder::question($choice, builder::details($choice)));

        $choice = builder::clean(['who' => 'learners', 'what' => 'notstarted', 'where' => 'course:' . $course->id,
            'when' => 'month']);
        $details = builder::details($choice);
        $this->assertSame('Fire safety refresher', $details['course']['label']);
        $this->assertArrayHasKey('period', $details);
        $this->assertSame('hasntstartedcourse', builder::question($choice, $details));
        $this->assertStringContainsString('ask.php', builder_view::answer_url($choice)->out(false));

        // Values from an address are checked: an unknown course and a bad period are dropped.
        $values = builder::from_values(['course' => '999999', 'period' => 'soon', 'by' => 'category',
            'category' => (string) $course->category]);
        $this->assertSame(['by', 'category'], array_keys($values));

        global $PAGE;
        $PAGE->set_url('/local/chronifycompliance/builder.php');
        $output = $PAGE->get_renderer('core');
        $data = (new builder_view($choice, true))->export_for_template($output);
        $this->assertSame(6, $data['cols']);
        $this->assertStringContainsString('Fire safety refresher', $data['sentence']);
        $html = $output->render_from_template('local_chronifycompliance/builder_view', $data);
        $this->assertStringContainsString('data-region="builder-form"', $html);
    }

    /**
     * Saved dashboards: create, add, remove, rename and delete, private to their owner.
     */
    public function test_store(): void {
        $this->resetAfterTest();
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $id = store::create((int) $owner->id, '  My week ', [['q' => 'peopleoverdue'], ['q' => 'nosuchquestion']]);
        $dash = store::get($id, (int) $owner->id);
        $this->assertSame('My week', $dash->name);
        $this->assertSame([['q' => 'peopleoverdue', 'd' => []]], $dash->items);
        $this->assertNull(store::get($id, (int) $other->id));

        $this->assertTrue(store::add_item($id, (int) $owner->id, ['q' => 'alreadylapsed', 'd' => []]));
        $this->assertFalse(store::add_item($id, (int) $other->id, ['q' => 'alreadylapsed', 'd' => []]));
        store::remove_item($id, (int) $owner->id, 0);
        store::rename($id, (int) $owner->id, 'Lapsed');
        $dash = store::get($id, (int) $owner->id);
        $this->assertSame('Lapsed', $dash->name);
        $this->assertSame('alreadylapsed', $dash->items[0]['q']);
        $this->assertCount(1, store::for_user((int) $owner->id));

        store::delete($id, (int) $other->id);
        $this->assertCount(1, store::for_user((int) $owner->id));
        store::delete($id, (int) $owner->id);
        $this->assertCount(0, store::for_user((int) $owner->id));
    }

    /**
     * The gallery shows every ready made dashboard to leaders, and a teacher only the ones made for their view.
     */
    public function test_gallery(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertCount(count(gallery::READY), gallery::ready());
        store::create(2, 'Mine', [['q' => 'peopleoverdue']]);
        $PAGE->set_url(dash_gallery::URL);
        $output = $PAGE->get_renderer('core');
        $data = (new dash_gallery())->export_for_template($output);
        $this->assertCount(count(gallery::READY) + 1, $data['cards']);
        $data = (new dash_gallery(gallery::YOURS))->export_for_template($output);
        $this->assertCount(1, $data['cards']);
        $html = $output->render_from_template('local_chronifycompliance/dash_gallery', $data);
        $this->assertStringContainsString('Mine', $html);

        $view = new dash_view('Compliance training', gallery::ready()['compliance']['items'], gallery::LEADERS, 0, 'compliance');
        $data = $view->export_for_template($output);
        $this->assertCount(3, $data['panels']);
        $this->assertNotEmpty($data['copyurl']);
        $this->assertStringContainsString(
            'data-region="dash-view"',
            $output->render_from_template('local_chronifycompliance/dash_view', $data)
        );

        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_user();
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance()->id, true);
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        accesslib_clear_all_caches_for_unit_testing();
        \local_chronifycompliance\local\scope::reset();
        $this->setUser($teacher);
        // Compliance training reads reports a teacher sees for their own courses.
        $this->assertSame(['compliance', 'mycourses'], array_keys(gallery::ready()));
    }

    /**
     * The briefing of a dashboard, its PDF, and the Monday email to the owner.
     */
    public function test_briefing_and_monday(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Anatomy basics']);
        $pass = 1000;
        set_config('pass_progress', $pass, 'local_chronifycompliance');
        for ($i = 0; $i < 3; $i++) {
            $user = $gen->create_user();
            $DB->insert_record(\local_chronifycompliance\data\datasets\progress::TABLE, ['pass' => $pass,
                'userid' => $user->id, 'courseid' => $course->id, 'timeenrolled' => time(), 'timecompleted' => 0, 'done' => 0,
                'total' => 4, 'progress' => 0, 'lastaccess' => 0, 'lastactivity' => 0, 'risk' => 10]);
        }
        $this->setAdminUser();
        $items = [['q' => 'hasntstartedterm', 'd' => []]];
        $b = (new briefing('First week', $items, ['notstarted']))->export();
        $this->assertSame('First week: 3 enrolments haven\'t started', $b['headline']);
        $this->assertSame('Not started', $b['tiles'][0]['label']);
        $this->assertNotEmpty($b['actions']);
        $this->assertStringStartsWith('%PDF', (new briefing('First week', $items, ['notstarted']))->pdf());
        $plain = (new briefing('Lapsed', [['q' => 'alreadylapsed', 'd' => []]], []))->export();
        $this->assertCount(1, $plain['changed']);

        $id = store::create(2, 'First week', $items);
        store::set_schedule($id, 2, store::SCHEDULE_MONDAY);
        store::create(2, 'Not sent', $items);
        $this->assertSame([$id], array_map('intval', array_keys(store::scheduled())));
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/1 dashboards sent/');
        (new \local_chronifycompliance\task\send_dashboards())->execute();
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('dashboard', $messages[0]->eventtype);
        $this->assertStringContainsString('3 enrolments', $messages[0]->subject);
        store::set_schedule($id, 2, '');
        $this->assertSame([], store::scheduled());
    }
}
