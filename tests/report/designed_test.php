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

use local_chronifycompliance\output\designed_table;

/**
 * Designed reports: the charts of the design boards, the table with pages, and the report specific filters.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\design
 * @covers \local_chronifycompliance\output\designed_table
 * @covers \local_chronifycompliance\report\filters
 */
final class designed_test extends \advanced_testcase {
    /**
     * The charts carry what the template draws: widths against the largest value, heights in pixels, the line's
     * points and the biggest drop.
     */
    public function test_charts(): void {
        $bars = design::hbars([['A', 50, '50'], ['B', 100, '100', 'accent']], 120)['hbars'];
        $this->assertSame(50.0, $bars['rows'][0]['width']);
        $this->assertSame('accent', $bars['rows'][1]['tone']);
        $this->assertSame('ink', $bars['rows'][0]['tone']);

        $cols = design::columns([['0-9', 100, 'pale'], ['10-19', 200, 'accent']], 200, [50, 'PASS 50%'])['columns'];
        $this->assertSame(176.0, $cols['cols'][1]['bar'], 'The tallest column leaves room for its value');
        $this->assertSame('PASS 50%', $cols['marker']['text']);

        $line = design::line([10, 20, 30], ['A', 'B'], 100)['line'];
        $this->assertStringStartsWith('0,', $line['points']);
        $this->assertStringContainsString('1000,', $line['points']);
        $this->assertCount(3, $line['grid']);

        $stack = design::stack([['Row', [3, 1]]], [['Yes', 'ink'], ['No', 'pale']])['stack'];
        $this->assertSame('75%', $stack['rows'][0]['share']);
        $this->assertSame(25.0, $stack['rows'][0]['segments'][1]['width']);

        $ranges = design::ranges([['Course', 7, 14, 35, 28, '14 DAYS']], 70, ['0', '70'], ['Range', 'Median', 'Expected']);
        $ranges = $ranges['ranges'];
        $this->assertTrue($ranges['rows'][0]['late'], 'The slower half goes past the expected time');
        $this->assertSame(40.0, $ranges['rows'][0]['expected']);

        $steps = design::steps([['One', 100], ['Two', 90], ['Three', 40], ['Four', 35]], 'STARTED', '{$a} STOPPED')['steps'];
        $this->assertTrue($steps['rows'][2]['big']);
        $this->assertSame('50 STOPPED', $steps['rows'][2]['delta']);
        $this->assertSame('crit', $steps['rows'][2]['tone']);
        $this->assertSame('STARTED', $steps['rows'][0]['delta']);
    }

    /**
     * Report specific filters travel in the address as x[name] and in templates.
     */
    public function test_extra_filters(): void {
        $f = filters::from_array(['extra' => ['teacher' => '12', 'scope' => 'k3', 'bad name!' => 'x', 'empty' => '']]);
        $this->assertSame(['badname' => 'x', 'scope' => 'k3', 'teacher' => '12'], $f->extra);
        $params = $f->to_params();
        $this->assertSame('12', $params['x[teacher]']);
        $this->assertSame($f->extra, filters::from_array($f->to_array())->extra);
    }

    /**
     * The Course or category dropdown and its condition.
     */
    public function test_scope(): void {
        global $DB;
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category();
        $sub = $this->getDataGenerator()->create_category(['parent' => $category->id]);
        $inside = $this->getDataGenerator()->create_course(['category' => $sub->id]);
        $outside = $this->getDataGenerator()->create_course();
        $select = design::scope_select(filters::from_array(['extra' => ['scope' => 'k' . $category->id]]));
        $chosen = array_values(array_filter($select['options'], fn($o) => $o['selected']));
        $this->assertSame('k' . $category->id, $chosen[0]['value']);
        $this->assertContains('c' . $inside->id, array_column($select['options'], 'value'));

        [$sql, $params] = design::scope_sql(filters::from_array(['extra' => ['scope' => 'k' . $category->id]]), 'c.id');
        $ids = $DB->get_fieldset_sql("SELECT c.id FROM {course} c WHERE {$sql}", $params);
        $this->assertSame([(int) $inside->id], array_map('intval', $ids), 'Subcategories count, other courses do not');
        [$sql] = design::scope_sql(filters::from_array([]), 'c.id');
        $this->assertSame('1 = 1', $sql);
        unset($outside);
    }

