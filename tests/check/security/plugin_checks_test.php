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

namespace local_chronifycompliance\check\security;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(pluginvulnerable::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pluginabandoned::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pluginunsupported::class)]
/**
 * Tests of the plugin risk checks.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\check\security\pluginvulnerable
 * @covers \local_chronifycompliance\check\security\pluginabandoned
 * @covers \local_chronifycompliance\check\security\pluginunsupported
 */
final class plugin_checks_test extends \advanced_testcase {
    /**
     * Run one check.
     *
     * @param string $id
     * @return finding[]
     */
    private function run_check(string $id): array {
        check_registry::reset();
        return check_registry::get_check($id)->run(new audit_context(get_site()));
    }

    /**
     * Data provider: the checks.
     *
     * @return array
     */
    public static function checks_provider(): array {
        return ['pluginvulnerable' => ['pluginvulnerable'], 'pluginabandoned' => ['pluginabandoned'],
            'pluginunsupported' => ['pluginunsupported']];
    }

    /**
     * Each check fails and passes with its site scenario, in the Security pack.
     *
     * @dataProvider checks_provider
     * @param string $id
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('checks_provider')]
    public function test_scenario_fails_and_passes(string $id): void {
        $this->resetAfterTest();
        $scenario = site_scenario::get_all()[$id];
        $this->assertSame(base_check::PACK_SECURITY, check_registry::get_check($id)->get_pack());
        $scenario->fail($this->getDataGenerator());
        $findings = $this->run_check($id);
        $this->assertCount(1, $findings, "{$id} fails");
        $this->assertNotEmpty($findings[0]->details['url']);
        $this->assertNotEmpty($findings[0]->get_message());
        $scenario->pass($this->getDataGenerator());
        $this->assertSame([], $this->run_check($id), "{$id} passes");
    }

    /**
     * Severity and wording of a known security problem, and a release that cannot be compared.
     */
    public function test_vulnerable_wording(): void {
        $this->resetAfterTest();
        $reports = ['component' => 'block_configurable_reports', 'name' => 'Configurable Reports'];
        installed::set_demo([$reports + ['release' => '5.3.0']]);
        $findings = $this->run_check('pluginvulnerable');
        $this->assertSame(base_check::SEVERITY_CRITICAL, $findings[0]->severity);
        $this->assertStringContainsString('has a known security problem', $findings[0]->get_message());
        $this->assertStringContainsString('5.3.1', $findings[0]->get_message());
        installed::set_demo([$reports + ['release' => 'Latest']]);
        $findings = $this->run_check('pluginvulnerable');
        $this->assertSame(base_check::SEVERITY_WARNING, $findings[0]->severity);
        $this->assertStringContainsString('could not be compared', $findings[0]->get_message());
    }

    /**
     * Plugins without a declared range or without a date are not judged; a newer release is named.
     */
    public function test_not_judged_and_newer(): void {
        $this->resetAfterTest();
        installed::set_demo([['component' => 'mod_sample', 'version' => 20200101], ['component' => 'mod_other']]);
        $this->assertSame([], $this->run_check('pluginunsupported'));
        $this->assertSame([], $this->run_check('pluginabandoned'));
        installed::set_demo([['component' => 'mod_sample', 'supported' => [400, 404],
            'newer' => ['version' => 2026110200, 'release' => '2.0', 'released' => null, 'url' => '']]]);
        $findings = $this->run_check('pluginunsupported');
        $this->assertStringContainsString('Release 2.0 is available', $findings[0]->get_message());
        installed::set_demo([]);
        $this->assertArrayHasKey('local_chronifycompliance', installed::addons(), 'Back to the site\'s own plugins');
    }
}
