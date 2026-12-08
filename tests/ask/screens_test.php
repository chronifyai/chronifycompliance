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

namespace local_chronifycompliance\ask;

use local_chronifycompliance\output\ask_view;
use local_chronifycompliance\output\askwords_view;

#[\PHPUnit\Framework\Attributes\CoversClass(suggest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(recent::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(ask_view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(askwords_view::class)]
/**
 * Tests of Ask's screens: suggestions as you type, the answer, nothing fits, recent questions and Ask words.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ask\suggest
 * @covers \local_chronifycompliance\ask\recent
 * @covers \local_chronifycompliance\output\ask_view
 * @covers \local_chronifycompliance\output\askwords_view
 */
final class screens_test extends \advanced_testcase {
    /**
     * Suggestions as you type: a best match with its blanks, other questions and Help.
     */
    public function test_suggestions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $out = suggest::for('who is overdue');
        $this->assertFalse($out['nothing']);
        $this->assertNotNull($out['best']);
        $this->assertStringContainsString('ask.php', $out['best']['url']);
        $this->assertStringContainsString('pick=1', $out['best']['url']);
        $this->assertNotEmpty($out['items']);
        $kinds = array_column($out['items'], 'kind');
        $this->assertContains(get_string('ask:kind:help', 'local_chronifycompliance'), $kinds);

        // An open blank shows as a slot to choose.
        $match = matcher::match('how is a course doing', 1)['matches'][0];
        $this->assertStringContainsString('lcc-ask-slot', suggest::sentence($match));

        // Nothing typed, nothing suggested.
        $this->assertNull(suggest::for('')['best']);
    }

    /**
     * Recent questions keep the last five, newest first, without repeats.
     */
    public function test_recent(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $ids = array_keys(pool::questions());
        for ($i = 0; $i < 7; $i++) {
            recent::add('question ' . $i, $ids[$i]);
        }
        recent::add('question 6', $ids[6]);
        recent::add('not a question', 'nosuchquestion');
        $list = recent::get();
        $this->assertCount(recent::KEEP, $list);
        $this->assertSame('question 6', $list[0]['q']);
        $this->assertSame('question 2', $list[4]['q']);
    }

    /**
     * The Ask page answers the best match, or a chosen question, and says what it could not understand.
     */
    public function test_ask_view(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/ask.php');
        $output = $PAGE->get_renderer('core');

        $data = (new ask_view('is cron running'))->export_for_template($output);
        $this->assertTrue($data['isanswer']);
        $this->assertNotSame('', $data['lead']);
        $this->assertNotEmpty($data['askwordsurl']);
        $html = $output->render_from_template('local_chronifycompliance/ask_view', $data);
        $this->assertStringContainsString('data-region="ask-answer"', $html);

        $data = (new ask_view('who is overdue', 'teachaskword'))->export_for_template($output);
        $this->assertSame(get_string('ask:answer:teachaskword', 'local_chronifycompliance'), $data['lead']);
        $this->assertStringContainsString('askwords.php', $data['actions'][0]['url']);

        $data = (new ask_view('zebra quokka marmalade'))->export_for_template($output);
        $this->assertTrue($data['isnothing']);
        $this->assertTrue($data['hasunknown']);
        $html = $output->render_from_template('local_chronifycompliance/ask_view', $data);
        $this->assertStringContainsString('data-region="ask-nothing"', $html);
        $this->assertStringContainsString('quokka', $html);
    }

    /**
     * Ask words lists the site's words and the pairings learned, and forgets them.
     */
    public function test_askwords(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(askwords_view::url());
        $output = $PAGE->get_renderer('core');
        learned::set_word('residents', 'learners');
        $ids = array_keys(pool::questions());
        learned::learn('who is late', $ids[1]);
        learned::learn('scorm broken', $ids[0]);

        $data = (new askwords_view())->export_for_template($output);
        $this->assertTrue($data['haswords']);
        $this->assertSame('residents', $data['words'][0]['word']);
        $this->assertNotEmpty($data['meanings']);
        $this->assertTrue($data['haspairs']);
        $html = $output->render_from_template('local_chronifycompliance/askwords', $data);
        $this->assertStringContainsString('residents', $html);

        learned::forget();
        learned::delete_word('residents');
        $data = (new askwords_view())->export_for_template($output);
        $this->assertFalse($data['haswords']);
        $this->assertFalse($data['haspairs']);
    }
}
