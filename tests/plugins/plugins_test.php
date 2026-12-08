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

#[\PHPUnit\Framework\Attributes\CoversClass(installed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(advisories::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(replacements::class)]
/**
 * Tests of the installed plugin list, the plugin advisories and the replacements.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\plugins\installed
 * @covers \local_chronifycompliance\plugins\advisories
 * @covers \local_chronifycompliance\plugins\replacements
 */
final class plugins_test extends \advanced_testcase {
    /**
     * Go back to the site's own plugins and the shipped files.
     */
    protected function tearDown(): void {
        installed::set(null);
        advisories::set(null);
        parent::tearDown();
    }

    /**
     * A plugin record.
     *
     * @param array $values
     * @return \stdClass
     */
    public static function plugin(array $values = []): \stdClass {
        return (object) ($values + [
            'component' => 'block_sample', 'type' => 'block', 'name' => 'Sample', 'version' => 2025060100,
            'release' => '1.2.0', 'released' => installed::release_date(2025060100), 'supported' => [405, 503],
            'standard' => false, 'status' => \core_plugin_manager::PLUGIN_STATUS_UPTODATE, 'newer' => null,
        ]);
    }

    /**
     * Version numbers give release dates, branches read both ways.
     */
    public function test_dates_and_branches(): void {
        $this->assertSame(make_timestamp(2023, 2, 2, 12), installed::release_date(2023020200));
        $this->assertNull(installed::release_date(2023023000), 'No 30 February');
        $this->assertNull(installed::release_date(1));
        $this->assertNull(installed::release_date(null));
        $this->assertSame(405, installed::branch('4.5'));
        $this->assertSame(500, installed::branch('5.0.3'));
        $this->assertSame('5.3', installed::branch_name(503));
        $this->assertSame(installed::branch(moodle_major_version()), installed::current_branch());
    }

    /**
     * Declared support, the newest stored update and abandoned plugins.
     */
    public function test_support_newer_abandoned(): void {
        $plugin = self::plugin();
        $this->assertTrue(installed::declares($plugin, 405));
        $this->assertTrue(installed::declares($plugin, 503));
        $this->assertFalse(installed::declares($plugin, 504));
        $this->assertNull(installed::declares(self::plugin(['supported' => null]), 405));

        $infos = [(object) ['version' => 2025010100, 'release' => '1.1'],
            (object) ['version' => 2026110200, 'release' => '1.4', 'url' => 'https://example.com/1.4'],
            (object) ['version' => 2026010100, 'release' => '1.3']];
        $newer = installed::newest($infos, 2025060100);
        $this->assertSame(2026110200, $newer->version);
        $this->assertSame('1.4', $newer->release);
        $this->assertSame(make_timestamp(2026, 11, 2, 12), $newer->released);
        $this->assertNull(installed::newest($infos, 2026110200));

        $now = make_timestamp(2026, 12, 5);
        $old = self::plugin(['version' => 2023020200, 'released' => installed::release_date(2023020200)]);
        $this->assertTrue(installed::abandoned($old, $now));
        $this->assertFalse(installed::abandoned(self::plugin(), $now));
        $old->newer = $newer;
        $this->assertFalse(installed::abandoned($old, $now), 'A newer release exists');
        $this->assertFalse(installed::abandoned(self::plugin(['released' => null]), $now), 'No date, no verdict');
    }

    /**
     * The site's own list holds this plugin as an add-on, with what Moodle's update check stored.
     */
    public function test_site_list(): void {
        $this->resetAfterTest();
        $plugin = \core_plugin_manager::instance()->get_plugin_info('local_chronifycompliance');
        set_config('recentfetch', time(), 'core_plugin');
        set_config('recentresponse', json_encode(['status' => 'OK', 'provider' => 'https://download.moodle.org',
            'apiver' => '1.3', 'timegenerated' => time(), 'forbranch' => moodle_major_version(true), 'updates' => [
                'local_chronifycompliance' => [['version' => $plugin->versiondisk + 1, 'release' => '9.9.9',
                    'maturity' => MATURITY_STABLE, 'url' => 'https://example.com', 'download' => 'https://example.com/z.zip',
                    'downloadmd5' => md5('z')]]]]), 'core_plugin');
        \core\update\checker::reset_caches(true);
        \core_plugin_manager::reset_caches();

        $all = installed::all();
        $this->assertArrayHasKey('mod_forum', $all);
        $this->assertTrue($all['mod_forum']->standard);
        $addons = installed::addons();
        $this->assertArrayHasKey('local_chronifycompliance', $addons);
        $this->assertArrayNotHasKey('mod_forum', $addons);
        $self = $addons['local_chronifycompliance'];
        $this->assertSame((int) $plugin->versiondisk, $self->version);
        $this->assertNotNull($self->released);
        $this->assertSame('9.9.9', $self->newer->release);

        installed::set([self::plugin()]);
        $this->assertSame(['block_sample'], array_keys(installed::addons()));
    }

    /**
     * Advisories affect releases older than the fixed one.
     */
    public function test_advisories(): void {
        $list = advisories::load();
        $this->assertSame(advisories::FORMAT, $list['format']);
        foreach ($list['advisories'] as $advisory) {
            $this->assertContains($advisory['severity'], ['serious', 'minor']);
            $this->assertNotNull(\local_chronifycompliance\security\vulnerability_list::parse_version($advisory['fixed']));
            $this->assertStringStartsWith('https://', $advisory['url']);
        }
        $reports = fn(string $release) => advisories::affecting(self::plugin(['component' => 'block_configurable_reports',
            'release' => $release]));
        $this->assertCount(2, $reports('4.1.0'));
        $this->assertSame('5.3.1', advisories::fixed_in($reports('4.1.0')));
        $this->assertCount(1, $reports('5.3.0'));
        $this->assertSame([], $reports('5.3.1'));
        $unknown = $reports('Latest');
        $this->assertCount(2, $unknown);
        $this->assertTrue($unknown[0]['unknown']);
        $this->assertSame([], advisories::affecting(self::plugin()));
    }

    /**
     * Replacements carry their words, and say whether another plugin is installed.
     */
    public function test_replacements(): void {
        $dedication = replacements::for('block_dedication');
        $this->assertSame('feature', $dedication->kind);
        $this->assertSame('Time spent, in this plugin', $dedication->name);
        $this->assertNotEmpty($dedication->carries);
        $this->assertNotEmpty($dedication->misses);
        $styles = replacements::for('atto_styles');
        $this->assertSame('plugin', $styles->kind);
        $this->assertStringContainsString($styles->name, $styles->carries);
        $this->assertNull(replacements::for('mod_forum'));
        foreach (replacements::load() as $component => $entry) {
            $this->assertNotNull(replacements::for($component), $component);
        }
    }
}
