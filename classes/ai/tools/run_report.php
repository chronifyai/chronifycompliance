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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;
use local_chronifycompliance\reportbuilder\local\entities\report_row;

/**
 * Tool: the headline figures and rows of one report, with filters.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_report extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'run_report';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Runs one report the asker can open, with its filters: its headline figures and its table rows as on  ' .
            'the page (people by name only), sorted by the report\'s own order. Period is 7, 30, 90 or 365 days.  ' .
            'Use list_reports first for the report id.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_REPORTS;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return [
            'report' => [self::TEXT, 'Report id from list_reports.', true],
            'period' => [self::INT, 'Days: 7, 30 (default), 90 or 365.', false, 'enum' => filters::PERIODS],
            'course' => [self::INT, 'Only this course.', false, 'min' => 1],
            'category' => [self::INT, 'Only this course category.', false, 'min' => 1],
            'search' => [self::TEXT, 'Words to search in the report\'s names.', false],
            'status' => [self::TEXT, 'People reports: only atrisk or notatrisk.', false, 'enum' => filters::STATUSES],
        ] + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        $report = report_registry::get_report($args['report']);
        if (!$report || !$report->allowed($context->scope) || !$report->is_available()) {
            return result::unavailable();
        }
        $values = ['period' => $args['period'] ?? filters::DEFAULT_PERIOD];
        if (!empty($args['course'])) {
            $context->course($args['course']);
            $values['course'] = $args['course'];
        }
        foreach (['category', 'search', 'status'] as $name) {
            if (isset($args[$name])) {
                $values[$name] = $args[$name];
            }
        }
        $filters = filters::from_array($values);
        $r = new result();
        foreach ($report->get_headlines($filters) as $h) {
            $r->figures[strip_tags((string) $h['label'])] = strip_tags((string) $h['value']);
        }
        if ($report->show_table()) {
            $def = $report->get_table($filters);
            $alias = 'dt';
            $fields = [];
            foreach ($def['columns'] as $c) {
                $fields[] = str_replace('{alias}', $alias, $c['field']) . ' AS col_' . $c['name'];
                foreach ($c['extra'] ?? [] as $name => $field) {
                    $fields[] = str_replace('{alias}', $alias, $field) . ' AS ' . $name;
                }
            }
            $from = '{' . $def['table'] . '} ' . $alias . ' ' . implode(' ', array_map(
                fn($j) => str_replace('{alias}', $alias, $j),
                $def['joins'] ?? []
            ));
            $where = !empty($def['where']) ? str_replace('{alias}', $alias, $def['where']) : '1 = 1';
            $byname = array_column($def['columns'], null, 'name');
            [$sort, $dir] = $def['sort'] ?? [$def['columns'][0]['name'], SORT_ASC];
            $order = str_replace('{alias}', $alias, $byname[$sort]['field']) . ($dir === SORT_DESC ? ' DESC' : ' ASC') . ",
                {$alias}.id";
            $limit = max(1, min(result::MAX_ROWS, (int) ($args['limit'] ?? result::PER_PAGE)));
            $total = (int) $DB->count_records_sql("SELECT COUNT(1) FROM {$from} WHERE {$where}", $def['params'] ?? []);
            $pages = max(1, (int) ceil($total / $limit));
            $page = max(1, min($pages, (int) ($args['page'] ?? 1)));
            $records = $DB->get_records_sql(
                "SELECT {$alias}.id AS dtrowid, " . implode(', ', $fields) . " FROM {$from} WHERE {$where} ORDER BY {$order}",
                $def['params'] ?? [],
                ($page - 1) * $limit,
                $limit
            );
            foreach ($records as $record) {
                $row = [];
                foreach ($def['columns'] as $c) {
                    $value = $record->{'col_' . $c['name']};
                    $title = strip_tags((string) $c['title']);
                    if ($c['type'] === base_report::PERSON) {
                        $row[$title] = $context->name((object) ['id' => (int) $value]);
                        continue;
                    }
                    $text = report_row::format($value, $c['type'], $record, $c);
                    $row[$title] = trim(html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES));
                }
                $r->rows[] = $row;
            }
            [$r->total, $r->page, $r->pages] = [$total, $page, $pages];
        }
        $r->figures = ['report' => $report->get_name(), 'period_days' => $filters->period] + $r->figures;
        $r->data_of($report->get_dataset());
        $r->source($report->get_name(), context::url('reports.php', ['report' => $report->get_id()] + $filters->to_params()));
        return $r;
    }
}
