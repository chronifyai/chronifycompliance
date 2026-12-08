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

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\local\sections;
use local_chronifycompliance\score\health_score;
use local_chronifycompliance\tests\demo\seeder;

#[\PHPUnit\Framework\Attributes\CoversClass(section_dashboard::class)]
/**
 * Tests of the section dashboards (Completion, Security and Compliance), their score, tabs and side menu items.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\section_dashboard
 * @covers \local_chronifycompliance\output\section_tabs
 * @covers \local_chronifycompliance\local\sections
 */
final class section_dashboard_test extends \advanced_testcase {
    /**
     * Prepare the page.
     *
     * @return \renderer_base
     */
    private function get_output(): \renderer_base {
        global $PAGE;
        $PAGE->set_url('/local/chronifycompliance/completion.php');
        $PAGE->set_context(\context_system::instance());
        return $PAGE->get_renderer('core');
    }

    /**
     * Check demo courses and the site.
     */
    private function audit(): void {
        foreach (seeder::seed(['nopassgrade', 'nocriteria', 'healthy']) as $courseid) {
            course_auditor::audit($courseid, true);
        }
        site_auditor::audit(true);
    }

    /**
     * A section's score weighs its packs as the overall score does, and its points add up to what fixing gives back.
     */
    public function test_section_score(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->audit();

        $site = health_score::site();
        $overall = health_score::site_breakdown();
        foreach (sections::PACKS as $section => $packs) {
            $score = health_score::section($packs);
            $present = array_intersect_key($site->packs, array_flip($packs));
            $this->assertSame(array_keys($present), array_keys($score->packs));
            $weighted = 0;
            $weights = 0;
            $critical = 0;
            foreach ($present as $pack => $result) {
                $weighted += $result->score * health_score::WEIGHTS[$pack];
                $weights += health_score::WEIGHTS[$pack];
                $critical += $result->critical;
            }
            $this->assertSame((int) round($weighted / $weights), $score->score, $section);
            $this->assertSame($critical, $score->critical);
            foreach ($score->points as $checkid => $points) {
                $this->assertGreaterThanOrEqual($overall[$checkid], $points, 'A section counts fewer packs');
            }
        }
        $completion = health_score::section(sections::PACKS[sections::COMPLETION]);
        $this->assertArrayHasKey('nopassgrade', $completion->points);

        // Snapshots of the packs make the section's trend, weighted the same way.
        $time = time() - 7 * DAYSECS;
        $DB->insert_records(health_score::TABLE, [
            ['timecreated' => $time, 'pack' => base_check::PACK_SECURITY, 'score' => 40, 'critical' => 0, 'warning' => 0,
                'info' => 0],
            ['timecreated' => $time, 'pack' => base_check::PACK_SITE, 'score' => 60, 'critical' => 0, 'warning' => 0, 'info' => 0],
            ['timecreated' => $time, 'pack' => base_check::PACK_COMPLETION, 'score' => 10, 'critical' => 0, 'warning' => 0,
                'info' => 0],
        ]);
        $history = health_score::section_history(sections::PACKS[sections::SECURITY]);
        $this->assertCount(1, $history);
        $this->assertSame((int) round((40 * 35 + 60 * 20) / 55), $history[0]->score);
    }

    /**
     * The Completion dashboard shows its packs, its team's button, its tabs and its own cards.
     */
    public function test_completion_dashboard(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->audit();
        $output = $this->get_output();

        $data = (new main_dashboard(sections::COMPLETION))->export_for_template($output);
        $this->assertSame([base_check::PACK_COMPLETION, base_check::PACK_SCORM], array_column($data['packs'], 'pack'));
        $this->assertSame(health_score::section(sections::PACKS[sections::COMPLETION])->score, $data['score']['value']);
        $this->assertSame(get_string('section:completion:score', 'local_chronifycompliance'), $data['score']['label']);
        $this->assertCount(1, $data['fixallcriticals']);
        $this->assertSame('chronify', $data['fixallcriticals'][0]['team']);
        $this->assertNull($data['trend']);
        $this->assertFalse($data['hasframeworks']);
        foreach ($data['actions'] as $action) {
            $this->assertContains(
                \local_chronifycompliance\check\check_registry::get_check($action['checkid'])->get_pack(),
                sections::PACKS[sections::COMPLETION]
            );
            $this->assertNotNull($action['tag']);
        }
        $this->assertStringContainsString('tab=courses', $data['packs'][0]['url']);
        $this->assertSame(get_string('section:completion:healthy', 'local_chronifycompliance'), $data['sectiontile']['label']);
        $this->assertStringContainsString('aria-current="page"', $data['sectionhead']['tabs']);
        $this->assertNull($data['stall'], 'No Course progress refresh yet');

        $html = $output->render(new main_dashboard(sections::COMPLETION));
        $this->assertStringContainsString('data-region="section-tabs"', $html);
        $this->assertStringContainsString('data-key="completion"', $html, 'The completion invitation');
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * The Security and Compliance dashboard counts security and site problems and links to every check.
     */
    public function test_security_dashboard(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->audit();
        $output = $this->get_output();

        $data = (new main_dashboard(sections::SECURITY))->export_for_template($output);
        $this->assertSame([base_check::PACK_SECURITY, base_check::PACK_SITE], array_column($data['packs'], 'pack'));
        foreach ($data['fixallcriticals'] as $button) {
            $this->assertSame('chronify', $button['team']);
        }
        $this->assertFalse($data['trend']['haschart']);
        $checks = \local_chronifycompliance\check\check_registry::get_checks(null, true, sections::PACKS[sections::SECURITY]);
        $checks = count($checks);
        $this->assertSame(get_string('section:security:seeall', 'local_chronifycompliance', $checks), $data['seeall']['text']);
        $this->assertStringContainsString('tab=checks', $data['seeall']['url']);
        $html = $output->render(new main_dashboard(sections::SECURITY));
        $this->assertStringContainsString('Security checks', $html);
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * The side menu opens the current section's pages and counts critical problems by section.
     */
    public function test_side_menu(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->audit();
        $output = $this->get_output();

        $data = (new app_shell('security', 'checks'))->export_for_template($output);
        $items = array_column($data['items'], null, 'key');
        $this->assertTrue($items['security']['open']);
        $this->assertFalse($items['security']['active']);
        $subs = array_column($items['security']['subs'], 'key');
        $this->assertSame(['dashboard', 'checks', 'upgrade', 'plugins', 'frameworks'], $subs);
        $this->assertSame([false, true, false, false, false], array_column($items['security']['subs'], 'active'));
        $this->assertSame([], $items['completion']['subs']);

        $score = health_score::site();
        $counts = app_shell::get_counts();
        $expected = 0;
        foreach (sections::PACKS[sections::SECURITY] as $pack) {
            $expected += isset($score->packs[$pack]) ? $score->packs[$pack]->critical : 0;
        }
        $this->assertSame($expected, $counts['security']);

        $data = (new app_shell('dashboard'))->export_for_template($output);
        $this->assertTrue(array_column($data['items'], null, 'key')['dashboard']['active']);
        $this->assertNotEmpty($output->render(new section_tabs(sections::COMPLETION, 'scorm')));
    }
}
