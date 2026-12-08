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

namespace local_chronifycompliance\plugins;

use local_chronifycompliance\output\upgrade_view;

#[\PHPUnit\Framework\Attributes\CoversClass(upgrade::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(upgrade_view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\output\plugins_overview::class)]
/**
 * Tests of upgrade readiness.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\plugins\upgrade
 * @covers \local_chronifycompliance\output\upgrade_view
 * @covers \local_chronifycompliance\output\plugins_overview
 */
final class upgrade_test extends \advanced_testcase {
    /** @var array A server that needs nothing. */
    private const SERVER = ['php' => '8.4.1', 'dbfamily' => 'postgres', 'dbversion' => '17.2', 'inputvars' => 5000,
        'sodium' => true];

    /**
     * Five add-ons, one of each verdict for 5.3.
     */
    private function plugins(): void {
        installed::set_demo([
            ['component' => 'mod_ready', 'name' => 'Ready one', 'supported' => [405, 503]],
            ['component' => 'mod_update', 'name' => 'Update one', 'supported' => [405, 405],
                'newer' => ['version' => 2026110200, 'release' => '2.0', 'released' => null, 'url' => '']],
            ['component' => 'block_dedication', 'name' => 'Course dedication', 'supported' => [400, 404]],
            ['component' => 'local_custom', 'name' => 'Custom one'],
            ['component' => 'mod_waiting', 'name' => 'Waiting one', 'supported' => [405, 503],
                'status' => \core_plugin_manager::PLUGIN_STATUS_UPGRADE],
        ]);
    }

    /**
     * Verdicts, server items, steps and whether the plan blocks.
     */
    public function test_plan(): void {
        $this->resetAfterTest();
        if (installed::current_branch() >= 503) {
            $this->assertSame([], upgrade::targets());
            return;
        }
        $this->plugins();
        $this->assertContains(503, upgrade::targets());
        $plan = upgrade::plan(503, self::SERVER);
        $verdicts = array_map(fn($p) => $p->verdict, $plan->plugins);
        $this->assertSame([
            'block_dedication' => upgrade::NORELEASE, 'mod_waiting' => upgrade::WAITING, 'mod_update' => upgrade::UPDATE,
            'local_custom' => upgrade::UNDECLARED, 'mod_ready' => upgrade::READY,
        ], $verdicts);
        $this->assertSame(1, $plan->ready);
        $this->assertSame(5, $plan->total);
        $this->assertTrue($plan->blocking);
        $keys = array_column($plan->steps, 'key');
        $this->assertSame([upgrade::WAITING, upgrade::UPDATE, upgrade::NORELEASE, upgrade::UNDECLARED], array_slice($keys, 0, 4));
        $this->assertSame(installed::current_branch() < 501, in_array('folder', $keys, true));

        $old = ['php' => '8.1.30', 'dbversion' => '15.6', 'inputvars' => 1000, 'sodium' => false] + self::SERVER;
        $server = array_column(upgrade::server(503, $old), null, 'key');
        $this->assertFalse($server['php']['ok']);
        $this->assertFalse($server['postgres']['ok']);
        $this->assertFalse($server['inputvars']['ok']);
        $this->assertFalse($server['sodium']['ok']);
        $this->assertTrue(array_column(upgrade::server(500, $old), null, 'key')['postgres']['ok'], '5.0 needs PostgreSQL 14');
        $this->assertStringStartsWith('server:', upgrade::plan(503, $old)->steps[0]['key']);

        installed::set_demo([['component' => 'mod_ready', 'name' => 'Ready one', 'supported' => [405, 503]]]);
        $plan = upgrade::plan(503, self::SERVER);
        $this->assertFalse($plan->blocking);
    }

