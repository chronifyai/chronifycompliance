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

namespace local_chronifycompliance\report;

use local_chronifycompliance\output\reports_catalog;

/**
 * Reports catalog: what needs a look, pins, recently opened, sorting and the tiles.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\summary_store
 * @covers \local_chronifycompliance\report\catalog_prefs
 * @covers \local_chronifycompliance\output\reports_catalog
 */
final class catalog_test extends \advanced_testcase {
    /** @var int Time of the saved summaries in these tests. */
    private const NOW = 1767225600;

    /**
     * Save summaries: every report ready with a value, and the values of a week before.
     *
     * @param array $now Report id => raw value now.
     * @param array $before Report id => raw value eight days before.
     */
    private function save(array $now, array $before): void {
        $reports = [];
        foreach (report_registry::get_reports() as $id => $report) {
            $raw = $now[$id] ?? 10;
            $reports[$id] = ['ready' => true, 'value' => (string) $raw, 'label' => 'Count of ' . $id, 'raw' => (float) $raw,
                'stats' => [['label' => 'Count of ' . $id, 'value' => (string) $raw]],
                'chart' => ['type' => 'line', 'values' => [1, 3, 2]]];
        }
        $history = [
            gmdate('Ymd', self::NOW) => array_map(fn($r) => $r['raw'], $reports),
            gmdate('Ymd', self::NOW - 8 * DAYSECS) => array_map(
                fn($r) => (float) ($before[array_search($r, $reports)] ?? 10),
                $reports
            ),
        ];
        set_config(
            summary_store::CONFIG,
            json_encode(['time' => self::NOW, 'reports' => $reports, 'history' => $history]),
            'local_chronifycompliance'
        );
    }

    /**
     * Numbers are read from formatted headlines, sizes in one unit.
     */
    public function test_raw(): void {
        $this->assertSame(1284.0, summary_store::raw('1,284'));
        $this->assertSame(61.0, summary_store::raw('61%'));
        $this->assertSame(1.5 * 1024 ** 3, summary_store::raw('1.5 TB'));
        $this->assertSame(summary_store::raw('1024 GB'), summary_store::raw('1 TB'));
        $this->assertNull(summary_store::raw('None'));
    }

    /**
     * A report needs a look when its watched number moved the worrying way by 10% or more since a week before.
     */
    public function test_look(): void {
        $this->resetAfterTest();
        $this->save(
            ['logins' => 30, 'activeusers' => 80, 'storage' => 105, 'siteload' => 5],
            ['logins' => 20, 'activeusers' => 100, 'storage' => 100, 'siteload' => 0]
        );
        $data = summary_store::get();
        $logins = summary_store::look(report_registry::get_report('logins'), $data);
        $this->assertSame(50, $logins['percent']);
        $this->assertSame('Count of logins up 50% on last week', $logins['text']);
        $active = summary_store::look(report_registry::get_report('activeusers'), $data);
        $this->assertStringContainsString('down 20%', $active['text'], 'Fewer active users is worth a look');
        $this->assertNull(summary_store::look(report_registry::get_report('storage'), $data), 'Under 10%');
        $this->assertStringContainsString('none a week ago', summary_store::look(
            report_registry::get_report('siteload'),
            $data
        )['text']);
        $this->assertNull(summary_store::look(report_registry::get_report('enrolmenthealth'), $data), 'Not watched');

        // Moving the good way is quiet; without a week of history everything is quiet.
        $this->save(['logins' => 10], ['logins' => 20]);
        $this->assertNull(summary_store::look(report_registry::get_report('logins'), summary_store::get()));
        $data = summary_store::get();
        $data['history'] = array_slice($data['history'], 0, 1, true);
        $this->assertNull(summary_store::look(report_registry::get_report('activeusers'), $data));
    }

