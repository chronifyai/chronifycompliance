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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\local\setup;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(evidence_export::class)]
/**
 * Tests of the evidence export.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\framework\evidence_export
 */
final class evidence_export_test extends \advanced_testcase {
    /**
     * A site with a failing password policy, NIST chosen.
     *
     * @return evidence_export
     */
    private function export(): evidence_export {
        $this->resetAfterTest();
        $this->setAdminUser();
        setup::save_frameworks(['nistcsf2']);
        foreach (array_keys(check_registry::get_checks()) as $id) {
            set_config('enabled_' . $id, (int) in_array($id, ['passwordstrength', 'adminmfa'], true), 'local_chronifycompliance');
        }
        check_registry::reset();
        site_scenario::get_all()['passwordstrength']->fail($this->getDataGenerator());
        site_scenario::get_all()['adminmfa']->pass($this->getDataGenerator());
        site_auditor::audit();
        return new evidence_export(loader::get('nistcsf2'), make_timestamp(2026, 12, 1, 9));
    }

    /**
     * The CSV loads as one table: a header row and one row per control.
     */
    public function test_csv(): void {
        $csv = $this->export()->get_csv();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'BOM so spreadsheets read UTF-8');
        $lines = array_map('str_getcsv', array_filter(explode("\n", substr($csv, 3)), fn($l) => $l !== ''));
        $this->assertSame(evidence_export::COLUMNS, $lines[0]);
        $this->assertCount(107, $lines, 'Header and 106 controls');
        $rows = array_column(
            array_map(fn($l) => array_combine(evidence_export::COLUMNS, $l), array_slice($lines, 1)),
            null,
            'control'
        );
        $this->assertSame('Partly met', $rows['PR.AA-03']['status']);
        $this->assertStringContainsString(
            get_string('check:passwordstrength:name', 'local_chronifycompliance') . ': problem found',
            $rows['PR.AA-03']['evidence']
        );
        $this->assertSame('Outside Moodle', $rows['GV.OC-01']['status']);
        $this->assertNotEmpty($rows['GV.OC-01']['outside']);
        $this->assertSame('2', $rows['PR.AA-03']['revision']);
    }

    /**
     * The PDF is a PDF, and the facts name the site, framework and scope.
     */
    public function test_pdf(): void {
        $export = $this->export();
        $this->assertStringStartsWith('%PDF', $export->get_pdf());
        $facts = $export->get_facts();
        $this->assertSame('NIST CSF 2.0 2.0', $facts[get_string('export:framework', 'local_chronifycompliance')]);
        $this->assertStringContainsString(
            'not a statement',
            $facts[get_string('export:scope', 'local_chronifycompliance')]
        );
        $this->assertSame('evidence-nistcsf2-2026-12-01', $export->get_filename());
    }
}
