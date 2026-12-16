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

use local_chronifycompliance\output\chat_view;
use local_chronifycompliance\tests\fake_connection;

#[\PHPUnit\Framework\Attributes\CoversClass(chat_view::class)]
/**
 * Tests of the Ask Chronify page, the Ask box's Ask Chronify and the menu item.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\chat_view
 * @covers \local_chronifycompliance\ai\answer
 */
final class chat_view_test extends \advanced_testcase {
    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    /**
     * A chat with two answers, each with a report, and the second's names withheld.
     *
     * @return array conv, reports (message ids)
     */
    private function chat(): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        fake_connection::reset();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $gen = $this->getDataGenerator();
        $gen->create_course(['fullname' => 'Fire safety']);
        $gen->create_course(['fullname' => 'First aid']);
        $person = $gen->create_user(['firstname' => 'Maria', 'lastname' => 'Lopez']);
        $fake = new fake_connection([
            fake_connection::calls(['find_course' => ['words' => 'F']]),
            fake_connection::text(json_encode(['text' => 'You have 2 courses.', 'report' => ['title' => 'Your courses',
                'call' => 'c1', 'columns' => ['course']], 'followups' => ['Who is overdue?']])),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Which courses?', context::current());
        settings::set([context::SENDNAMES => 0]);
        $fake->replies = [
            fake_connection::calls(['find_person' => ['words' => 'Lopez']]),
            fake_connection::text(json_encode(['text' => 'Person 1 is the one.', 'report' => ['title' => 'Found',
                'call' => 'c2']])),
        ];
        $second = chat::ask($out['conv'], 'Find Lopez', context::current());
        return ['conv' => $out['conv'], 'reports' => [$out['message'], $second['message']], 'person' => $person];
    }

    public function test_chat_and_report_beside_it(): void {
        global $PAGE;
        $c = $this->chat();
        $view = new chat_view((int) get_admin()->id, $c['conv']);
        $this->assertFalse($view->split());
        $data = $view->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('Which courses?', $data['title']);
        $this->assertCount(4, $data['messages']);
        $first = $data['messages'][1];
        $this->assertSame('You have 2 courses.', $first['paragraphs'][0]['text']);
        // An earlier report shrinks to one line once a later answer has one.
        $this->assertTrue($first['snapshot']['small']);
        $this->assertFalse($data['messages'][3]['snapshot']['small']);
        $this->assertSame('Who is overdue?', $first['followups'][0]['text']);
        // Names sent as Person 1 are put back on screen.
        $this->assertSame('Maria Lopez is the one.', $data['messages'][3]['paragraphs'][0]['text']);
        $this->assertSame('Whole site', $data['sees']);
        $this->assertSame('Today', $data['conversations'][0]['label']);

        $view = new chat_view((int) get_admin()->id, $c['conv'], (int) $c['reports'][1]);
        $this->assertTrue($view->split());
        $data = $view->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('2 of 2', $data['panel']['position']);
        $this->assertNotNull($data['panel']['prevurl']);
        $this->assertNull($data['panel']['nexturl']);
        $this->assertContains('Maria Lopez', array_map(fn($r) => $r['cells'][0]['value'], $data['panel']['rows']));
        $html = $PAGE->get_renderer('core')->render($view);
        $this->assertStringContainsString('lcc-chat-panel', $html);

        // A report id that is not in this chat opens nothing.
        $this->assertFalse((new chat_view((int) get_admin()->id, $c['conv'], 999999))->split());
        // Someone else's chat is not shown.
        $this->expectException(\moodle_exception::class);
        new chat_view((int) $c['person']->id, $c['conv']);
    }

    public function test_ask_box_and_menu(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertNull(\local_chronifycompliance\ask\suggest::for('why are learners stuck')['ai']);
        $this->assertArrayNotHasKey('chat', \local_chronifycompliance\output\workspace_nav::get_pages());
        $overview = fn() => \local_chronifycompliance\output\section_dashboard::export_overview(
            \local_chronifycompliance\score\health_score::site(),
            new \renderer_base(new \moodle_page(), null)
        );
        $this->assertNull($overview()['askurl']);
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        // The Overview's title gets Ask Chronify once AI is connected.
        $this->assertStringEndsWith('/local/chronifycompliance/chat.php', $overview()['askurl']);
        $ai = \local_chronifycompliance\ask\suggest::for('why are learners stuck')['ai'];
        $this->assertStringContainsString('chat.php', $ai['url']);
        $this->assertStringContainsString('sesskey=', $ai['url']);
        $this->assertArrayHasKey('chat', \local_chronifycompliance\output\workspace_nav::get_pages());
    }

    public function test_nothing_found_offers_chronify(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $typed = 'zzqx blorf wibble';
        $data = (new \local_chronifycompliance\output\ask_view($typed))->export_for_template($PAGE->get_renderer('core'));
        $this->assertFalse($data['chronify']['on']);
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $data = (new \local_chronifycompliance\output\ask_view($typed))->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['chronify']['on']);
        $this->setUser($this->getDataGenerator()->create_user());
        settings::set(['aienabled' => 0]);
    }
    /**
     * Two stars make bold text; everything else stays escaped.
     */
    public function test_emphasis(): void {
        $this->assertSame('<b>212 are at risk</b> and 47 &lt;b&gt;', chat_view::emphasis('**212 are at risk** and 47 <b>'));
        $this->assertSame('Only 3 left', chat_view::emphasis('Only **3 left'));
    }

    /**
     * Bars can show parts of their total, and never more than the bar.
     */
    public function test_bar_parts(): void {
        $result = new result();
        $result->rows = [
            ['course' => 'Fire safety', 'learners' => 400, 'completed' => 150, 'at_risk' => 100],
            ['course' => 'Data protection', 'learners' => 200, 'completed' => 180, 'at_risk' => 90],
        ];
        $report = answer::report(
            ['call' => 'c1', 'chart' => 'learners', 'parts' => ['completed', 'at_risk', 'nope']],
            ['c1' => ['name' => 'course_learners', 'result' => $result]]
        );
        $this->assertSame([38, 25], array_column($report['chart'][0]['segments'], 'percent'));
        $this->assertSame(['base', 'bad'], array_column($report['chart'][0]['segments'], 'tone'));
        // Each part is measured against the largest bar, like the bars themselves.
        $this->assertSame([45, 23], array_column($report['chart'][1]['segments'], 'percent'));
        $plain = answer::report(['call' => 'c1', 'chart' => 'learners'], ['c1' => ['name' => 'x', 'result' => $result]]);
        $this->assertFalse($plain['chart'][0]['split']);
    }
}
