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
        $this->assertSame(['datasets', 'connectai', 'ailog', 'features'], array_column(app_shell::data_items('connectai'), 'key'));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame([], app_shell::data_items('datasets'));
    }

    /**
     * A stored key is shown as text with Change key, never in a box a browser could fill; Change key opens an empty box.
     */
    public function test_stored_key_is_not_in_a_box(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/ai.php');
        settings::set(['aiprovider' => connection::ANTHROPIC, 'aiapikey' => 'sk-ant-api03-abcdefghijklmnop4f2a']);
        $output = $PAGE->get_renderer('core');
        $data = (new ai_view(ai_view::CONNECT))->export_for_template($output);
        $this->assertSame('Key stored, ends in 4f2a', $data['keystored']);
        $html = $output->render_from_template('local_chronifycompliance/ai_connect', $data);
        $this->assertStringNotContainsString('name="aiapikey"', $html);
        $this->assertStringContainsString('changekey=1', $html);
        $data = (new ai_view(ai_view::CONNECT, null, 0, null, true))->export_for_template($output);
        $this->assertSame('', $data['keystored']);
        $html = $output->render_from_template('local_chronifycompliance/ai_connect', $data);
        $this->assertStringContainsString('autocomplete="new-password"', $html);
        $this->assertStringContainsString('data-1p-ignore', $html);
    }

    /**
     * A typed key must look like the chosen service's: a site password is refused.
     */
    public function test_keys_look_like_keys(): void {
        $this->assertTrue(connection::looks_like_key(connection::ANTHROPIC, 'sk-ant-api03-abcdefghijklmnopqrstuv'));
        $this->assertTrue(connection::looks_like_key(connection::OPENAI, 'sk-proj-abcdefghijklmnopqrstuv'));
        $this->assertFalse(connection::looks_like_key(connection::ANTHROPIC, 'MySitePassword!2024'));
        $this->assertFalse(connection::looks_like_key(connection::ANTHROPIC, 'sk-proj-abcdefghijklmnopqrstuv'));
        $this->assertFalse(connection::looks_like_key(connection::OPENAI, 'sk-short'));
        $this->assertFalse(connection::looks_like_key(connection::OPENAI, 'sk-abc defghijklmnopqrstuvwxyz'));
        $this->assertFalse(connection::looks_like_key(connection::MOODLE, 'sk-ant-api03-abcdefghijklmnopqrstuv'));
    }

    /**
     * The Names column says what really went out, and a request opens to what was read, the names, where it went.
     */
    public function test_names_sent_and_detail(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety']);
        $row = fn(array $v) => (object) ($v + ['tokensin' => 100, 'namecount' => 0, 'names' => 1]);
        $this->assertSame('Not sent', ai_view::names_sent($row(['tokensin' => 0, 'namecount' => 3])));
        $this->assertSame('12 names', ai_view::names_sent($row(['namecount' => 12])));
        $this->assertSame('None', ai_view::names_sent($row([])));
        $this->assertSame('Setting on', ai_view::names_sent($row(['namecount' => -1])));

        \local_chronifycompliance\ai\usage::record(['userid' => 2, 'provider' => connection::ANTHROPIC,
            'model' => 'claude-haiku-5-5', 'question' => 'Show the course summary', 'tools' => ['course_summary'],
            'calls' => [['t' => 'course_summary', 'a' => ['course' => (int) $course->id]]], 'tokensin' => 900,
            'tokensout' => 80, 'names' => 1, 'namecount' => 0]);
        \local_chronifycompliance\ai\usage::record(['userid' => 2, 'provider' => connection::ANTHROPIC, 'model' => 'x',
            'question' => 'Explain this problem', 'tokensin' => 0, 'status' => 'error', 'error' => 'invalid x-api-key']);
        $data = (new ai_view(ai_view::LOG))->export_for_template($PAGE->get_renderer('core'));
        [$failed, $ok] = $data['rows'];
        $this->assertSame('Not sent', $failed['names']);
        $sent = array_column($failed['detail']['items'], 'value', 'label')['Sent to'];
        $this->assertStringContainsString('Nothing reached Claude', $sent);
        $items = array_column($ok['detail']['items'], 'value', 'label');
        $this->assertSame('Course summary (Fire safety)', $items['Read']);
        $this->assertSame('None: nothing read named a person', $items['Names']);
        $this->assertSame('Claude (claude-haiku-5-5), 900 tokens in, 80 out', $items['Sent to']);
    }

    /**
     * Real names are counted as the model is given them; aliases are not.
     */
    public function test_names_counted(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $a = $this->getDataGenerator()->create_user();
        $b = $this->getDataGenerator()->create_user();
        $on = \local_chronifycompliance\ai\context::current(null, true);
        $on->name($a);
        $on->name($a);
        $on->name($b);
        $this->assertSame(2, $on->named());
        $off = \local_chronifycompliance\ai\context::current(null, false);
        $off->name($a);
        $this->assertSame(0, $off->named());
    }
}