    /**
     * The page: heading, steps with their words, filters, server rows and the downloads.
     */
    public function test_view(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        if (installed::current_branch() >= 503) {
            $this->markTestSkipped('Runs on a site older than the newest known version.');
        }
        $this->plugins();
        $PAGE->set_url(upgrade_view::url());
        $output = $PAGE->get_renderer('core');
        $view = new upgrade_view(503, 'look', ['php' => '8.1.30'] + self::SERVER);
        $data = $view->export_for_template($output);
        $this->assertStringStartsWith('Not ready for Moodle™ 5.3 yet:', $data['heading']);
        $this->assertSame('Raise PHP from 8.1.30 to 8.3.0 or later', $data['steps'][0]['title']);
        $titles = array_column($data['steps'], 'title');
        $this->assertContains('Update Update one to its newest release', $titles);
        $this->assertContains('Check Custom one', $titles);
        $decide = array_values(array_filter($data['steps'], fn($s) => str_starts_with($s['title'], 'Decide')))[0];
        $this->assertStringContainsString('Time spent, in this plugin replaces Course dedication.', $decide['text']);
        $this->assertSame(['All 5', 'Update first 1', 'No 5.3 release yet 1', 'Declares no versions 1',
            'Waiting for their upgrade 1', 'Needs a look 4', 'Ready 1'], array_column($data['filters'], 'label'));
        $this->assertCount(5, $data['rows'], 'Four that need a look and one ready');
        $this->assertSame('Change first', $data['serverrows'][0]['badge']);
        $this->assertStringStartsWith('mailto:hello@chronifyai.com?subject=', $data['experturl']);
        $html = $output->render_from_template('local_chronifycompliance/upgrade_view', $data);
        $this->assertStringContainsString('data-tab="upgrade"', $html);

        $csv = $view->csv();
        $this->assertSame('Step', $csv[0][0]);
        $this->assertStringStartsWith('%PDF', $view->pdf());

        $ready = new upgrade_view(503, 'ready', self::SERVER);
        $this->assertSame(['Ready one'], array_column($ready->export_for_template($output)['rows'], 'name'));
    }

    /**
     * The two Overview panels, and the Overview shows them.
     */
    public function test_overview(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->plugins();
        installed::set_demo([['component' => 'block_configurable_reports', 'name' => 'Configurable Reports',
            'release' => '4.1.0', 'supported' => [400, 405]], ['component' => 'block_dedication', 'name' => 'Course dedication',
            'version' => 2023020200]]);
        $PAGE->set_url('/local/chronifycompliance/index.php');
        $output = $PAGE->get_renderer('core');
        $data = \local_chronifycompliance\output\plugins_overview::export($output, self::SERVER);
        $this->assertSame('Configurable Reports has a known security problem', $data['plugins']['title']);
        $this->assertStringStartsWith('2 add-on plugins.', $data['plugins']['note']);
        $this->assertStringContainsString('Course dedication', $data['plugins']['note']);
        $this->assertTrue($data['plugins']['rows'][0]['critical']);
        if (installed::current_branch() < 503) {
            $this->assertStringContainsString('Moodle™ 5.3', $data['upgrade']['title']);
            $this->assertCount(3, $data['upgrade']['rows']);
        } else {
            $this->assertSame(get_string('overview:upgrade:title:newest', 'local_chronifycompliance'), $data['upgrade']['title']);
        }
        $courseid = \local_chronifycompliance\tests\demo\seeder::seed(['healthy'])['healthy'];
        \local_chronifycompliance\check\course_auditor::audit($courseid, true);
        $dashboard = (new \local_chronifycompliance\output\main_dashboard())->export_for_template($output);
        $site = array_column($dashboard['overview']['groups'], null, 'key')['site'];
        $this->assertSame(
            'Configurable Reports has a known security problem',
            array_column($site['panels'], null, 'key')['plugins']['title']
        );
        $html = $output->render_from_template('local_chronifycompliance/main_dashboard', $dashboard);
        $this->assertStringContainsString('data-panel="plugins"', $html);
    }
}
