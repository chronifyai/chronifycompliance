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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\local\setup;

#[\PHPUnit\Framework\Attributes\CoversClass(loader::class)]
/**
 * Every framework file shipped in data/frameworks validates and follows the writing rules.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\framework\loader
 */
final class shipped_frameworks_test extends \advanced_testcase {
    /**
     * Shipped framework files.
     *
     * @return array
     */
    public static function file_provider(): array {
        $files = [];
        foreach (glob(__DIR__ . '/../../data/frameworks/*.json') as $file) {
            $files[basename($file, '.json')] = [$file];
        }
        return $files;
    }

    /**
     * The file validates, has no dashes in its text, and every control links to checks or says why not.
     *
     * @dataProvider file_provider
     * @param string $file
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('file_provider')]
    public function test_file(string $file): void {
        $this->resetAfterTest();
        $raw = file_get_contents($file);
        $data = json_decode($raw, true);
        $this->assertIsArray($data, 'Valid JSON');
        $this->assertSame([], loader::validate($data, array_keys(check_registry::get_checks())));
        $this->assertSame(basename($file, '.json'), $data['id']);
        $this->assertContains($data['id'], setup::FRAMEWORKS, 'Offered in the first run wizard');
        $this->assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]/u', $raw, 'No em or en dashes');
        foreach ($data['controls'] as $control) {
            if (!empty($control['checks'])) {
                $this->assertNotEmpty($control['note'] ?? '', "{$control['id']} says what the checks cover");
            }
        }
        $this->assertNotNull(loader::get($data['id']), 'Loads');
    }

    /**
     * NIST CSF 2.0 lists all 106 subcategories in 22 categories.
     */
    public function test_nist_csf(): void {
        $this->resetAfterTest();
        $framework = loader::get('nistcsf2');
        $this->assertCount(22, $framework->groups);
        $this->assertCount(106, $framework->controls);
        foreach (['GV', 'ID', 'PR', 'DE', 'RS', 'RC'] as $function) {
            $this->assertNotEmpty(array_filter(array_keys($framework->controls), fn($id) => str_starts_with($id, $function . '.')));
        }
        $this->assertSame(
            ['passwordstrength', 'adminmfa', 'guestaccess', 'sessioncookies'],
            $framework->controls['PR.AA-03']->checks
        );
        $this->assertTrue($framework->controls['GV.OC-01']->is_outside());
    }
}
