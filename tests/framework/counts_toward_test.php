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

namespace local_chronifycompliance\framework;

use local_chronifycompliance\local\setup;

#[\PHPUnit\Framework\Attributes\CoversClass(counts_toward::class)]
/**
 * Which framework controls a check counts toward.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\framework\counts_toward
 */
final class counts_toward_test extends \advanced_testcase {
    /**
     * The chosen frameworks decide what a finding shows; Help can ask for every shipped framework.
     */
    public function test_for_check(): void {
        $this->resetAfterTest();
        counts_toward::reset();
        setup::save_frameworks(['ferpa']);
        $controls = counts_toward::for_check('personaldata');
        $this->assertSame(['FERPA 99.12', 'FERPA 99.31(a)(1)'], array_column($controls, 'label'));
        $this->assertStringContainsString('fw=ferpa', $controls[0]['url']);
        $this->assertStringEndsWith('#control-99-12', $controls[0]['url']);
        $this->assertSame('', counts_toward::line('nocriteria'));

        $all = counts_toward::line('personaldata', ['ferpa', 'gdpr', 'nistcsf2']);
        $this->assertSame('FERPA 99.12, FERPA 99.31(a)(1), GDPR Art. 5(1)(f), GDPR Art. 32, NIST CSF 2.0 PR.AA-05', $all);
        $this->assertSame('control-art-5-1-f', counts_toward::anchor('Art. 5(1)(f)'));
    }
}
