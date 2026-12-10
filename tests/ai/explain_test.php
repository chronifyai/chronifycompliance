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

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\output\chat_view;
use local_chronifycompliance\tests\demo\seeder;
use local_chronifycompliance\tests\fake_connection;

/**
 * Tests of Explain and fix: a chat started from a problem, its fix plan checked against the data, and Fix it for me
 * limited to problems the tools said it can fix. Replies are recorded; nothing is sent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\chat
 * @covers \local_chronifycompliance\ai\answer
 * @covers \local_chronifycompliance\output\chat_view
 */
final class explain_test extends \advanced_testcase {
    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    /**
     * A demo course with a problem Fix it for me can fix, checked, and AI on.
     *
     * @return \local_chronifycompliance\check\finding
     */
    private function problem(): \local_chronifycompliance\check\finding {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_connection::reset();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $courseid = seeder::seed(['requireddeleted'])['requireddeleted'];
        course_auditor::audit($courseid, true);
        foreach (finding_store::get_course_findings($courseid) as $f) {
            if ($f->fixable) {
                return $f;
            }
        }
        $this->fail('The demo course has no problem Fix it for me can fix.');
    }

    public function test_explain_a_problem_gives_a_checked_plan(): void {
        $f = $this->problem();
        $plan = [
            'text' => 'One course has this problem.',
            'plan' => [
                'title' => 'A deleted activity in 1 course',
                'wrong' => 'The course needs an activity that is gone. 75% of learners gave up.',
                'why' => 'Nobody can complete the course.',
                'figures' => [['label' => 'Courses', 'value' => '1', 'note' => 'Required', 'tone' => 'bad'],
                    ['label' => 'Learners', 'value' => '4,321', 'note' => '', 'tone' => 'warn']],
                'steps' => ['**Fix the course.** Fix it for me removes the condition with a preview and undo.',
                    'Check again after 99 days.'],
                'first' => 'Fix the course first.',
                'fix' => [$f->id, 999999],
            ],
            'ask' => 'Want me to list the learners?',
            'followups' => ['Yes'],
        ];
        $fake = new fake_connection([
            fake_connection::calls(['finding_detail' => ['finding' => $f->id], 'list_findings' => ['check' => $f->checkid]]),
            fake_connection::text(json_encode($plan)),
        ]);
        connection::set_double($fake);
        $out = chat::explain((int) $f->id, '', context::current());
        $this->assertSame(chat::OK, $out['status']);

        // The model was told where the chat started.
        $this->assertStringContainsString('finding id ' . $f->id, $fake->sent[0]['system']);
        $messages = chat::messages($out['conv']);
        $this->assertSame(get_string('ai:explain:question', 'local_chronifycompliance'), $messages[0]->text);
        $this->assertStringContainsString('Problems', $messages[0]->blocks['origin']);

        $p = $messages[1]->blocks['plan'];
        // Sentences and figures with numbers not in the data are left out: 75%, 4,321 and 99 days.
        $this->assertSame('The course needs an activity that is gone.', $p['wrong']);
        $this->assertSame(['Courses'], array_column($p['figures'], 'label'));
        $this->assertCount(1, $p['steps']);
        $this->assertSame(3, $messages[1]->blocks['dropped']);
        // Fix it for me fixes only problems the tools said it can fix.
        $this->assertSame([(int) $f->id], $p['fix']);
        $this->assertSame((int) $f->id, $p['finding']);
        $this->assertNull($messages[1]->blocks['report']);

        // The plan opens beside the chat, with Fix it for me through the bulk preview.
        $view = new chat_view((int) $GLOBALS['USER']->id, $out['conv'], (int) $messages[1]->id);
        $data = $view->export_for_template(new \renderer_base(new \moodle_page(), null));
        $this->assertTrue($data['panel']['isplan']);
        $this->assertTrue($data['panel']['fix']['bulk']);
        $this->assertSame((string) $f->id, $data['panel']['fix']['findings']);
        $this->assertSame((int) $f->id, $data['panel']['expert']['findingid']);
        $this->assertSame('Started from', get_string('ai:explain:from', 'local_chronifycompliance'));
        $this->assertSame($messages[0]->blocks['origin'], $data['messages'][0]['origin']);

        // A follow-up keeps the problem in view.
        $fake->replies = [fake_connection::text(json_encode(['text' => 'Done.']))];
        chat::ask($out['conv'], 'And then?', context::current());
        $this->assertStringContainsString('finding id ' . $f->id, end($fake->sent)['system']);
        $this->assertStringContainsString('Showed the fix plan', json_encode(end($fake->sent)['messages']));

        // Once fixed, the button is gone.
        finding_store::set_status((int) $f->id, \local_chronifycompliance\check\finding::STATUS_FIXED);
        $data = $view->export_for_template(new \renderer_base(new \moodle_page(), null));
        $this->assertNull($data['panel']['fix']);
    }

    public function test_links_and_who_may_explain(): void {
        $f = $this->problem();
        $this->assertNotNull(chat_view::explain_url((int) $f->id));
        $this->assertStringContainsString('section=security', chat_view::explain_url(0, 'security'));

        // Explain all criticals is for the whole site.
        $start = chat::start(0, 'completion', context::current());
        $this->assertSame('completion', $start['explain']['section']);
        $this->assertStringContainsString('severity critical', $start['focus']);

        // A teacher of another course cannot start from this problem.
        $gen = $this->getDataGenerator();
        $other = $gen->create_course();
        $teacher = $gen->create_and_enrol($other, 'editingteacher');
        $role = $gen->create_role();
        foreach (['viewcoursereport', 'useai'] as $cap) {
            assign_capability('local/chronifycompliance:' . $cap, CAP_ALLOW, $role, \context_system::instance()->id, true);
        }
        role_assign($role, $teacher->id, \context_course::instance($other->id));
        \local_chronifycompliance\local\scope::reset();
        $this->setUser($teacher);
        try {
            chat::start((int) $f->id, '', context::current());
            $this->fail('A problem outside the person\'s courses was explained.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ai:unavailable', $e->errorcode);
        }
        try {
            chat::start(0, 'completion', context::current());
            $this->fail('A section was explained to a teacher.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ai:unavailable', $e->errorcode);
        }

        // With AI off there is no link.
        $this->setAdminUser();
        settings::set(['aienabled' => 0]);
        \cache::make_from_params(\cache_store::MODE_REQUEST, 'local_chronifycompliance', 'explain')->purge();
        $this->assertNull(chat_view::explain_url((int) $f->id));
    }
}
