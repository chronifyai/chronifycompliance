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

use core_reportbuilder\system_report_factory;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;
use local_chronifycompliance\reportbuilder\local\systemreports\report_table;
use moodle_url;
use renderer_base;

/**
 * Reports workspace: the list of reports and the open report, in the common layout (title, data age with Refresh
 * now, filters, headline numbers, one chart, detail table with exports), or the first load in progress.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_view implements \core\output\named_templatable, \renderable {
    /** @var base_report Open report. */
    protected base_report $report;
    /** @var filters Filters. */
    protected filters $filters;

    /**
     * Constructor.
     *
     * @param string $reportid Report to open; the first one when empty or unknown.
     * @param filters $filters
     */
    public function __construct(string $reportid, filters $filters) {
        $reports = report_registry::get_reports();
        $this->report = $reports[$reportid] ?? reset($reports);
        $this->filters = $filters;
    }

    /**
     * The open report.
     *
     * @return base_report
     */
    public function get_report(): base_report {
        return $this->report;
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/report_view';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $url = new moodle_url('/local/chronifycompliance/reports.php');
        $context = \context_system::instance();
        $report = $this->report;

        $list = [];
        foreach (report_registry::get_reports() as $id => $item) {
            $list[] = ['name' => $item->get_name(), 'active' => $id === $report->get_id(),
                'url' => (new moodle_url($url, ['report' => $id, 'period' => $this->filters->period]))->out(false)];
        }

        $offered = $report->get_filters();
        $filters = [];
        $periods = [];
        if (in_array('period', $offered, true)) {
            $params = ['report' => $report->get_id()] + $this->filters->to_array();
            foreach (filters::PERIODS as $days) {
                $label = $days === 365 ? get_string('reports:period:year', $component)
                    : get_string('reports:period:short', $component, $days);
                $periods[] = ['label' => $label, 'active' => $days === $this->filters->period,
                    'url' => (new moodle_url($url, ['period' => $days] + $params))->out(false)];
            }
        }
        if (in_array('category', $offered, true)) {
            $all = !$this->filters->categoryid;
            $options = [['value' => 0, 'label' => get_string('reports:all', $component), 'selected' => $all]];
            foreach (\core_course_category::make_categories_list() as $id => $name) {
                $options[] = ['value' => $id, 'label' => $name, 'selected' => (int) $id === $this->filters->categoryid];
            }
            $filters[] = ['name' => 'category', 'label' => get_string('category'), 'options' => $options];
        }

        $dataset = dataset_registry::get_dataset($report->get_dataset());
        $canrefresh = has_capability('local/chronifycompliance:runscan', $context);
        $data = [
            'reports' => $list,
            'id' => $report->get_id(),
            'name' => $report->get_name(),
            'description' => $report->get_description(),
            'dataage' => $output->render(new data_age($report->get_dataset(), null, $canrefresh)),
            'actionurl' => $url->out(false),
            'period' => $this->filters->period,
            'periods' => $periods,
            'filters' => $filters,
            'hasfilters' => (bool) $filters,
            'hascontrols' => $periods || $filters,
            'ready' => $report->is_ready(),
        ];
        $invite = invitation::for_page('reports', new moodle_url('https://chronifyai.com'));
        $data['invitation'] = $invite ? $output->render($invite) : null;

        if (!$data['ready']) {
            $progress = $dataset ? refresher::get_progress($dataset) : null;
            return $data + ['hasprogress' => $progress !== null, 'progress' => (int) $progress];
        }

        $chart = $report->get_chart($this->filters);
        $table = system_report_factory::create(
            report_table::class,
            $context,
            $component,
            '',
            0,
            ['report' => $report->get_id()] + $this->filters->to_array()
        );
        $exports = [];
        $download = new moodle_url('/reportbuilder/download.php', [
            'id' => $table->get_report_persistent()->get('id'),
            'parameters' => json_encode(['report' => $report->get_id()] + $this->filters->to_array()),
        ]);
        foreach (['csv', 'excel', 'pdf'] as $format) {
            $exports[] = ['label' => get_string('dataformat', 'dataformat_' . $format),
                'url' => (new moodle_url($download, ['download' => $format]))->out(false)];
        }
        return $data + [
            'exports' => $exports,
            'headlines' => $report->get_headlines($this->filters),
            'chart' => $chart ? $output->render(self::style_chart($chart)) : null,
            'table' => $table->output(),
            'showtable' => $report->show_table(),
            'extras' => $report->get_extras($this->filters),
        ];
    }

    /**
     * Ink lines and bars, in the plugin's style, whatever the theme's chart colours.
     *
     * @param \core\chart_base $chart
     * @return \core\chart_base
     */
    public static function style_chart(\core\chart_base $chart): \core\chart_base {
        $colours = ['#0d1117', '#8db600', '#c2300f', '#b9bec5'];
        foreach (array_values($chart->get_series()) as $i => $series) {
            $series->set_color($colours[$i % count($colours)]);
        }
        $chart->set_legend_options(['display' => count($chart->get_series()) > 1]);
        return $chart;
    }
}
