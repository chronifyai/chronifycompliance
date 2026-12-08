<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_chronifycompliance\local;

#[\PHPUnit\Framework\Attributes\CoversClass(page::class)]
/**
 * Tests of the plugin's own space: top menu item and page setup.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\local\page
 * @covers     \local_chronifycompliance\hook_callbacks
 * @covers     \local_chronifycompliance\output\app_shell
 */
final class page_test extends \advanced_testcase {
    /**
     * Build the top menu for the current user.
     *
     * @return \core\navigation\views\primary
     */
    private function primary(): \core\navigation\views\primary {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_context(\context_system::instance());
        $primary = new \core\navigation\views\primary($PAGE);
        $primary->initialise();
        return $primary;
    }

    /**
     * Site administrators get Compliance in the top menu; other users and guests do not.
     */
    public function test_primary_item(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertTrue(page::show_primary_item());
        $this->assertNotEmpty($this->primary()->get(page::PRIMARY_KEY));

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(page::show_primary_item());
        $this->assertFalse($this->primary()->get(page::PRIMARY_KEY));

        $this->setGuestUser();
        $this->assertFalse(page::show_primary_item());
    }

    /**
     * A site page has no secondary navigation, uses the report layout and marks the top menu item.
     */
    public function test_setup_site(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE = new \moodle_page();
        $context = page::setup_site(new \moodle_url('/local/chronifycompliance/index.php'), 'Overview');
        $this->assertSame(\context_system::instance()->id, $context->id);
        $this->assertFalse($PAGE->has_secondary_navigation());
        $this->assertSame('report', $PAGE->pagelayout);
        $this->assertSame(page::PRIMARY_KEY, $PAGE->get_primary_activate_tab());
        $this->assertStringContainsString(page::BODY_CLASS, $PAGE->bodyclasses);
    }

    /**
     * People without the capability cannot open a site page.
     */
    public function test_setup_site_needs_capability(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $PAGE = new \moodle_page();
        $this->expectException(\required_capability_exception::class);
        page::setup_site(new \moodle_url('/local/chronifycompliance/index.php'), 'Overview');
    }

    /**
     * The frame: side menu with the current page marked, header with kicker and headline, all closed again.
     */
    public function test_frame(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE = new \moodle_page();
        $PAGE->set_url('/local/chronifycompliance/reports.php');
        $PAGE->set_context(\context_system::instance());
        $html = page::open('reports') . page::head('Reports', 'Active users', 'Note', '<button>Go</button>')
            . page::body_start() . page::body_end() . page::close();
        $this->assertStringContainsString('class="lcc-side"', $html);
        // Reports opens with its Overview and Dashboards under it in the side menu.
        $this->assertMatchesRegularExpression('~is-open"[^>]*data-key="reports"~', $html);
        $this->assertMatchesRegularExpression('~is-active"[^>]*data-tab="overview"[^>]*aria-current="page"~', $html);
        $this->assertStringContainsString('data-tab="dashboards"', $html);
        $dashboards = page::open('reports', true, 'reports', 'dashboards') . page::close();
        $this->assertMatchesRegularExpression('~is-active"[^>]*data-tab="dashboards"[^>]*aria-current="page"~', $dashboards);
        $this->assertStringContainsString('<h1 class="lcc-h1">Active users</h1>', $html);
        $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
        $this->assertSame(['completion' => 0, 'security' => 0], \local_chronifycompliance\output\app_shell::get_counts());
    }

    /**
     * A focused page (SCORM analysis) has no side menu.
     */
    public function test_frame_without_side_menu(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE = new \moodle_page();
        $PAGE->set_url('/local/chronifycompliance/scorm.php');
        $PAGE->set_context(\context_system::instance());
        $html = page::open('completion', false) . page::body_start() . page::body_end() . page::close();
        $this->assertStringNotContainsString('class="lcc-side"', $html);
        $this->assertStringContainsString('lcc-app-focus', $html);
        $this->assertStringContainsString('lcc-main', $html);
        $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
    }

    /**
     * Pages opened from a course keep that on their links; pages opened in the plugin do not.
     */
    public function test_keep_origin(): void {
        $url = new \moodle_url('/local/chronifycompliance/scorm.php', ['cmid' => 5]);
        $this->assertFalse(page::from_course());
        $this->assertNull(page::keep_origin(new \moodle_url($url))->param('from'));
        $_GET['from'] = 'course';
        try {
            $this->assertTrue(page::from_course());
            $this->assertSame('course', page::keep_origin(new \moodle_url($url))->param('from'));
        } finally {
            unset($_GET['from']);
        }
    }
}
