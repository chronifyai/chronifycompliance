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

use local_chronifycompliance\notify\registry;
use local_chronifycompliance\tests\fake_connection;

/**
 * Tests of the weekly AI briefing: written once a week as each site administrator, checked like any answer, and sent by
 * the notification Your week with Chronify, which is on from the start. Replies are recorded; nothing is sent out.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\briefing
 * @covers \local_chronifycompliance\task\write_ai_briefings
 * @covers \local_chronifycompliance\notify\notifications\aibriefing
 */
final class briefing_test extends \advanced_testcase {
    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    public function test_written_weekly_and_sent(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_connection::reset();
        $now = time();

        // AI not connected: nothing is written.
        ob_start();
        (new \local_chronifycompliance\task\write_ai_briefings())->execute();
        ob_end_clean();
        $this->assertSame(0, $DB->count_records(chat::CONV));

        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $final = json_encode([
            'text' => 'Your health score is 1 point higher. **12 learners** completed a course.',
            'next' => ['text' => 'Start with Fire safety.', 'actions' => []],
            'followups' => ['Which courses need a look?'],
        ]);
        $fake = new fake_connection([fake_connection::calls(['site_overview' => []]), fake_connection::text($final)]);
        connection::set_double($fake);
        ob_start();
        (new \local_chronifycompliance\task\write_ai_briefings())->execute();
        $out = ob_get_clean();
        $this->assertStringContainsString('1 briefings written', $out);
        $conv = $DB->get_record(chat::CONV, ['kind' => briefing::kind($now)]);
        $this->assertNotFalse($conv);
        $this->assertStringContainsString('weekly briefing', $fake->sent[0]['system']);
        $answer = chat::messages((int) $conv->id)[1];
        // The number check applies: 12 is not in the data read, so that sentence is left out.
        $this->assertSame('Your health score is 1 point higher.', $answer->text);

        // Once a week only.
        $this->setAdminUser();
        $this->assertNull(briefing::write($now));

        // The notification is on from the start and sends it, with a link to the chat.
        $n = registry::get('aibriefing');
        $this->assertTrue($n->is_default_on());
        $items = $n->find($n->default_settings(), $now);
        $this->assertCount(1, $items);
        $this->assertSame([(int) get_admin()->id], $items[0]->userids);
        $message = $n->compose($items[0], get_admin(), $n->default_settings());
        $this->assertStringContainsString('Your health score is 1 point higher.', $message['text']);
        $this->assertStringContainsString('Start with Fire safety.', $message['html']);
        $this->assertStringContainsString('conv=' . $conv->id, $message['url']->out(false));
        // Next week there is nothing until it is written.
        $this->assertSame([], $n->find($n->default_settings(), $now + WEEKSECS));
    }
}
