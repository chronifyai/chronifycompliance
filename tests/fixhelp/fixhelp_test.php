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

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\output\fix_help;
use local_chronifycompliance\tests\demo\seeder;

#[\PHPUnit\Framework\Attributes\CoversClass(guide_builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guide::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(expert::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(recheck::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(fix_help::class)]
/**
 * Fix it for me: guided fix steps, progress, Check again, and the requests to the experts.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\fixhelp\guide_builder
 * @covers \local_chronifycompliance\fixhelp\guide
 * @covers \local_chronifycompliance\fixhelp\step
 * @covers \local_chronifycompliance\fixhelp\progress
 * @covers \local_chronifycompliance\fixhelp\expert
 * @covers \local_chronifycompliance\fixhelp\recheck
 * @covers \local_chronifycompliance\output\fix_help
 */
final class fixhelp_test extends \advanced_testcase {
    /**
     * Seed a demo course, audit it, and return the open findings of one check.
     *
     * @param string $scenario
     * @param string $checkid
     * @return finding[]
     */
    private function findings(string $scenario, string $checkid): array {
        $courseid = seeder::seed([$scenario])[$scenario];
        course_auditor::audit($courseid, true);
        return array_values(array_filter(
            finding_store::get_course_findings($courseid),
            fn(finding $f) => $f->checkid === $checkid
        ));
    }

    /**
     * A SCORM package that sends no status gets the republish steps, with the values to set and Check again last.
     */
    public function test_package_guide(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $finding = $this->findings('scormnostatus', 'scormnostatus')[0];
        $guide = guide_builder::build($finding);
        $ids = array_map(fn(step $s) => $s->id, $guide->get_steps());
        $this->assertSame(['download', 'author', 'upload', 'check'], $ids);
        $this->assertSame([step::WHO_ADMIN, step::WHO_AUTHOR], $guide->get_who());
        $data = $guide->export(['download']);
        $this->assertTrue($data['steps'][0]['done']);
        $this->assertTrue($data['steps'][1]['current']);
        $this->assertFalse($data['steps'][3]['tick'], 'Check again is done with the button');
        $label = get_string('fixhelp:value:reportstatus', 'local_chronifycompliance');
        $this->assertSame($label, $data['steps'][1]['values'][0]['label']);
        $this->assertStringContainsString('/course/modedit.php', $data['steps'][2]['url']);
        $this->assertSame(33, $data['percent'], 'One of three steps with a Done box');
    }

    /**
     * Any other check gets what to change, the page to change it on, and Check again; cron gets a command to copy.
     */
    public function test_general_and_cron_guides(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        $finding = $this->findings('nocriteria', 'nocriteria')[0];
        $data = guide_builder::build($finding)->export([]);
        $this->assertSame(['change', 'check'], array_column($data['steps'], 'id'));
        $this->assertStringContainsString('/course/completion.php', $data['steps'][0]['url']);

        $cron = guide_builder::build(new finding('cronstale', (int) SITEID, 3, 'check:cronstale:name'));
        $data = $cron->export([]);
        $this->assertSame(step::WHO_IT, $data['steps'][0]['whokey']);
        $this->assertStringContainsString($CFG->dirroot . '/admin/cli/cron.php', $data['steps'][0]['copy']);
    }

    /**
     * Tool names and reporting modes read the way the tools show them.
     */
    public function test_names(): void {
        $this->assertSame('Storyline 360 3.90.0.0', guide_builder::tool_name('Articulate Storyline', 'Storyline 360 3.90.0.0'));
        $this->assertSame('Adobe Captivate 12', guide_builder::tool_name('Adobe Captivate', '12'));
        $this->assertSame('iSpring Suite', guide_builder::tool_name('iSpring Suite', ''));
        $this->assertSame('Passed / Incomplete', guide_builder::format_mode('passed-incomplete'));
    }

