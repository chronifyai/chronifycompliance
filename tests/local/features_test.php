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

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\output\features_view;
use local_chronifycompliance\output\workspace_nav;
use local_chronifycompliance\report\report_registry;

/**
 * Sections and features turned on and off.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(features::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(features_view::class)]
final class features_test extends \advanced_testcase {
    /**
     * Turn every section off but the ones given.
     *
     * @param string[] $keep
     */
    private function only(array $keep): void {
        $changes = [];
        foreach (features::SECTIONS as $section) {
            $changes[$section] = in_array($section, $keep, true);
        }
        features::set($changes);
    }

    /**
     * Everything starts on, with the Overview.
     */
    public function test_everything_starts_on(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame(features::SECTIONS, features::sections_on());
        foreach (features::FEATURES as $group => $list) {
            foreach ($list as $feature) {
                $this->assertTrue(features::on($feature), $feature);
            }
        }
        $this->assertTrue(features::overview_on());
        $pages = array_keys(workspace_nav::get_pages());
        foreach (['dashboard', 'completion', 'security', 'reports', 'notifications'] as $key) {
            $this->assertContains($key, $pages);
        }
    }

    /**
     * Reports alone: the menu holds Reports, the Overview hides and the plugin opens on Reports, checks stop counting,
     * Ask leaves out questions about the other sections and Chronify their tools. Each change is logged.
     */
    public function test_reports_only(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        $this->only([features::REPORTS]);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \local_chronifycompliance\event\feature_changed);
        $this->assertCount(3, $events);

        $pages = array_keys(workspace_nav::get_pages());
        $this->assertContains('reports', $pages);
        foreach (['dashboard', 'completion', 'security', 'notifications'] as $key) {
            $this->assertNotContains($key, $pages);
        }
        $this->assertFalse(features::overview_on());
        $this->assertStringEndsWith('/local/chronifycompliance/reports.php', features::home()->out_omit_querystring());

        $this->assertSame([], check_registry::get_checks(null, true));
        $this->assertNull(\local_chronifycompliance\score\health_score::site()->overall);

        $this->assertFalse(features::on('frameworks'));
        foreach (\local_chronifycompliance\ask\pool::questions() as $id => $q) {
            if (in_array('page:frameworks', $q['reads'], true) || in_array('page:notifications', $q['reads'], true)) {
                $this->assertFalse(\local_chronifycompliance\ask\pool::allowed($id), $id);
            }
        }
        $this->assertFalse(features::tool_on('frameworks'));
        $this->assertTrue(features::tool_on('run_report'));
        $this->assertTrue(features::tool_on('site_overview'));
    }

    /**
     * A section's checks stop when it is off, and the other section's still count.
     */
    public function test_checks_follow_their_section(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->only([features::SECURITY]);
        $packs = array_unique(array_map(fn($c) => $c->get_pack(), check_registry::get_checks(null, true)));
        sort($packs);
        $this->assertSame([base_check::PACK_SECURITY, base_check::PACK_SITE], array_values($packs));

        // Inside a section: Site health alone off.
        features::set([features::COMPLETION => true, 'sitehealth' => false]);
        $packs = array_unique(array_map(fn($c) => $c->get_pack(), check_registry::get_checks(null, true)));
        $this->assertNotContains(base_check::PACK_SITE, $packs);
        $this->assertContains(base_check::PACK_COMPLETION, $packs);
    }

    /**
     * Report groups leave the catalog, What works goes with the content findings.
     */
    public function test_report_groups(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertNotNull(report_registry::get_report('quizzes'));
        features::set(['assessmentreports' => false]);
        $this->assertNull(report_registry::get_report('quizzes'));
        $this->assertNotNull(report_registry::get_report('courseprogress'));
        $this->assertNotNull(report_registry::get_report('whatworks'));
        features::set(['content' => false]);
        $this->assertNull(report_registry::get_report('whatworks'));
        features::set([features::REPORTS => false]);
        $this->assertSame([], report_registry::get_reports());
    }

    /**
     * A feature needs its section and what it needs.
     */
    public function test_needs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        features::set(['risk' => false]);
        $this->assertTrue(features::switched_on('reachout'));
        $this->assertFalse(features::on('reachout'));
        features::set(['risk' => true, features::COMPLETION => false]);
        $this->assertFalse(features::on('reachout'));
        $this->assertTrue(features::on('ask'));
    }

    /**
     * Saving asks first only when a section goes off, and the confirmation names what stops.
     */
    public function test_confirmation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $all = array_merge(features::SECTIONS, ...array_values(features::FEATURES));
        $this->assertSame([], features_view::sections_turned_off(features_view::posted($all)));
        $changes = features_view::posted(array_diff($all, [features::COMPLETION, 'dashboards']));
        $this->assertSame([features::COMPLETION], features_view::sections_turned_off($changes));
        $page = $GLOBALS['PAGE'];
        $data = (new features_view($changes))->export_for_template($page->get_renderer('core'));
        $this->assertSame('Turn off Completion?', $data['confirm']['title']);
        $this->assertCount(4, $data['confirm']['blocks'][0]['rows']);
        $this->assertNotContains('completion', array_column($data['confirm']['hidden'], 'value'));
        $this->assertContains('reports', array_column($data['confirm']['hidden'], 'value'));

        // The page itself, with the switches as saved.
        $this->only([features::REPORTS]);
        $data = (new features_view())->export_for_template($page->get_renderer('core'));
        $this->assertSame('1 of 4 on', $data['sectionscount']);
        $this->assertStringStartsWith('Reports.', $data['opens']);
        $this->assertStringStartsWith('Hidden.', $data['score']);
        $this->assertFalse($data['groups'][0]['on']);
    }
}
