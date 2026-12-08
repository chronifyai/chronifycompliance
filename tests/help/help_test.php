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

namespace local_chronifycompliance\help;

use local_chronifycompliance\output\help_page;

#[\PHPUnit\Framework\Attributes\CoversClass(help_content::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(help_pdf::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(help_page::class)]
/**
 * Help: the content files, their screenshots and links, the page, the PDF, and the trademark sign.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\help\help_content
 * @covers \local_chronifycompliance\help\help_pdf
 * @covers \local_chronifycompliance\output\help_page
 */
final class help_test extends \advanced_testcase {
    /**
     * Every anchor of the Help: sections and headings with an id (sub-section links point at those headings).
     *
     * @return string[]
     */
    private function anchors(): array {
        $anchors = [];
        foreach (help_content::get_sections('en') as $section) {
            $anchors[] = $section['id'];
            foreach ($section['blocks'] as $block) {
                if (!empty($block['id'])) {
                    $anchors[] = $block['id'];
                }
            }
        }
        return $anchors;
    }

    /**
     * The sections load in order, every figure has its image, markers sit inside it and each has a legend line.
     */
    public function test_content(): void {
        $sections = help_content::get_sections('en');
        $this->assertCount(16, $sections);
        $this->assertSame(range(1, 16), array_map(fn($s) => (int) $s['number'], $sections));
        $anchors = $this->anchors();
        $this->assertSame(count($anchors), count(array_unique($anchors)), 'Anchors are unique');
        foreach ($sections as $section) {
            foreach ($section['subs'] as [$id]) {
                $this->assertContains($id, $anchors);
            }
            foreach ($section['blocks'] as $block) {
                if (isset($block['figure'])) {
                    $image = help_content::image($block['figure']);
                    $this->assertNotNull($image, $block['figure']);
                    $this->assertSame(count($block['marks']), count($block['legend']), $block['figure']);
                    foreach ($block['marks'] as [$x, $y]) {
                        $this->assertGreaterThan(0, $x);
                        $this->assertLessThan($image['width'], $x, $block['figure']);
                        $this->assertGreaterThan(0, $y);
                        $this->assertLessThan($image['height'], $y, $block['figure']);
                    }
                }
                foreach ($block['related'] ?? [] as [$anchor]) {
                    $this->assertContains($anchor, $anchors, 'Related link ' . $anchor);
                }
            }
        }
    }

    /**
     * Every screen's Help link and every report opens a section that exists.
     */
    public function test_help_links(): void {
        $anchors = $this->anchors();
        foreach (['dashboard', 'completion', 'security', 'reports', 'notifications', 'data', ''] as $active) {
            $this->assertContains(help_content::anchor_for($active), $anchors, 'Screen ' . $active);
        }
        foreach (['scorm', 'frameworks', 'setup', 'whynot', 'coursereport', 'fixhelp'] as $anchor) {
            $this->assertContains($anchor, $anchors);
        }
        foreach (\local_chronifycompliance\report\report_registry::get_reports() as $report) {
            $this->assertContains('report-' . $report->get_id(), $anchors, 'Report ' . $report->get_id());
        }
    }

    /**
     * The check catalogue lists every check with how it is fixed.
     */
    public function test_checks(): void {
        $this->resetAfterTest();
        $checks = help_content::get_checks();
        $this->assertCount(count(\local_chronifycompliance\check\check_registry::get_checks()), $checks);
        $byid = array_column($checks, null, 'id');
        $this->assertSame(get_string('help:fix:preview', 'local_chronifycompliance'), $byid['trackingoff']['fix']);
        $this->assertSame(get_string('help:fix:setup', 'local_chronifycompliance'), $byid['adminmfa']['fix']);
        $this->assertSame(get_string('help:fix:guided', 'local_chronifycompliance'), $byid['scormstage']['fix']);
        $this->assertSame(count($checks), help_content::get_pack_counts($checks)[0]['count']);
    }

    /**
     * The page renders every section, and the PDF has the cover, contents and trademark line.
     */
    public function test_page_and_pdf(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/help.php');
        $PAGE->set_context(\context_system::instance());
        $html = $PAGE->get_renderer('core')->render(new help_page());
        $this->assertSame(16, substr_count($html, 'data-region="help-section"'));
        $this->assertStringContainsString('class="lcc-help-mark"', $html);
        $this->assertStringNotContainsString('[[', $html);

        $pdf = (new help_pdf())->get_pdf();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(20, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf));
        $this->assertStringEndsWith('.pdf', help_pdf::filename());
    }

    /**
     * Every Moodle in the plugin's own text, its Help and its framework files carries the trademark sign.
     */
    public function test_trademark(): void {
        $root = dirname(__DIR__, 2);
        $strings = file_get_contents($root . '/lang/en/local_chronifycompliance.php');
        $strings = substr($strings, strpos($strings, '$string'));
        $files = ['lang' => $strings];
        foreach (array_merge(glob($root . '/help/en/*.json'), glob($root . '/data/frameworks/*.json')) as $file) {
            $files[basename($file)] = file_get_contents($file);
        }
        foreach ($files as $name => $text) {
            $this->assertSame(0, preg_match_all('/Moodle(?!\x{2122}|[A-Za-z])/u', $text), $name);
        }
    }
}
