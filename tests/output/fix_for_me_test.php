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
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(finding_exporter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(main_dashboard::class)]
/**
 * Fix it for me and Fix all criticals: in the right places, opening the panel for the right findings.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\finding_exporter
 * @covers \local_chronifycompliance\output\main_dashboard
 */
final class fix_for_me_test extends \advanced_testcase {
    /**
     * Fail site scenarios with only these checks on, and audit.
     *
     * @param string[] $ids
     */
    private function site(array $ids): void {
        foreach (array_keys(check_registry::get_checks()) as $id) {
            set_config('enabled_' . $id, (int) in_array($id, $ids, true), 'local_chronifycompliance');
        }
        check_registry::reset();
        foreach ($ids as $id) {
            site_scenario::get_all()[$id]->fail($this->getDataGenerator());
        }
        site_auditor::audit();
    }

    /**
     * Fix it for me is the main action of SCORM package problems and of problems with nothing else to do; problems
     * whose main action opens a setting offer it in the menu.
     */
    public function test_main_action(): void {
        $this->resetAfterTest();
        $base = ['id' => 7, 'guidedurl' => null, 'canfix' => false, 'fixlogid' => null, 'canreopen' => false,
            'scormurl' => null, 'editurl' => null, 'status' => finding::STATUS_OPEN];
        $item = finding_exporter::add_main_action($base);
        $this->assertSame(7, $item['fixforme']['findingid']);
        $this->assertFalse($item['mainsetup']);
        $this->assertNull($item['menufixforme']);

        $scorm = finding_exporter::add_main_action(['scormurl' => '/scorm', 'editurl' => '/x'] + $base);
        $this->assertNotNull($scorm['fixforme'], 'SCORM package problem');
        $this->assertTrue($scorm['menuscorm'], 'The SCORM analysis moves to the menu');
        $this->assertTrue($scorm['menuedit']);

        $setup = finding_exporter::add_main_action(['editurl' => '/x'] + $base);
        $this->assertTrue($setup['mainsetup']);
        $this->assertNull($setup['fixforme']);
        $this->assertSame(7, $setup['menufixforme']['findingid'], 'In the menu');

        $this->assertNull(finding_exporter::add_main_action(['canfix' => true] + $base)['fixforme'], 'Preview fix');
        $ignored = finding_exporter::add_main_action(['status' => finding::STATUS_IGNORED, 'editurl' => '/x'] + $base);
        $this->assertNull($ignored['fixforme']);
        $this->assertNull($ignored['menufixforme']);
    }

    /**
     * The card's Fix it for me button opens the panel for its finding.
     */
    public function test_card(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->site(['inactiveadmins']);
        $finding = array_values(finding_store::get_course_findings((int) SITEID))[0];
        $card = finding_exporter::export($finding, null, ['canfix' => true, 'canignore' => true]);
        $card = finding_exporter::add_main_action(['editurl' => null] + $card);
        $this->assertNotNull($card['fixforme']);
        $html = $PAGE->get_renderer('core')->render_from_template('local_chronifycompliance/finding', $card);
        $this->assertStringContainsString('data-action="cc-fixforme" data-findingid="' . $finding->id . '"', $html);
        $this->assertStringContainsString('aria-haspopup="dialog"', $html);
        $this->assertStringNotContainsString('disabled', $html);
    }

    /**
     * Each section's dashboard offers Fix all criticals for its team when there is a critical problem, the Overview
     * none, and Fix it for me goes on actions with nothing else to do.
     */
    public function test_dashboard(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/chronifycompliance/index.php'));
        $this->site(['inactiveadmins']);
        $security = \local_chronifycompliance\local\sections::SECURITY;
        $data = (new main_dashboard($security))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame([], $data['fixallcriticals'], 'No critical problem');
        $this->assertFalse($data['hasfixallcriticals']);
        $action = array_values(array_filter($data['actions'], fn($a) => $a['checkid'] === 'inactiveadmins'))[0];
        $this->assertFalse($action['hasmain']);
        $this->assertNotNull($action['fixforme']);

        $this->site(['inactiveadmins', 'exposedfiles']);
        $this->assertSame([], (new main_dashboard())->export_for_template($PAGE->get_renderer('core'))['fixallcriticals']);
        $data = (new main_dashboard($security))->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(1, $data['fixallcriticals'], 'The section team has a button');
        $button = $data['fixallcriticals'][0];
        $this->assertStringContainsString('security critical', $button['label']);
        $this->assertSame('expert', $button['view']);
        $this->assertSame('criticals', $button['scope']);
        $this->assertSame('chronify', $button['team']);

        // A course without completion conditions adds the completion button, first.
        set_config('enabled_nocriteria', 1, 'local_chronifycompliance');
        check_registry::reset();
        $courseid = \local_chronifycompliance\tests\demo\seeder::seed(['nocriteria'])['nocriteria'];
        \local_chronifycompliance\check\course_auditor::audit($courseid, true);
        $completion = \local_chronifycompliance\local\sections::COMPLETION;
        $data = (new main_dashboard($completion))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(['chronify'], array_column($data['fixallcriticals'], 'team'));
        $data = (new main_dashboard($security))->export_for_template($PAGE->get_renderer('core'));
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('local_chronifycompliance/fix_for_me', $data['fixallcriticals'][0]);
        $this->assertStringContainsString('data-scope="criticals" data-team="chronify" data-section="security"', $html);
    }
}
