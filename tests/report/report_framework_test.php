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

use core_reportbuilder\system_report_factory;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\output\report_view;
use local_chronifycompliance\reportbuilder\local\systemreports\report_table;

#[\PHPUnit\Framework\Attributes\CoversClass(base_report::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(filters::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(report_table::class)]
/**
 * Tests of the report framework, with the Active users report.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\base_report
 * @covers \local_chronifycompliance\report\filters
 * @covers \local_chronifycompliance\report\report_registry
 * @covers \local_chronifycompliance\output\report_view
 * @covers \local_chronifycompliance\reportbuilder\local\systemreports\report_table
 */
final class report_framework_test extends \advanced_testcase {
    /**
     * Site totals for the last days.
     *
     * @param int[] $active Active users per day, oldest first, ending yesterday.
     */
    private function site_days(array $active): void {
        global $DB;
        $count = count($active);
        foreach ($active as $i => $users) {
            $day = activity::day_of(time() - ($count - $i) * DAYSECS);
            $DB->insert_record(activity::TABLE_SITEDAY, ['day' => $day, 'activeusers' => $users, 'events' => $users * 10,
                'logins' => $users, 'failedlogins' => 1, 'completions' => 0]);
            $DB->insert_record(activity::TABLE_ACTDAY, ['day' => $day, 'userid' => 100 + $i, 'courseid' => SITEID,
                'events' => 1]);
        }
        $DB->insert_record(refresher::TABLE, ['dataset' => 'activity', 'status' => 'idle', 'highwater' => 1,
            'timefinished' => time(), 'timemodified' => time()]);
    }

    /**
     * Filters keep only valid values and build course conditions.
     */
    public function test_filters(): void {
        $this->resetAfterTest();
        $filters = filters::from_array(['period' => 12, 'category' => -3, 'course' => 'x']);
        $this->assertSame(['period' => 30, 'category' => 0, 'course' => 0], $filters->to_array());
        $this->assertSame(['1 = 1', []], $filters->course_sql('c.id'));
        $this->assertSame(activity::day_of(time() - 6 * DAYSECS), filters::from_array(['period' => 7])->get_from_day());
        $category = $this->getDataGenerator()->create_category();
        [$sql, $params] = filters::from_array(['category' => $category->id])->course_sql('c.id');
        $this->assertStringContainsString('fcatpath', $sql);
        $this->assertSame($category->id, (string) $params['fcat']);
    }

    /**
     * Every report has a name, description, dataset and valid table.
     */
    public function test_registry(): void {
        $this->resetAfterTest();
        $reports = report_registry::get_reports();
        $this->assertSame('activeusers', array_key_first($reports));
        foreach ($reports as $report) {
            $this->assertNotEmpty($report->get_name());
            $this->assertNotEmpty($report->get_description());
            $this->assertNotNull(dataset_registry::get_dataset($report->get_dataset()));
            $table = $report->get_table(new filters());
            $this->assertNotEmpty($table['columns']);
        }
    }

    /**
     * Before the first load the report shows the first load in progress, with progress.
     */
    public function test_first_load(): void {
        global $PAGE, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $DB->insert_record(refresher::TABLE, ['dataset' => 'activity', 'status' => 'queued', 'highwater' => 0,
            'timefinished' => 0, 'timemodified' => time()]);
        $data = (new report_view('activeusers', new filters()))->export_for_template($PAGE->get_renderer('core'));
        $this->assertFalse($data['ready']);
        $this->assertArrayNotHasKey('headlines', $data);
    }

    /**
     * Active users: headlines, chart and the detail table with the period.
     */
    public function test_active_users(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/chronifycompliance/reports.php'));
        $this->site_days(array_merge(array_fill(0, 20, 5), [10, 20, 30]));

        $report = report_registry::get_report('activeusers');
        $week = filters::from_array(['period' => 7]);
        $headlines = $report->get_headlines($week);
        $this->assertSame('13', $headlines[0]['value'], 'Average of 5, 5, 5, 10, 20, 30: the period before today');
        $this->assertSame('6', $headlines[1]['value'], 'Distinct users in the last 7 days, today included');
        $this->assertSame('Up 150% on the period before', $headlines[0]['change'], '12.5 a day against 5 the week before');
        $this->assertSame('down', $headlines[1]['direction'], '6 people against 7 the week before');
        $this->assertSame(
            '30 people used the site on ' . userdate(time() - DAYSECS, '%A, %d %B'),
            $report->get_headline($week)
        );
        $trend = $report->get_trend($week);
        $this->assertCount(6, $trend['days'], 'Days from 6 days ago to yesterday');
        $drawn = report_view::trend($trend);
        $this->assertSame(0.0, $drawn['grid'][2]['y'], 'The top grid line is the rounded maximum, 30');
        $this->assertSame('10', $drawn['grid'][0]['label']);
        $this->assertSame('', $drawn['grid'][2]['label'], 'No label on the top line');
        $this->assertCount(6, $drawn['rows']);
        $this->assertStringEndsWith('1000,0', $drawn['points'], 'The last day is the highest');
        $chart = $report->get_chart($week);
        $this->assertCount(6, $chart->get_labels(), 'Days from 6 days ago to yesterday');

        $data = (new report_view('activeusers', $week))->export_for_template($PAGE->get_renderer('core'));
        $this->assertTrue($data['ready']);
        $this->assertSame('Active users', $data['name']);
        $active = array_values(array_filter($data['reports'], fn($r) => $r['active']));
        $this->assertSame('Active users', $active[0]['name']);
        $this->assertStringContainsString('Failed logins', $data['table']);
        $this->assertNotEmpty($data['trend'], 'Active users draws its own trend chart');
        $this->assertNull($data['chart']);
        $this->assertStringStartsWith('30 people', $data['headline']);
        $this->assertCount(3, $data['exports']);
        $this->assertStringContainsString('reportbuilder/download.php', $data['exports'][0]['url']);
        $this->assertStringContainsString('download=csv', $data['exports'][0]['url']);

        $table = system_report_factory::create(
            report_table::class,
            \context_system::instance(),
            'local_chronifycompliance',
            '',
            0,
            ['report' => 'activeusers', 'period' => 7]
        );
        $html = $table->output();
        $this->assertStringContainsString(base_report::day_label(activity::day_of(time() - DAYSECS)), $html);
        $this->assertStringNotContainsString(
            base_report::day_label(activity::day_of(time() - 10 * DAYSECS)),
            $html,
            'Outside the period'
        );
    }

    /**
     * Report parameters are renamed for Report Builder without touching longer names.
     */
    public function test_rename_params(): void {
        $this->resetAfterTest();
        [$sql, $params] = report_table::rename_params('a = :from AND b = :fromday', ['from' => 1, 'fromday' => 2]);
        $this->assertCount(2, $params);
        $this->assertStringNotContainsString(':from ', $sql . ' ');
        $values = [];
        foreach ($params as $name => $value) {
            $this->assertStringContainsString(':' . $name, $sql);
            $values[] = $value;
        }
        sort($values);
        $this->assertSame([1, 2], $values);
    }
}
