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

use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\reportbuilder\local\entities\report_row;
use moodle_url;

/**
 * The table of a designed report, drawn as its design board draws it: sortable column names with an arrow, rows with
 * the first column linked, numbers on the right, labels in colour, and Showing 1 to 20 of N with pages. Reads the
 * same table definition (get_table()) the exports use, from the plugin's own tables, one page at a time.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class designed_table {
    /** @var int Rows per page. */
    public const PER_PAGE = 20;
    /** @var string[] Column types shown on the right. */
    private const RIGHT = [base_report::INT, base_report::PERCENT, base_report::BYTES, base_report::SECONDS];

    /**
     * Template data of the table.
     *
     * @param base_report $report
     * @param filters $filters
     * @param moodle_url $url Address of the report with its filters.
     * @param string $sort Column name asked for, or '' for the report's own sort.
     * @param string $dir asc or desc.
     * @param int $page From 0.
     * @return array
     */
    public static function export(
        base_report $report,
        filters $filters,
        moodle_url $url,
        string $sort = '',
        string $dir = '',
        int $page = 0
    ): array {
        global $DB;
        $def = $report->get_table($filters);
        $columns = $def['columns'];
        $byname = array_column($columns, null, 'name');
        [$defaultsort, $defaultdir] = $def['sort'] ?? [$columns[0]['name'], SORT_ASC];
        if (!isset($byname[$sort]) || !($byname[$sort]['sortable'] ?? true)) {
            $sort = $defaultsort;
            $dir = $defaultdir === SORT_DESC ? 'desc' : 'asc';
        }
        $dir = $dir === 'desc' ? 'desc' : 'asc';

        $alias = 'dt';
        $fields = [];
        foreach ($columns as $c) {
            // Columns are read under a prefixed alias: some names (drop, last) are reserved words in MySQL.
            $fields[] = str_replace('{alias}', $alias, $c['field']) . ' AS col_' . $c['name'];
            foreach ($c['extra'] ?? [] as $name => $field) {
                $fields[] = str_replace('{alias}', $alias, $field) . ' AS ' . $name;
            }
            if (!empty($c['link'])) {
                $fields[] = str_replace('{alias}', $alias, $c['link']['field']) . ' AS link_' . $c['name'];
            }
        }
        $from = '{' . $def['table'] . '} ' . $alias . ' ' . implode(' ', array_map(
            fn($j) => str_replace('{alias}', $alias, $j),
            $def['joins'] ?? []
        ));
        $where = !empty($def['where']) ? str_replace('{alias}', $alias, $def['where']) : '1 = 1';
        $params = $def['params'] ?? [];
        $total = (int) $DB->count_records_sql("SELECT COUNT(1) FROM {$from} WHERE {$where}", $params);
        $order = str_replace('{alias}', $alias, $byname[$sort]['field']) . ' ' . strtoupper($dir) . ', ' . $alias . '.id';
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(0, $page), $pages - 1);
        $records = $DB->get_records_sql(
            'SELECT ' . $alias . '.id AS dtrowid, ' . implode(', ', $fields) . " FROM {$from} WHERE {$where} ORDER BY {$order}",
            $params,
            $page * self::PER_PAGE,
            self::PER_PAGE
        );

        $head = [];
        foreach ($columns as $c) {
            $sorted = $c['name'] === $sort;
            $head[] = [
                'title' => $c['title'],
                'right' => self::is_right($c),
                'sortable' => $c['sortable'] ?? true,
                'sorted' => $sorted,
                'ariasort' => $sorted ? ($dir === 'desc' ? 'descending' : 'ascending') : null,
                'arrow' => $sorted ? ($dir === 'desc' ? "\u{25BC}" : "\u{25B2}") : "\u{2195}",
                'url' => (new moodle_url($url, ['tsort' => $c['name'], 'tdir' => $sorted && $dir === 'desc' ? 'asc' : 'desc']))
                    ->out(false),
            ];
        }
        $rows = [];
        foreach ($records as $record) {
            $cells = [];
            foreach ($columns as $c) {
                $value = $record->{'col_' . $c['name']};
                $text = report_row::format($value, $c['type'], $record, $c);
                $link = null;
                if (!empty($c['link']) && !empty($record->{'link_' . $c['name']})) {
                    $param = [$c['link']['param'] => $record->{'link_' . $c['name']}] + ($c['link']['params'] ?? []);
                    $link = (new moodle_url($c['link']['url'], $param))->out(false);
                }
                $tone = null;
                if (!empty($c['tones'])) {
                    $tone = $c['tones'][(string) $value] ?? null;
                }
                $cells[] = ['html' => $text, 'url' => $link, 'tone' => $tone, 'right' => self::is_right($c)];
            }
            $rows[] = ['cells' => $cells];
        }

        $pagelinks = [];
        foreach (self::page_window($page, $pages) as $p) {
            $pagelinks[] = ['label' => $p + 1, 'active' => $p === $page,
                'url' => (new moodle_url($url, ['tsort' => $sort, 'tdir' => $dir, 'tpage' => $p]))->out(false)];
        }
        $component = 'local_chronifycompliance';
        $at = fn($p) => (new moodle_url($url, ['tsort' => $sort, 'tdir' => $dir, 'tpage' => $p]))->out(false);
        return [
            'head' => $head,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'showing' => $total ? get_string('design:showing', $component, [
                'from' => base_report::number($page * self::PER_PAGE + 1),
                'to' => base_report::number(min($total, ($page + 1) * self::PER_PAGE)),
                'total' => base_report::number($total),
            ]) : get_string('design:norows', $component),
            'pages' => $pagelinks,
            'prev' => $page > 0 ? $at($page - 1) : null,
            'next' => $page < $pages - 1 ? $at($page + 1) : null,
        ];
    }

    /**
     * Whether a column is shown on the right (numbers).
     *
     * @param array $column
     * @return bool
     */
    private static function is_right(array $column): bool {
        return (bool) ($column['right'] ?? in_array($column['type'], self::RIGHT, true));
    }

    /**
     * Up to five page numbers around the current page.
     *
     * @param int $page
     * @param int $pages
     * @return int[]
     */
    private static function page_window(int $page, int $pages): array {
        $start = max(0, min($page - 2, $pages - 5));
        return range($start, min($pages - 1, $start + 4));
    }
}