    /**
     * Ticked steps are kept per administrator and finding, and only the latest guides are kept.
     */
    public function test_progress(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        progress::set(5, ['download', 'download', 'author', '']);
        $this->assertSame(['download', 'author'], progress::get(5));
        $this->assertSame([], progress::get(6));
        for ($i = 100; $i < 100 + progress::KEEP + 5; $i++) {
            progress::set($i, ['a']);
        }
        $this->assertCount(progress::KEEP, progress::all());
        $this->assertSame([], progress::get(5), 'The oldest guide is dropped');
        progress::set(100 + progress::KEEP + 4, []);
        $this->assertSame([], progress::get(100 + progress::KEEP + 4));
    }

    /**
     * Check again says the problem is gone once the check no longer finds it, and still there before.
     */
    public function test_recheck(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $finding = $this->findings('nocriteria', 'nocriteria')[0];
        $this->assertSame(recheck::OPEN, recheck::run($finding)['state']);
        // Turning completion off makes the check pass.
        $DB->set_field('course', 'enablecompletion', 0, ['id' => $finding->courseid]);
        rebuild_course_cache($finding->courseid, true);
        $this->assertSame(recheck::FIXED, recheck::run($finding)['state']);
        $this->assertNotSame(finding::STATUS_OPEN, finding_store::get((int) $finding->id)->status);

        site_auditor::audit(true);
        $site = array_values(finding_store::get_course_findings((int) SITEID));
        if ($site) {
            $this->assertContains(recheck::run($site[0])['state'], [recheck::OPEN, recheck::FIXED]);
        }
    }

    /**
     * Requests are recorded per finding, show as Expert asked, and are cleaned up with their findings.
     */
    public function test_expert_requests(): void {
        global $DB;
        $this->resetAfterTest();
        $admin = get_admin();
        $this->setAdminUser();
        $finding = $this->findings('nocriteria', 'nocriteria')[0];
        $this->assertNull(expert::get_asked_label((int) $finding->id, $finding->courseid));
        expert::record([$finding], (int) $admin->id, 1000);
        expert::record([$finding], (int) $admin->id, 2000);
        $this->assertSame([(int) $finding->id => 2000], expert::get_asked([(int) $finding->id]));
        $this->assertStringStartsWith('ChronifyAI Experts asked ', expert::get_asked_label((int) $finding->id, $finding->courseid));
        expert::record([$finding], (int) $admin->id, 1500, expert::TEAM_KANONIK);
        $this->assertStringStartsWith(
            'ChronifyAI Experts asked ',
            expert::get_asked_label((int) $finding->id, $finding->courseid),
            'The last request decides'
        );
        $this->assertSame(0, expert::cleanup(2000 + DAYSECS));
        $this->assertSame(3, expert::cleanup(2000 + 400 * DAYSECS), 'Older than a year');

        expert::record([$finding], (int) $admin->id);
        $DB->delete_records('local_chronifycompliance_finding', ['id' => $finding->id]);
        $this->assertSame(1, expert::cleanup(), 'The finding is gone');
    }

    /**
     * The panel's views render, the email names the experts and says nothing about the plugin version.
     */
    public function test_panel_views(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/course.php');
        $PAGE->set_context(\context_system::instance());
        $output = $PAGE->get_renderer('core');
        $finding = $this->findings('scormnostatus', 'scormnostatus')[0];
        foreach (fix_help::VIEWS as $view) {
            $data = fix_help::export($finding, $view, ['state' => recheck::FIXED, 'others' => 2]);
            $this->assertTrue($data['view' . $view]);
            $html = $output->render_from_template('local_chronifycompliance/fix_help', $data);
            $this->assertStringContainsString('data-region="fh-footer"', $html, $view);
            $this->assertStringNotContainsString('[[', $html, $view);
        }
        $data = fix_help::export($finding, 'expert');
        $this->assertSame((int) $finding->id, $data['problems'][0]['id']);
        $this->assertTrue($data['problems'][0]['checked']);
        $this->assertStringContainsString('ChronifyAI Experts <hello@chronifyai.com>', $data['emailto']);
        $hello = get_string('fixhelp:email:hello', 'local_chronifycompliance');
        $this->assertStringEndsWith('found by Chronify.Compliance:', $hello);
        $this->assertTrue(fix_help::export($finding, 'unknown')['viewchoose'], 'Unknown views show the choice');
    }
}
