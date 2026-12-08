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

namespace local_chronifycompliance\output;

use local_chronifycompliance\local\setup;

#[\PHPUnit\Framework\Attributes\CoversClass(kanonik_contact::class)]
/**
 * Need another framework? and Contact Kanonik.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\kanonik_contact
 */
final class kanonik_contact_test extends \advanced_testcase {
    /**
     * The card offers the frameworks Kanonik can map, fills the email from the site, and remembers the day it was
     * prepared. Nothing is sent.
     */
    public function test_export(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        setup::save_frameworks(['nistcsf2', 'ferpa']);
        $card = new kanonik_contact('frameworks', new \moodle_url('/local/chronifycompliance/frameworks.php'));
        $data = $card->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(['ISO/IEC 27001', 'SOC 2', 'HIPAA', 'WCAG 2.2'], array_column($data['chips'], 'name'));
        $this->assertSame('NIST CSF 2.0, FERPA', $data['form']['current']);
        $this->assertSame('hello@kanonik.ai', $data['form']['address']);
        $this->assertSame('', $data['asked']);
        $this->assertStringContainsString('contact=1', $data['contacturl']);

        kanonik_contact::record_asked(make_timestamp(2026, 12, 4, 12));
        $data = $card->export_for_template($PAGE->get_renderer('core'));
        $this->assertStringContainsString('Asked Kanonik on', $data['asked']);

        $html = $PAGE->get_renderer('core')->render($card);
        $this->assertStringContainsString('data-region="kanonik-card"', $html);
        $this->assertStringContainsString('<template id="lcc-kanonik-tpl-frameworks">', $html);
        $this->assertStringNotContainsString('Coming soon', $html);
    }
}
