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

namespace local_chronifycompliance\notify;

use local_chronifycompliance\local\richtext;
use local_chronifycompliance\notify\sequences\sequence;

/**
 * Messages written in the rich text editor: notifications and nudge sequence steps.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(notification::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sequence::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(richtext::class)]
final class editor_test extends \advanced_testcase {
    /**
     * Every placeholder in each standard text is one the notification fills, so the chips and the warning agree with
     * what is sent, and the standard text opens in the editor without a warning.
     */
    public function test_standard_texts_use_known_placeholders(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = get_admin();
        foreach (registry::all() as $n) {
            $tokens = $n->tokens($user);
            $this->assertContains('link', $tokens, $n->get_id());
            $html = $n->editor_text(['text' => '']);
            $unknown = array_diff(richtext::tokens($html), $tokens);
            $this->assertSame([], array_values($unknown), $n->get_id());
        }
        foreach ([new sequences\duesoon(), new sequences\stuck(), new sequences\notstarted()] as $s) {
            $settings = registry::rule($s)->settings;
            foreach ($settings['steps'] as $step) {
                $unknown = array_diff(richtext::tokens($s->step_editor_text($step)), sequence::step_tokens($s->get_key()));
                $this->assertSame([], array_values($unknown), $s->get_id());
            }
        }
    }

    /**
     * A text written in the editor is filled for each person and stays safe: no script, no handlers, words from a
     * person's name never become markup, and a link goes only where a link placeholder points.
     */
    public function test_editor_text_composes_safely(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = get_admin();
        $user->firstname = '<b onmouseover=x()>Eve</b>';
        foreach (registry::all() as $n) {
            $item = $n->sample($user);
            $settings = ['text' => richtext::clean('<p>Hi <em>{firstname}</em>, <a href="{link}">open it</a>'
                . ' <a href="{firstname}">x</a></p><script>alert(1)</script>'), 'textformat' => 'html'];
            $words = $n->compose($item, $user, $settings);
            $this->assertNotNull($words['html'], $n->get_id());
            $this->assertStringContainsString('<em>&lt;b onmouseover=x()&gt;Eve&lt;/b&gt;</em>', $words['html'], $n->get_id());
            $this->assertStringNotContainsString('<script', $words['html']);
            $this->assertStringNotContainsString('<b ', $words['html']);
            $this->assertStringContainsString('href="' . s($item->url->out(false)) . '"', $words['html'], $n->get_id());
            $this->assertSame(1, substr_count($words['html'], '<a '), $n->get_id());
            $this->assertStringNotContainsString("\n", $words['subject']);
        }
    }

    /**
     * Texts saved before the editor still go out as written, and open in the editor as paragraphs.
     */
    public function test_old_plain_text(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = get_admin();
        $n = registry::get('overdue') ?? registry::all()[0];
        $item = $n->sample($user);
        $old = ['text' => "Hi {firstname},\n\nOpen {link} <today>."];
        $words = $n->compose($item, $user, $old);
        $this->assertStringContainsString('Hi ' . $user->firstname . ',', $words['text']);
        $html = $n->editor_text($old);
        $this->assertStringStartsWith('<p>Hi {firstname},</p>', $html);
        $this->assertStringContainsString('&lt;today&gt;', $html);
        $this->assertStringContainsString('<a href="{link}">{link}</a>', $html);
    }

    /**
     * A nudge step written in the editor composes as safe HTML.
     */
    public function test_sequence_step_html(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $user = get_admin();
        $s = new sequences\stuck();
        $settings = registry::rule($s)->settings;
        $step = array_values($settings['steps'])[0];
        $step['text'] = richtext::clean('<p onclick="x">Go to <a href="{link}">your course</a></p><iframe></iframe>');
        $step['textformat'] = 'html';
        $settings['steps'] = [$step];
        $item = $s->sample($user);
        $item->a['step'] = 1;
        $words = $s->compose($item, $user, $settings);
        $this->assertStringContainsString('<a href="' . s($item->url->out(false)) . '">your course</a>', $words['html']);
        $this->assertStringNotContainsString('onclick', $words['html']);
        $this->assertStringNotContainsString('iframe', $words['html']);
    }
}
