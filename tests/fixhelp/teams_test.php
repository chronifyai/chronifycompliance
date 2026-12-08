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

namespace local_chronifycompliance\fixhelp;

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\framework\evaluator;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\output\fix_help;
use local_chronifycompliance\output\frameworks_view;
use local_chronifycompliance\tests\demo\seeder;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(expert::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(fix_help::class)]
/**
 * Two expert teams: ChronifyAI Experts for every check, Kanonik Experts for framework controls that are not met.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\fixhelp\expert
 * @covers \local_chronifycompliance\output\fix_help
 */
final class teams_test extends \advanced_testcase {
    /**
     * Fail site scenarios with only these site checks on, and audit.
     *
     * @param string[] $ids
     * @return finding[] Open site findings by check id.
     */
    private function site(array $ids): array {
        foreach (site_scenario::get_all() as $id => $scenario) {
            set_config('enabled_' . $id, (int) in_array($id, $ids, true), 'local_chronifycompliance');
        }
        check_registry::reset();
        foreach ($ids as $id) {
            site_scenario::get_all()[$id]->fail($this->getDataGenerator());
        }
        site_auditor::audit();
        $byid = [];
        foreach (finding_store::get_course_findings((int) SITEID) as $finding) {
            $byid[$finding->checkid] = $finding;
        }
        return $byid;
    }

    /**
     * Every check goes to ChronifyAI Experts; Kanonik Experts keep framework gaps.
     */
    public function test_team_for_check(): void {
        $this->resetAfterTest();
        foreach (['adminmfa', 'cronstale', 'nocriteria', 'scormnostatus', 'pluginvulnerable', 'unknown'] as $id) {
            $this->assertSame(expert::TEAM_CHRONIFY, expert::team_for_check($id), $id);
        }
        $this->assertSame([], expert::checkids(expert::TEAM_KANONIK));
        $this->assertEqualsCanonicalizing(array_keys(check_registry::get_checks()), expert::checkids(expert::TEAM_CHRONIFY));
        $this->assertSame('Kanonik Experts', expert::name('kanonik'));
        $this->assertSame('hello@kanonik.ai', expert::address('kanonik'));
        $this->assertSame('hello@chronifyai.com', expert::address('nonsense'), 'Unknown teams fall back');
    }

    /**
     * A security problem writes to ChronifyAI Experts with the other open site problems; requests record the team and
     * the badge names it.
     */
    public function test_security_problem(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $findings = $this->site(['exposedfiles', 'inactiveadmins', 'completiontasks']);
        $data = fix_help::export($findings['exposedfiles'], 'expert');
        $this->assertSame('chronify', $data['team']);
        $this->assertStringContainsString('ChronifyAI Experts <hello@chronifyai.com>', $data['emailto']);
        $this->assertSame('Ask ChronifyAI Experts to fix this', $data['title']);
        $this->assertFalse($data['onlyteam']);
        $ids = array_column($data['problems'], 'id');
        $this->assertSame((int) $findings['exposedfiles']->id, $ids[0]);
        $this->assertContains((int) $findings['completiontasks']->id, $ids, 'Site checks are offered too');

        $choose = fix_help::export($findings['exposedfiles'], 'choose');
        $this->assertSame('ChronifyAI Experts', $choose['expertname']);
        $this->assertStringContainsString('Kanonik Experts', $choose['teamsnote']);

        expert::record([$findings['exposedfiles']], (int) get_admin()->id);
        $label = expert::get_asked_label((int) $findings['exposedfiles']->id, (int) SITEID);
        $this->assertStringStartsWith('ChronifyAI Experts asked ', $label);
    }

