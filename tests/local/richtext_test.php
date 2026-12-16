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

namespace local_chronifycompliance\local;

/**
 * Messages from the rich text editor are safe: hostile HTML is removed, links only go somewhere safe, and placeholder
 * values never become HTML.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\local\richtext
 */
final class richtext_test extends \advanced_testcase {
    /**
     * What must never come out of clean() or fill(), in any case.
     *
     * @param string $html
     * @param string $case
     */
    private function assert_harmless(string $html, string $case): void {
        $lower = strtolower(html_entity_decode($html, ENT_QUOTES | ENT_HTML5));
        foreach (
            ['<script', '<iframe', '<object', '<embed', '<svg', '<form', '<input', '<meta', '<style', '<img', '<base',
                'javascript:', 'vbscript:', 'data:', 'onerror', 'onload', 'onclick', 'onmouseover', 'style=', 'srcdoc',
                'expression('] as $bad
        ) {
            $this->assertStringNotContainsString($bad, $lower, $case . ': ' . $html);
        }
    }

    /**
     * Hostile HTML typed into the editor.
     *
     * @return array
     */
    public static function hostile_provider(): array {
        return [
            'script' => ['<p>Hi</p><script>alert(1)</script>'],
            'image onerror' => ['<img src=x onerror="alert(1)">'],
            'javascript link' => ['<a href="javascript:alert(1)">x</a>'],
            'javascript link in codes' => ['<a href="&#106;&#97;vascript:alert(1)">x</a>'],
            'javascript link mixed case and spaces' => ['<a href=" JaVa Script:alert(1)">x</a>'],
            'javascript link hex codes' => ['<a href="&#x6A;avascript&#x3A;alert(1)">x</a>'],
            'vbscript link' => ['<a href="vbscript:msgbox(1)">x</a>'],
            'data link' => ['<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>'],
            'iframe' => ['<iframe src="https://evil.example"></iframe>'],
            'iframe srcdoc' => ['<iframe srcdoc="<script>alert(1)</script>"></iframe>'],
            'svg with script' => ['<svg><script>alert(1)</script></svg>'],
            'svg onload' => ['<svg onload="alert(1)"></svg>'],
            'form' => ['<form action="https://evil.example"><input name="password"></form>'],
            'meta refresh' => ['<meta http-equiv="refresh" content="0;url=https://evil.example">'],
            'style attribute' => ['<p style="background:url(javascript:alert(1));width:expression(alert(1))">x</p>'],
            'style tag' => ['<style>body{display:none}</style><p>x</p>'],
            'event on paragraph' => ['<p onmouseover="alert(1)">x</p>'],
            'base tag' => ['<base href="https://evil.example/">'],
            'object' => ['<object data="https://evil.example/x.swf"></object>'],
            'broken nesting' => ['<p><a href="https://ok.example"><script>alert(1)</p></a>'],
            'comment' => ['<!--<script>alert(1)</script>--><p>x</p>'],
            'placeholder link with event' => ['<a href="{link}" onclick="alert(1)">See it</a>'],
        ];
    }

    /**
     * Each hostile case comes out harmless when cleaned, when filled and as plain text.
     *
     * @dataProvider hostile_provider
     * @param string $html
     */
    public function test_hostile_html_is_removed(string $html): void {
        $this->resetAfterTest();
        $clean = richtext::clean($html);
        $this->assert_harmless($clean, 'clean');
        $this->assert_harmless(richtext::fill($html, ['link' => 'https://www.example.com/local/x.php?id=1']), 'fill');
        $this->assert_harmless(richtext::to_text($clean), 'text');
    }

    public function test_formatting_stays(): void {
        $this->resetAfterTest();
        $html = '<h3>Hello</h3><p><strong>Bold</strong>, <em>italic</em> and <a href="https://moodle.org" target="_blank" '
            . 'class="x">a link</a>.</p><ul><li>One</li><li>Two</li></ul><p>Mail <a href="mailto:help@example.com">us</a></p>';
        $clean = richtext::clean($html);
        $this->assertStringContainsString('<h3>Hello</h3>', $clean);
        $this->assertStringContainsString('<strong>Bold</strong>', $clean);
        $this->assertStringContainsString('<a href="https://moodle.org">a link</a>', $clean);
        $this->assertStringContainsString('<ul><li>One</li><li>Two</li></ul>', $clean);
        $this->assertStringContainsString('href="mailto:help@example.com"', $clean);
        $this->assertStringNotContainsString('target=', $clean);
        $this->assertStringNotContainsString('class=', $clean);
    }

    public function test_placeholders_are_words_and_links_only_to_this_site(): void {
        $this->resetAfterTest();
        $html = richtext::clean('<p>Hi {firstname}, {course} needs you.</p><p><a href="{link}">See the problem</a> '
            . '<a href="{course}">course</a></p>');
        $this->assertSame(['firstname', 'course', 'link'], richtext::tokens($html));
        $hostile = '"><script>alert(1)</script><a href="javascript:alert(2)">';
        $out = richtext::fill($html, ['firstname' => '<b>Ana</b>', 'course' => $hostile,
            'link' => 'https://www.example.com/local/chronifycompliance/security.php']);
        // Nothing in the HTML itself: the hostile value is only shown as characters.
        foreach (['<script', '<b>', '<a href="javascript', '<a href="&quot;'] as $bad) {
            $this->assertStringNotContainsString($bad, $out);
        }
        // The values are words: their angle brackets are shown, not read as HTML.
        $this->assertStringContainsString('Hi &lt;b&gt;Ana&lt;/b&gt;,', $out);
        $this->assertStringContainsString('&lt;script&gt;', $out);
        $this->assertStringContainsString('<a href="https://www.example.com/local/chronifycompliance/security.php">See the '
            . 'problem</a>', $out);
        // A placeholder that is not an address never becomes a link's address.
        $this->assertStringNotContainsString('href="&quot;', $out);
        $this->assertSame(1, substr_count($out, '<a '));
        // An address that is not safe is not used.
        $out = richtext::fill($html, ['firstname' => 'Ana', 'course' => 'Fire safety', 'link' => 'javascript:alert(1)']);
        $this->assertSame(0, substr_count($out, '<a '));
        $this->assert_harmless($out, 'unsafe link value');
    }

    public function test_plain_text_and_subject(): void {
        $this->resetAfterTest();
        $html = richtext::from_plain("Hi {firstname},\n\nSee it: {link}\nThanks <team>");
        $this->assertSame('<p>Hi {firstname},</p><p>See it: <a href="{link}">{link}</a><br>Thanks &lt;team&gt;</p>', $html);
        $text = richtext::to_text(richtext::fill($html, ['firstname' => 'Ana', 'link' => 'https://www.example.com/x']));
        $this->assertStringContainsString('Hi Ana,', $text);
        $this->assertStringContainsString('https://www.example.com/x', $text);
        $this->assertSame('Problem Bcc: evil@example.com', richtext::subject("Problem\r\nBcc: evil@example.com"));
        $this->assertSame('A x B', richtext::subject("A <script>x</script> B"));
    }
}