    /**
     * Pins, recently opened, use counts and the sort are kept per administrator.
     */
    public function test_prefs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame(catalog_prefs::DEFAULT_PINS, catalog_prefs::get()['pins']);
        $this->assertSame('look', catalog_prefs::get()['sort']);
        $this->assertTrue(catalog_prefs::toggle_pin('storage'));
        $this->assertFalse(catalog_prefs::toggle_pin('courseprogress'));
        $this->assertSame(['useraccess', 'storage'], catalog_prefs::get()['pins']);

        foreach (['logins', 'storage', 'logins', 'siteload', 'activeusers'] as $i => $id) {
            catalog_prefs::record_open($id, 0, null, 1000 + $i);
        }
        $prefs = catalog_prefs::get();
        $this->assertSame(['activeusers', 'siteload', 'logins'], array_column($prefs['recent'], 'report'));
        $this->assertSame(2, $prefs['used']['logins']);

        catalog_prefs::set_sort('az');
        catalog_prefs::set_sort('nonsense');
        $this->assertSame('az', catalog_prefs::get()['sort']);
    }

    /**
     * The catalog: pinned reports as large tiles, the others sorted by what needs a look, by use or by name.
     */
    public function test_catalog(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->save(['logins' => 30, 'siteload' => 50], ['logins' => 20, 'siteload' => 40]);
        $output = $PAGE->get_renderer('core');

        $data = (new reports_catalog())->export_for_template($output);
        $this->assertSame(['courseprogress', 'useraccess'], array_column($data['pinned'], 'id'));
        $this->assertStringContainsString('<svg', $data['pinned'][0]['chart']);
        $this->assertTrue($data['grouped']);
        $this->assertSame(['logins', 'siteload'], array_column($data['looks'], 'id'), 'The biggest change first');
        $this->assertSame(count(report_registry::get_reports()) - 4, $data['quietcount']);
        $this->assertNotContains('courseprogress', array_column($data['quiet'], 'id'), 'Pinned reports are not repeated');

        catalog_prefs::record_open('storage');
        catalog_prefs::record_open('storage');
        catalog_prefs::record_open('pluginusage');
        $data = (new reports_catalog('used'))->export_for_template($output);
        $this->assertFalse($data['grouped']);
        $this->assertSame(['storage', 'pluginusage'], array_slice(array_column($data['quiet'], 'id'), 0, 2));
        $this->assertSame('storage', $data['recent'][1]['url'] === reports_catalog::report_url(
            report_registry::get_report('storage')
        ) ? 'storage' : '');

        $data = (new reports_catalog('az'))->export_for_template($output);
        $names = array_column($data['quiet'], 'name');
        $sorted = $names;
        \core_collator::asort($sorted);
        $this->assertSame(array_values($sorted), $names);

        $html = $output->render_from_template('local_chronifycompliance/reports_catalog', $data);
        $this->assertStringContainsString('data-region="catalog-pinned"', $html);
        $this->assertStringContainsString('name="action" value="pin"', $html);
    }

    /**
     * Before the first summary the tiles show names only and a build is queued.
     */
    public function test_preparing(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $data = (new reports_catalog())->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['preparing']);
        $this->assertNull($data['pinned'][0]['value']);
        $tasks = \core\task\manager::get_adhoc_tasks('\\local_chronifycompliance\\task\\build_report_summaries');
        $this->assertCount(1, $tasks);
    }

    /**
     * Small charts on the pinned tiles.
     */
    public function test_svg(): void {
        $this->assertNull(reports_catalog::svg(null));
        $this->assertNull(reports_catalog::svg(['type' => 'bar', 'values' => [0, 0]]), 'Nothing to draw');
        $this->assertStringContainsString('<polyline', reports_catalog::svg(['type' => 'line', 'values' => [1, 2, 3]]));
        $this->assertSame(3, substr_count(reports_catalog::svg(['type' => 'bar', 'values' => [3, 2, 1]]), '<rect'));
        $this->assertStringContainsString('lcc-tile-accent', reports_catalog::svg(['type' => 'stack', 'values' => [5, 1]]));
    }
}
