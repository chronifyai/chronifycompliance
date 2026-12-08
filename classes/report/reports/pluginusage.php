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

namespace local_chronifycompliance\report\reports;

use local_chronifycompliance\data\datasets\plugins;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Plugin usage: which activity modules and blocks are used, in how many courses, and which installed ones nobody uses.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pluginusage extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'pluginusage';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 70;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_SITE;
    }

    /**
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 1, 'bad' => 'up'];
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'plugins';
    }

    /**
     * Filters offered.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return [];
    }
    /**
     * Site rows of the last pass.
     *
     * @return \stdClass[]
     */
    private function site_rows(): array {
        global $DB;
        return $DB->get_records_select(
            plugins::TABLE,
            'pass = :pass AND courseid = 0',
            ['pass' => $this->pass()],
            'courses DESC, instances DESC',
            'id, plugintype, plugin, courses, instances, hidden'
        );
    }

    /**
     * Plugins used, installed but unused, activities, hidden activities.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        $component = 'local_chronifycompliance';
        $rows = $this->site_rows();
        $used = array_filter($rows, fn($r) => (int) $r->courses > 0);
        $mods = array_filter($rows, fn($r) => $r->plugintype === 'mod');
        return [
            ['label' => get_string('report:pluginusage:used', $component), 'value' => self::number(count($used))],
            ['label' => get_string('report:pluginusage:unused', $component), 'value' => self::number(count($rows) - count($used))],
            ['label' => get_string('report:pluginusage:activities', $component),
                'value' => self::number(array_sum(array_column($mods, 'instances')))],
            ['label' => get_string('report:pluginusage:hidden', $component),
                'value' => self::number(array_sum(array_column($mods, 'hidden')))],
        ];
    }

    /**
     * The ten plugins used in most courses.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        $rows = array_slice(array_values(array_filter($this->site_rows(), fn($r) => (int) $r->courses > 0)), 0, 10);
        if (!$rows) {
            return null;
        }
        $chart = new \core\chart_bar();
        $chart->set_horizontal(true);
        $chart->set_title(get_string('report:pluginusage:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(
            get_string('report:pluginusage:col:courses', 'local_chronifycompliance'),
            array_map(fn($r) => (int) $r->courses, $rows)
        ));
        $chart->set_labels(array_map(fn($r) => \local_chronifycompliance\reportbuilder\local\entities\report_row::format(
            $r->plugintype . '_' . $r->plugin,
            self::PLUGIN
        ), $rows));
        return $chart;
    }

    /**
     * One row per installed (or once used) activity module and block.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        global $DB;
        $title = fn(string $name) => new \lang_string('report:pluginusage:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => plugins::TABLE,
            'where' => '{alias}.pass = :pass AND {alias}.courseid = 0',
            'params' => ['pass' => $this->pass()],
            'columns' => [
                ['name' => 'plugin', 'title' => $title('plugin'), 'type' => self::PLUGIN,
                    'field' => $DB->sql_concat('{alias}.plugintype', "'_'", '{alias}.plugin')],
                ['name' => 'plugintype', 'title' => $title('plugintype'), 'type' => self::TEXT, 'field' => '{alias}.plugintype'],
                ['name' => 'courses', 'title' => $title('courses'), 'type' => self::INT, 'field' => '{alias}.courses'],
                ['name' => 'instances', 'title' => $title('instances'), 'type' => self::INT, 'field' => '{alias}.instances'],
                ['name' => 'hidden', 'title' => $title('hidden'), 'type' => self::INT, 'field' => '{alias}.hidden'],
            ],
            'sort' => ['courses', SORT_DESC],
        ];
    }

    /**
     * Reports about the whole site are for leaders only.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [];
    }
}
