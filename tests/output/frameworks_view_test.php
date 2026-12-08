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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\framework\loader;
use local_chronifycompliance\local\setup;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(frameworks_view::class)]
/**
 * Tests of the Frameworks view.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\frameworks_view
 */
final class frameworks_view_test extends \advanced_testcase {
    /**
     * Template data.
     *
     * @param string $fw
     * @param string $sort
     * @return array
     */
    private function export(string $fw = '', string $sort = 'status'): array {
        global $PAGE;
        return (new frameworks_view($fw, $sort))->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * Use the test framework next to the shipped ones.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        loader::$paths = [$CFG->dirroot . '/local/chronifycompliance/data/frameworks'];
        loader::reset();
    }

    /**
     * Back to the shipped frameworks.
     */
    protected function tearDown(): void {
        loader::$paths = null;
        loader::reset();
        parent::tearDown();
    }

    /**
     * Without chosen frameworks the view invites to choose them.
     */
    public function test_none_chosen(): void {
        set_config('frameworks', ',', 'local_chronifycompliance');
        $data = $this->export();
        $this->assertFalse($data['hasframeworks']);
        $this->assertStringContainsString('setup.php?step=2&return=frameworks', $data['chooseurl']);
    }

    /**
     * One tab per chosen framework; Not met first; controls outside Moodle left out; evidence links to the Security view.
     */
    public function test_view(): void {
        setup::save_frameworks(['nistcsf2', 'gdpr']);
        foreach (array_keys(check_registry::get_checks()) as $id) {
            set_config(
                'enabled_' . $id,
                (int) in_array($id, ['passwordstrength', 'adminmfa', 'logging'], true),
                'local_chronifycompliance'
            );
        }
        check_registry::reset();
        $scenarios = site_scenario::get_all();
        $scenarios['passwordstrength']->fail($this->getDataGenerator());
        $scenarios['adminmfa']->pass($this->getDataGenerator());
        $scenarios['logging']->pass($this->getDataGenerator());
        site_auditor::audit();

        $data = $this->export();
        $this->assertSame(['NIST CSF 2.0', 'GDPR'], array_column($data['tabs'], 'name'));
        $this->assertTrue($data['tabs'][0]['active']);
        $this->assertSame('nistcsf2', $data['frameworkid']);
        $this->assertNotEmpty($data['scope']);

        $statuses = array_column($data['rows'], 'status', 'id');
        $this->assertSame('partly', $statuses['PR.AA-03'], 'Password policy fails, MFA passes');
        $this->assertSame('met', $statuses['PR.PS-04']);
        $this->assertSame('notchecked', $statuses['PR.DS-11'], 'Backup check is off');
        $this->assertSame('partly', $data['rows'][0]['status'], 'Worst status first (nothing is Not met here)');
        $this->assertCount(16, $data['rows'], 'The 16 Moodle controls; the 90 outside Moodle are left out');
        $this->assertArrayNotHasKey('GV.OC-01', $statuses);
        $this->assertStringNotContainsString('outside', $data['summary']);
        $this->assertNotContains('outside', array_column($data['bar'], 'key'));
        $this->assertStringContainsString('1 met', $data['summary']);
        $this->assertStringContainsString('not checked yet', $data['summary']);

        $row = array_values(array_filter($data['rows'], fn($r) => $r['id'] === 'PR.AA-03'))[0];
        $evidence = array_column($row['evidence'], null, 'name');
        $password = $evidence[get_string('check:passwordstrength:name', 'local_chronifycompliance')];
        $this->assertTrue($password['problem']);
        $this->assertStringContainsString('security.php?group=access', $password['url']);

        $bycontrol = $this->export('nistcsf2', 'control');
        $this->assertSame('ID.AM-08', $bycontrol['rows'][0]['id'], 'Framework order');

        $gdpr = $this->export('gdpr');
        $this->assertSame('gdpr', $gdpr['frameworkid']);
        $this->assertTrue($gdpr['tabs'][1]['active']);

        $other = $this->export('ferpa');
        $this->assertSame('nistcsf2', $other['frameworkid'], 'A framework that is not chosen falls back to the first');
    }
}
