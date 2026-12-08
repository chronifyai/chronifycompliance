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

use local_chronifycompliance\plugins\installed;

#[\PHPUnit\Framework\Attributes\CoversClass(plugins_view::class)]
/**
 * Tests of the Plugins page.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\plugins_view
 */
final class plugins_view_test extends \advanced_testcase {
    /**
     * Four add-ons: a vulnerable one, an abandoned one with a replacement, one not declared for this version, one fine.
     */
    private function plugins(): void {
        installed::set_demo([
            ['component' => 'block_configurable_reports', 'name' => 'Configurable Reports', 'release' => '4.1.0',
                'supported' => [400, 503]],
            ['component' => 'block_dedication', 'name' => 'Course dedication', 'version' => 2023020200],
            ['component' => 'mod_reengagement', 'name' => 'Reengagement', 'supported' => [400, 404]],
            ['component' => 'mod_attendance', 'name' => 'Attendance', 'supported' => [405, 503],
                'newer' => ['version' => 2026120100, 'release' => '4.5.7', 'released' => null, 'url' => '']],
        ]);
    }

    /**
     * Rows are sorted by risk, the tiles and filters count them, and replacements show.
     */
    public function test_export(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->plugins();
        $PAGE->set_url(plugins_view::url());
        $output = $PAGE->get_renderer('core');
        $data = (new plugins_view())->export_for_template($output);
        $this->assertSame('3 add-on plugins need a look', $data['heading']);
        $this->assertSame(
            ['block_configurable_reports', 'block_dedication', 'mod_reengagement', 'mod_attendance'],
            array_column($data['rows'], 'component')
        );
        $this->assertSame([1, 1, 1, 4], array_column($data['tiles'], 'value'));
        $this->assertSame('red', $data['rows'][0]['risk']['kind']);
        $this->assertStringContainsString('5.3.1', $data['rows'][0]['risk']['detail']);
        $this->assertSame('Update', $data['rows'][0]['action']['text']);
        $this->assertSame('See replacement', $data['rows'][1]['action']['text']);
        $this->assertSame('Not declared', $data['rows'][1]['declares']['text']);
        $this->assertSame('Update available', $data['rows'][3]['state']);
        $this->assertSame('4.5.7', $data['rows'][3]['newest']);
        $this->assertEqualsCanonicalizing(
            ['block_dedication', 'mod_reengagement', 'block_configurable_reports'],
            array_column($data['replacements'], 'component')
        );
        $html = $output->render_from_template('local_chronifycompliance/plugins_view', $data);
        $this->assertStringContainsString('lcc-replace-block_dedication', $html);
        $this->assertStringContainsString('data-tab="plugins"', $html);

        $security = (new plugins_view('security'))->export_for_template($output);
        $this->assertSame(['block_configurable_reports'], array_column($security['rows'], 'component'));
        $this->assertTrue(array_values(array_filter($security['filters'], fn($f) => $f['active']))[0]['active']);
    }

    /**
     * The CSV has a header and one line per add-on.
     */
    public function test_csv(): void {
        $this->resetAfterTest();
        $this->plugins();
        $lines = plugins_view::csv();
        $this->assertCount(5, $lines);
        $this->assertSame('Plugin', $lines[0][0]);
        $this->assertSame('Known security problem', $lines[1][9]);
        $this->assertSame('Time spent, in this plugin', $lines[2][10]);
    }
}