    /**
     * The table: sorted by a column on request, one page at a time, with links and coloured labels.
     */
    public function test_table(): void {
        global $DB;
        $this->resetAfterTest();
        for ($i = 1; $i <= 25; $i++) {
            $DB->insert_record('local_chronifycompliance_datasum', ['dataset' => 'demo', 'day' => 20260100 + $i,
                'metric' => $i % 2 ? 'odd' : 'even', 'value' => $i]);
        }
        $report = new class extends designed_report {
            /**
             * Id.
             *
             * @return string
             */
            public function get_id(): string {
                return 'demo';
            }

            /**
             * Order.
             *
             * @return int
             */
            public function get_order(): int {
                return 1;
            }

            /**
             * Dataset.
             *
             * @return string
             */
            public function get_dataset(): string {
                return 'activity';
            }

            /**
             * Board.
             *
             * @return string
             */
            public function get_board(): string {
                return 'RepDemo';
            }

            /**
             * Numbers.
             *
             * @param filters $filters
             * @return array
             */
            public function get_numbers(filters $filters): array {
                return [['label' => 'Rows', 'value' => '25', 'sub' => '', 'tone' => 'info']];
            }

            /**
             * Cards.
             *
             * @param filters $filters
             * @return array
             */
            public function get_cards(filters $filters): array {
                return [['ratio' => null, 'cards' => [['title' => 'T', 'sub' => '', 'note' => '',
                    'chart' => design::line([1, 2, 3], [])]]]];
            }

            /**
             * Table.
             *
             * @param filters $filters
             * @return array
             */
            public function get_table(filters $filters): array {
                return [
                    'table' => 'local_chronifycompliance_datasum',
                    'where' => "{alias}.dataset = :ds",
                    'params' => ['ds' => 'demo'],
                    'columns' => [
                        ['name' => 'metric', 'title' => 'Metric', 'field' => '{alias}.metric', 'type' => self::TEXT,
                            'tones' => ['odd' => 'warn'], 'link' => ['url' => '/course/view.php', 'param' => 'id',
                            'field' => '{alias}.value']],
                        ['name' => 'value', 'title' => 'Value', 'field' => '{alias}.value', 'type' => self::INT],
                        ['name' => 'days', 'title' => 'Days', 'field' => '{alias}.value', 'type' => self::TEXT,
                            'format' => fn($v) => self::amount($v, 'day'), 'right' => true],
                    ],
                    'sort' => ['value', SORT_DESC],
                ];
            }
        };
        $url = new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'demo']);
        $table = designed_table::export($report, filters::from_array([]), $url);
        $this->assertCount(designed_table::PER_PAGE, $table['rows']);
        $this->assertSame('25', $table['rows'][0]['cells'][1]['html'], 'The report sort: largest value first');
        $this->assertSame('25 days', $table['rows'][0]['cells'][2]['html']);
        $this->assertTrue($table['rows'][0]['cells'][2]['right']);
        $this->assertStringContainsString('course/view.php?id=25', $table['rows'][0]['cells'][0]['url']);
        $this->assertSame('Showing 1 to 20 of 25', $table['showing']);
        $this->assertTrue($table['head'][1]['sorted']);
        $this->assertSame('descending', $table['head'][1]['ariasort']);
        $this->assertNotNull($table['next']);

        $table = designed_table::export($report, filters::from_array([]), $url, 'value', 'asc', 1);
        $this->assertCount(5, $table['rows']);
        $this->assertSame('21', $table['rows'][0]['cells'][1]['html']);
        $this->assertSame('Showing 21 to 25 of 25', $table['showing']);
        $this->assertNull($table['next']);

        $table = designed_table::export($report, filters::from_array([]), $url, 'nonsense', 'asc');
        $this->assertSame('25', $table['rows'][0]['cells'][1]['html'], 'Unknown columns fall back to the report sort');
        $this->assertSame([['label' => 'Rows', 'value' => '25']], $report->get_headlines(filters::from_array([])));
        $this->assertSame('line', $report->get_tile_chart(filters::from_array([]))['type']);
    }
}
