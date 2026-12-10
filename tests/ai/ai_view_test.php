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

use local_chronifycompliance\output\ai_view;
use local_chronifycompliance\output\app_shell;

#[\PHPUnit\Framework\Attributes\CoversClass(ai_view::class)]
/**
 * Tests of Connect AI and What was sent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\ai_view
 */
final class ai_view_test extends \advanced_testcase {
    public function test_connect_tab(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = (new ai_view(ai_view::CONNECT))->export_for_template($PAGE->get_renderer('core'));
        $this->assertFalse($data['enabled']);
        $this->assertFalse($data['keyset']);
        $this->assertTrue($data['sendnames']);
        $this->assertSame(['anthropic', 'openai', 'moodle'], array_column($data['connections'], 'value'));
        $this->assertTrue($data['connections'][0]['checked']);
        $this->assertSame('5,000,000', $data['numbers'][1]['value']);
        settings::set(['aiapikey' => 'sk-secret', 'aienabled' => 1]);
        $data = (new ai_view(ai_view::CONNECT, ['ok' => true, 'text' => 'Connected']))->export_for_template(
            $PAGE->get_renderer('core')
        );
        $this->assertTrue($data['keyset']);
        $this->assertTrue($data['enabled']);
        // The key is never sent back to the browser.
        $html = $PAGE->get_renderer('core')->render_from_template('local_chronifycompliance/ai_connect', $data);
        $this->assertStringNotContainsString('sk-secret', $html);
        $this->assertStringContainsString('Connected', $html);
    }

    public function test_log_tab(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Maria', 'lastname' => 'Lopez']);
        $now = time();
        usage::record(['userid' => $user->id, 'question' => 'how many learners?', 'tools' => ['find_course'],
            'tokensin' => 6000, 'tokensout' => 210, 'livereads' => 1, 'livestate' => '1 prepared, not now', 'dropped' => 1], $now);
        usage::record(['userid' => $user->id, 'kind' => usage::TEST, 'tokensin' => 12, 'names' => 0], $now);
        $data = (new ai_view(ai_view::LOG, null, 0, $now))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(['1', '1', '1', '1'], array_column($data['tiles'], 'value'));
        $this->assertSame('1 not now', $data['tiles'][2]['sub']);
        $this->assertCount(2, $data['rows']);
        $questions = array_column($data['rows'], 'question');
        $this->assertContains('how many learners?', $questions);
        $this->assertContains(get_string('ai:log:test', 'local_chronifycompliance'), $questions);
        $this->assertContains('Maria Lopez', array_column($data['rows'], 'who'));
        $this->assertStringStartsWith('6,222 of', $data['tokens']);
    }

    public function test_menu_items(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame(['datasets', 'connectai', 'ailog'], array_column(app_shell::data_items('connectai'), 'key'));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame([], app_shell::data_items('datasets'));
    }
}
