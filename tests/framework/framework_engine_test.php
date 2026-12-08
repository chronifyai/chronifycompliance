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

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\local\setup;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(loader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(evaluator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(result_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(review_store::class)]
/**
 * Tests of the framework engine: loading, validation, evaluation against demo scenarios, stored results.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\framework\loader
 * @covers \local_chronifycompliance\framework\evaluator
 * @covers \local_chronifycompliance\framework\result_store
 * @covers \local_chronifycompliance\framework\review_store
 */
final class framework_engine_test extends \advanced_testcase {
    /**
     * Load the test framework only.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        loader::$paths = [$CFG->dirroot . '/local/chronifycompliance/tests/fixtures/frameworks'];
        loader::reset();
        check_registry::reset();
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
     * Only these checks run.
     *
     * @param string[] $ids
     */
    private function only_checks(array $ids): void {
        foreach (array_keys(check_registry::get_checks()) as $id) {
            set_config('enabled_' . $id, (int) in_array($id, $ids, true), 'local_chronifycompliance');
        }
        check_registry::reset();
    }

    /**
     * Fail or pass site scenarios.
     *
     * @param array $states Check id => true to pass, false to fail.
     */
    private function site(array $states): void {
        $scenarios = site_scenario::get_all();
        foreach ($states as $id => $pass) {
            $pass ? $scenarios[$id]->pass($this->getDataGenerator()) : $scenarios[$id]->fail($this->getDataGenerator());
        }
    }

    /**
     * The test framework loads with its groups and controls.
     */
    public function test_load(): void {
        $framework = loader::get('testfw');
        $this->assertNotNull($framework);
        $this->assertSame(['AC' => 'Access control', 'OP' => 'Operations'], $framework->groups);
        $this->assertSame(['AC-1', 'AC-2', 'AC-3', 'OP-1', 'OP-2'], array_keys($framework->controls));
        $this->assertTrue($framework->controls['AC-3']->is_outside());
        $this->assertSame(control::RULE_ANY, $framework->controls['AC-2']->rule);
        $this->assertSame('Kanonik', $framework->prepared['by']);
        $this->assertSame('https://example.com/testfw#ac-1', $framework->controls['AC-1']->clause);
        $this->assertSame(['AC-1'], $framework->changed_since('1'));
        $this->assertSame([], $framework->changed_since('2'));
        $this->assertSame(['passwordstrength', 'adminmfa', 'cronstale', 'nocriteria'], $framework->get_check_ids());
    }

    /**
     * The validator names each problem in plain words, and broken files are skipped.
     */
    public function test_validate(): void {
        global $CFG;
        $valid = json_decode(file_get_contents(
            $CFG->dirroot . '/local/chronifycompliance/tests/fixtures/frameworks/testfw.json'
        ), true);
        $checkids = array_keys(check_registry::get_checks());
        $this->assertSame([], loader::validate($valid, $checkids));

        $broken = $valid;
        $broken['schema'] = 'other';
        $broken['id'] = 'Bad Id';
        unset($broken['scope']);
        $broken['controls'][] = $broken['controls'][0];
        $broken['controls'][1]['checks'] = ['nosuchcheck'];
        $broken['controls'][2]['checks'] = ['cronstale'];
        $broken['controls'][3]['group'] = 'XX';
        $broken['controls'][4]['rule'] = 'most';
        $broken['controls'][] = ['id' => 'EMPTY', 'group' => 'AC', 'title' => 'Nothing linked', 'extra' => 1];
        $errors = loader::validate($broken, $checkids);
        foreach (
            [
            'schema must be', 'id must be', 'scope is required', 'Control AC-1 is listed twice',
            'Control AC-2 links to the check nosuchcheck', 'Control AC-3 has both checks and outside',
            'Control OP-1 belongs to a group that is not listed', 'Control OP-2: rule must be all or any',
            'Control EMPTY needs linked checks', 'Control EMPTY has unknown keys: extra',
            ] as $expected
        ) {
            $this->assertNotEmpty(array_filter($errors, fn($e) => str_contains($e, $expected)), $expected);
        }

        // A broken file in the folder is skipped with a developer message.
        $dir = make_request_directory();
        file_put_contents($dir . '/broken.json', json_encode($broken));
        file_put_contents($dir . '/other.json', json_encode($valid));
        file_put_contents($dir . '/notjson.json', '{');
        loader::$paths = [$dir];
        loader::reset();
        $this->assertSame([], loader::get_all());
        $this->assertDebuggingCalledCount(3);
    }

    /**
     * The review for this site: none, done for this revision, updated when a later revision changed controls. Each
     * review is logged as an event, and the evidence export names both who prepared and who reviewed the mapping.
     */
    public function test_review(): void {
        $framework = loader::get('testfw');
        $this->assertSame(review_store::NONE, review_store::state($framework)['state']);
        $this->assertStringContainsString('Not yet reviewed', evidence_export::review_line($framework));

        $sink = $this->redirectEvents();
        review_store::record($framework, (int) get_admin()->id, 'Dana Ruiz', 'Privacy lead', 'Grades stay with teachers.');
        $events = $sink->get_events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_chronifycompliance\event\framework_reviewed::class, $events[0]);
        $this->assertSame('testfw', $events[0]->other['framework']);

        $state = review_store::state($framework);
        $this->assertSame(review_store::DONE, $state['state']);
        $line = evidence_export::review_line($framework);
        $this->assertStringContainsString('Dana Ruiz, Privacy lead', $line);
        $this->assertStringContainsString('Grades stay with teachers.', $line);

        // A review of revision 1 is out of date once the file is at revision 2, which changed AC-1.
        global $DB;
        $DB->set_field(review_store::TABLE, 'revision', '1', []);
        $state = review_store::state($framework);
        $this->assertSame(review_store::UPDATED, $state['state']);
        $this->assertSame(['AC-1'], $state['changed']);
        $this->assertStringContainsString('updated to revision 2', evidence_export::review_line($framework));

        $this->expectException(\invalid_parameter_exception::class);
        review_store::record($framework, (int) get_admin()->id, '  ');
    }

    /**
     * Before any check runs, every linked control is Not checked; the outside control is Outside Moodle.
     */
    public function test_not_checked(): void {
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame([
            'AC-1' => evaluator::NOT_CHECKED, 'AC-2' => evaluator::NOT_CHECKED, 'AC-3' => evaluator::OUTSIDE,
            'OP-1' => evaluator::NOT_CHECKED, 'OP-2' => evaluator::NOT_CHECKED,
        ], array_map(fn($r) => $r['status'], $results));
        $this->assertSame('notrun', $results['AC-1']['checks']['adminmfa']['state']);
    }

    /**
     * Site scenarios: all, any and single check rules.
     */
    public function test_site_scenarios(): void {
        $this->only_checks(['passwordstrength', 'adminmfa', 'cronstale']);
        $this->site(['passwordstrength' => true, 'adminmfa' => false, 'cronstale' => true]);
        site_auditor::audit();
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame(evaluator::PARTLY, $results['AC-1']['status'], 'One of two checks passes');
        $this->assertSame(evaluator::MET, $results['AC-2']['status'], 'Rule any: one is enough');
        $this->assertSame(evaluator::MET, $results['OP-1']['status']);
        $this->assertSame('fail', $results['AC-1']['checks']['adminmfa']['state']);
        $this->assertSame(base_check::SEVERITY_CRITICAL, $results['AC-1']['checks']['adminmfa']['severity']);
        $this->assertSame(evaluator::NOT_CHECKED, $results['OP-2']['status'], 'No course was checked yet');

        $this->site(['passwordstrength' => false]);
        site_auditor::audit();
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame(evaluator::NOT_MET, $results['AC-1']['status']);
        $this->assertSame(evaluator::NOT_MET, $results['AC-2']['status']);

        $this->site(['passwordstrength' => true, 'adminmfa' => true]);
        site_auditor::audit();
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame(evaluator::MET, $results['AC-1']['status']);
    }

    /**
     * An ignored problem does not meet a control; a check turned off gives no evidence.
     */
    public function test_ignored_and_off(): void {
        $this->only_checks(['passwordstrength', 'adminmfa']);
        $this->site(['passwordstrength' => true, 'adminmfa' => false]);
        site_auditor::audit();
        foreach (finding_store::get_course_findings((int) SITEID) as $finding) {
            if ($finding->checkid === 'adminmfa') {
                finding_store::ignore((int) $finding->id, 'Accepted', (int) get_admin()->id);
            }
        }
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame('ignored', $results['AC-1']['checks']['adminmfa']['state']);
        $this->assertSame(evaluator::PARTLY, $results['AC-1']['status']);

        set_config('enabled_adminmfa', 0, 'local_chronifycompliance');
        check_registry::reset();
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame('off', $results['AC-1']['checks']['adminmfa']['state']);
        $this->assertSame(evaluator::MET, $results['AC-1']['status'], 'Judged on the checks that gave evidence');
    }

    /**
     * The shipped frameworks: backups off is a gap for NIST PR.DS-11 though only Info for the score, and grades shown to
     * everyone fail FERPA 99.12 through the personal data check.
     */
    public function test_gap_and_personal_data(): void {
        global $CFG;
        loader::$paths = null;
        loader::reset();
        $this->only_checks(['backupstatus', 'riskyroles', 'personaldata']);
        set_config('backup_auto_active', 0, 'backup');
        assign_capability('moodle/grade:viewall', CAP_ALLOW, $CFG->defaultuserroleid, \context_system::instance()->id, true);
        site_auditor::audit();

        $states = evaluator::get_check_states();
        $this->assertSame('fail', $states['backupstatus']['state'], 'Backups off is a gap');
        $this->assertSame(base_check::SEVERITY_INFO, $states['backupstatus']['severity'], 'Still Info for the score');
        $this->assertSame('pass', $states['riskyroles']['state'], 'Viewing grades is not a configuration risk');
        $this->assertSame('fail', $states['personaldata']['state']);

        $nist = evaluator::evaluate(loader::get('nistcsf2'), $states);
        $this->assertSame(evaluator::NOT_MET, $nist['PR.DS-11']['status']);
        $ferpa = evaluator::evaluate(loader::get('ferpa'), $states);
        $this->assertSame(evaluator::NOT_MET, $ferpa['99.12']['status']);

        // Backups on with no failures, and the capability removed: both controls are met.
        set_config('backup_auto_active', 1, 'backup');
        unassign_capability('moodle/grade:viewall', $CFG->defaultuserroleid, \context_system::instance()->id);
        site_auditor::audit();
        $states = evaluator::get_check_states();
        $this->assertSame(evaluator::MET, evaluator::evaluate(loader::get('nistcsf2'), $states)['PR.DS-11']['status']);
        $this->assertSame(evaluator::MET, evaluator::evaluate(loader::get('ferpa'), $states)['99.12']['status']);
    }

    /**
     * Course checks: a failing course fails the check across the site, and passes once fixed.
     */
    public function test_course_scenario(): void {
        $this->only_checks(['nocriteria']);
        $category = $this->getDataGenerator()->create_category();
        $course = (new \local_chronifycompliance\tests\demo\scenario\nocriteria())->create(
            $this->getDataGenerator(),
            (int) $category->id
        );
        course_auditor::audit((int) $course->id);
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame(evaluator::NOT_MET, $results['OP-2']['status']);
        $this->assertSame(1, $results['OP-2']['checks']['nocriteria']['courses']);

        $healthy = (new \local_chronifycompliance\tests\demo\scenario\healthy())->create(
            $this->getDataGenerator(),
            (int) $category->id
        );
        course_auditor::audit((int) $healthy->id);
        delete_course($course, false);
        $results = evaluator::evaluate(loader::get('testfw'));
        $this->assertSame(evaluator::MET, $results['OP-2']['status']);
    }

    /**
     * Results are stored per framework, replaced on each run, summarised, and cleaned up.
     */
    public function test_store(): void {
        $this->only_checks(['passwordstrength', 'adminmfa', 'cronstale']);
        $this->site(['passwordstrength' => true, 'adminmfa' => false, 'cronstale' => true]);
        setup::save_frameworks(['nistcsf2']);
        site_auditor::audit();
        $this->assertSame([], result_store::get('testfw'), 'Only chosen frameworks are evaluated');

        $this->assertSame(1, evaluator::evaluate_chosen(['testfw', 'nosuchframework'], 1000));
        $stored = result_store::get('testfw');
        $this->assertCount(5, $stored);
        $this->assertSame(evaluator::PARTLY, $stored['AC-1']['status']);
        $this->assertSame('fail', $stored['AC-1']['checks']['adminmfa']['state']);
        $this->assertSame('2', $stored['AC-1']['revision']);
        $summary = result_store::get_summary('testfw');
        $this->assertSame(1000, $summary['timeevaluated']);
        $this->assertSame(['notmet' => 0, 'partly' => 1, 'met' => 2, 'notchecked' => 1, 'outside' => 1], $summary['counts']);

        evaluator::evaluate_chosen(['testfw'], 2000);
        $this->assertCount(5, result_store::get('testfw'), 'Replaced, not added');

        $this->assertSame(5, result_store::delete_others(['nistcsf2']));
        $this->assertSame([], result_store::get('testfw'));
    }
}