    /**
     * Fix all criticals has one email per section, both to ChronifyAI Experts, each with only its section's problems.
     */
    public function test_criticals(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $site = $this->site(['exposedfiles']);
        $courseid = seeder::seed(['nocriteria'])['nocriteria'];
        course_auditor::audit($courseid, true);
        $securitypacks = \local_chronifycompliance\local\sections::PACKS['security'];
        $completionpacks = \local_chronifycompliance\local\sections::PACKS['completion'];
        $this->assertGreaterThan(0, fix_help::count_criticals($securitypacks));
        $this->assertGreaterThan(0, fix_help::count_criticals($completionpacks));
        $this->assertSame(fix_help::count_criticals(), fix_help::count_criticals($securitypacks)
            + fix_help::count_criticals($completionpacks));

        $security = fix_help::export($site['exposedfiles'], 'expert', ['scope' => 'criticals', 'section' => 'security']);
        $this->assertContains((int) $site['exposedfiles']->id, array_column($security['problems'], 'id'));
        $this->assertCount(fix_help::count_criticals($securitypacks), $security['problems']);
        $this->assertStringContainsString('hello@chronifyai.com', $security['emailto']);
        $this->assertStringContainsString('Completion dashboard', $security['otherteam']);
        $this->assertStringContainsString('critical security and site problems', $security['subject']);

        $first = fix_help::get_criticals(1, $completionpacks)[0];
        $completion = fix_help::export($first, 'expert', ['scope' => 'criticals', 'section' => 'completion']);
        $this->assertStringContainsString('hello@chronifyai.com', $completion['emailto']);
        foreach ($completion['problems'] as $problem) {
            $this->assertNotSame((int) $site['exposedfiles']->id, $problem['id']);
        }
        $this->assertStringContainsString('critical completion problems', $completion['subject']);
    }

    /**
     * A framework control that is not met asks Kanonik Experts, naming the framework, the control and its problems.
     */
    public function test_control(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $site = $this->site(['debugdisplay']);
        evaluator::evaluate_chosen(['nistcsf2']);
        $gap = null;
        foreach (\local_chronifycompliance\framework\loader::get('nistcsf2')->controls as $control) {
            if (in_array('debugdisplay', $control->checks, true)) {
                $gap = frameworks_view::get_gap('nistcsf2', $control->id);
                if ($gap) {
                    break;
                }
            }
        }
        $this->assertNotNull($gap, 'A control with debug display behind it is not met');
        $this->assertSame([(int) $site['debugdisplay']->id], array_map(fn($f) => (int) $f->id, $gap['findings']));
        $this->assertNull(frameworks_view::get_gap('nistcsf2', 'NOPE'));
        $this->assertNull(frameworks_view::get_gap('nope', $gap['control']->id));

        $data = fix_help::export($site['debugdisplay'], 'expert', ['scope' => 'control', 'framework' => 'nistcsf2',
            'control' => $gap['control']->id]);
        $this->assertSame('kanonik', $data['team']);
        $this->assertStringContainsString('NIST CSF 2.0', $data['emailintro']);
        $this->assertStringContainsString($gap['control']->id, $data['emailintro']);
        $this->assertStringContainsString($gap['control']->id, $data['subject']);
        $this->assertStringEndsWith('found by Chronify.Compliance:', $data['hello']);

        $PAGE->set_url('/local/chronifycompliance/frameworks.php');
        $view = (new frameworks_view('nistcsf2'))->export_for_template($PAGE->get_renderer('core'));
        $rows = array_values(array_filter($view['rows'], fn($r) => $r['id'] === $gap['control']->id));
        $this->assertSame('control', $rows[0]['expert']['scope']);
        $this->assertSame((int) $site['debugdisplay']->id, $rows[0]['expert']['findingid']);
        $met = array_values(array_filter($view['rows'], fn($r) => $r['status'] === evaluator::MET));
        foreach ($met as $row) {
            $this->assertNull($row['expert'], 'Met controls have nothing to ask');
        }
        $html = $PAGE->get_renderer('core')->render_from_template('local_chronifycompliance/frameworks_view', $view);
        $this->assertStringContainsString('data-scope="control"', $html);
    }
}
