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

namespace local_chronifycompliance;

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\report\base_report;

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * The README states numbers that must match the code, so it cannot drift out of date again.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class readme_test extends \advanced_testcase {
    /**
     * The README text.
     *
     * @return string
     */
    private function readme(): string {
        $text = file_get_contents(__DIR__ . '/../README.md');
        $this->assertNotFalse($text);
        return $text;
    }

    /**
     * Version and ZIP name match version.php.
     */
    public function test_version(): void {
        $plugin = new \stdClass();
        require(__DIR__ . '/../version.php');
        $readme = $this->readme();
        $this->assertStringContainsString('Version ' . $plugin->release . '.', $readme);
        $this->assertStringContainsString('local_chronifycompliance-' . $plugin->release . '.zip', $readme);
    }

    /**
     * The check count and the count per pack match the registry.
     */
    public function test_checks(): void {
        $this->resetAfterTest();
        $readme = $this->readme();
        $this->assertMatchesRegularExpression('/\*\*(\d+) checks in four packs:\*\*/', $readme);
        preg_match('/\*\*(\d+) checks in four packs:\*\*/', $readme, $m);
        $this->assertEquals(count(check_registry::get_checks()), (int) $m[1]);

        $bypack = array_map('count', check_registry::get_checks_by_pack());
        $names = ['completion' => 'Completion', 'scorm' => 'Content and SCORM', 'site' => 'Site and performance',
            'security' => 'Security'];
        foreach ($names as $pack => $name) {
            $this->assertStringContainsString($name . ' (' . ($bypack[$pack] ?? 0) . ')', $readme, $pack);
        }
    }

    /**
     * The report count matches every report class, including those shown only once what they read is installed.
     */
    public function test_reports(): void {
        $classes = \core_component::get_component_classes_in_namespace('local_chronifycompliance', 'report\\reports');
        $count = 0;
        foreach (array_keys($classes) as $classname) {
            $reflection = new \ReflectionClass($classname);
            if (!$reflection->isAbstract() && $reflection->isSubclassOf(base_report::class)) {
                $count++;
            }
        }
        $readme = $this->readme();
        $this->assertStringContainsString('**' . $count . ' reports**', $readme);
        $this->assertStringContainsString(', ' . $count . ' reports with filters', $readme);
    }

    /**
     * The dataset count matches the registry.
     */
    public function test_datasets(): void {
        $expected = count(dataset_registry::get_datasets()) . ' datasets copy and summarise';
        $this->assertStringContainsString($expected, $this->readme());
    }
}
