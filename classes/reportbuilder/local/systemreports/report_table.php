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

namespace local_chronifycompliance\reportbuilder\local\systemreports;

use core_reportbuilder\local\helpers\database;
use core_reportbuilder\system_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;
use local_chronifycompliance\reportbuilder\local\entities\report_row;

/**
 * Detail table of a ready report, with Report Builder's sorting, paging and exports (CSV, Excel, PDF and more).
 *
 * Report parameters: report (id), period, category, course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends system_report {
    /**
     * Build the table from the report's description.
     */
    protected function initialise(): void {
        $report = report_registry::get_report($this->get_parameter('report', '', PARAM_ALPHANUM));
        if (!$report) {
            throw new \moodle_exception('reports:unknown', 'local_chronifycompliance');
        }
        $json = $this->get_parameter('filters', '', PARAM_RAW);
        $filters = $json !== '' ? filters::from_array((array) json_decode($json, true)) : filters::from_array([
            'period' => $this->get_parameter('period', filters::DEFAULT_PERIOD, PARAM_INT),
            'category' => $this->get_parameter('category', 0, PARAM_INT),
            'course' => $this->get_parameter('course', 0, PARAM_INT),
        ]);
        $definition = $report->get_table($filters);

        $entity = (new report_row())->set_definition($definition);
        $alias = $entity->get_table_alias($definition['table']);
        $this->set_main_table($definition['table'], $alias);
        foreach ($definition['joins'] ?? [] as $join) {
            $entity->add_join(str_replace('{alias}', $alias, $join));
        }
        $this->add_entity($entity->initialise());

        if (!empty($definition['where'])) {
            [$where, $params] = self::rename_params(
                str_replace('{alias}', $alias, $definition['where']),
                $definition['params'] ?? []
            );
            $this->add_base_condition_sql($where, $params);
        }
        $this->add_columns_from_entities(array_map(fn($c) => 'report_row:' . $c['name'], $definition['columns']));
        if (!empty($definition['rowclass'])) {
            $this->add_base_fields(str_replace('{alias}', $alias, $definition['rowclass']) . ' AS lccrowclass');
        }
        if (!empty($definition['sort'])) {
            $this->set_initial_sort_column('report_row:' . $definition['sort'][0], $definition['sort'][1]);
        }
        $this->set_downloadable(true, clean_filename($report->get_name()));
    }

    /**
     * Give the report's named parameters names unique in Report Builder.
     *
     * @param string $sql
     * @param array $params
     * @return array [sql, params]
     */
    public static function rename_params(string $sql, array $params): array {
        $renamed = [];
        $names = array_keys($params);
        usort($names, fn($a, $b) => strlen($b) <=> strlen($a));
        foreach ($names as $name) {
            $new = database::generate_param_name();
            $sql = preg_replace('/:' . preg_quote($name, '/') . '\\b/', ':' . $new, $sql);
            $renamed[$new] = $params[$name];
        }
        return [$sql, $renamed];
    }

    /**
     * Row tint: completed in green, high risk in red (reports that define one).
     *
     * @param \stdClass $row
     * @return string
     */
    public function get_row_class(\stdClass $row): string {
        return (string) ($row->lccrowclass ?? '');
    }

    /**
     * Leaders, and the limited views the report is made for (cut to what they cover by the report's own conditions).
     *
     * @return bool
     */
    protected function can_view(): bool {
        $report = report_registry::get_report((string) $this->get_parameter('report', '', PARAM_ALPHANUM));
        return $report !== null && $report->allowed();
    }
}
