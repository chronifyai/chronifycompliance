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

        $trend = $report->get_trend($this->filters);
        $chart = $trend ? null : $report->get_chart($this->filters);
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
            'headline' => $report->get_headline($this->filters),
            'trend' => $trend ? self::trend($trend) : null,
            'chart' => $chart ? $output->render(self::style_chart($chart)) : null,
            'table' => $table->output(),
            'showtable' => $report->show_table(),
            'extras' => $report->get_extras($this->filters),
        ];
    }

    /**
     * Geometry of the trend chart: a line with a soft fill, three grid lines and five day labels.
     *
     * @param array $trend From base_report::get_trend().
     * @return array Template data.
     */
    public static function trend(array $trend): array {
        $width = 1000;
        $height = 240;
        $values = array_values($trend['days']);
        $days = array_keys($trend['days']);
        $count = count($values);
        $top = max(1, max($values));
        $magnitude = 10 ** max(0, (int) floor(log10($top / 3)));
        foreach ([0.5, 1, 1.5, 2, 2.5, 3, 4, 5, 10] as $step) {
            if (3 * $step * $magnitude >= $top) {
                $top = (int) (3 * $step * $magnitude);
                break;
            }
        }
        $y = fn(float $value) => round($height - $value * $height / $top, 1);
        $points = [];
        foreach ($values as $i => $value) {
            $points[] = round($i * $width / ($count - 1), 1) . ',' . $y($value);
        }
        $grid = [];
        foreach ([1, 2, 3] as $i) {
            $value = $top * $i / 3;
            $grid[] = ['y' => $y($value), 'top' => round($y($value) / $height * 100, 2),
                'label' => $i < 3 ? base_report::number($value) : ''];
        }
        $labels = [];
        foreach (
            array_unique([0, (int) round(($count - 1) / 4), (int) round(($count - 1) / 2),
                (int) round(3 * ($count - 1) / 4), $count - 1]) as $i
        ) {
            $date = \DateTime::createFromFormat('Ymd', (string) $days[$i], \core_date::get_server_timezone_object());
            $labels[] = ['label' => userdate($date->getTimestamp(), get_string('report:trend:day', 'local_chronifycompliance'))];
        }
        $rows = [];
        foreach ($days as $i => $day) {
            $rows[] = ['day' => base_report::day_label((int) $day), 'value' => base_report::number($values[$i])];
        }
        $last = end($values);
        return [
            'title' => $trend['title'],
            'note' => $trend['note'],
            'serieslabel' => $trend['label'],
            'viewbox' => "0 0 {$width} {$height}",
            'points' => implode(' ', $points),
            'area' => "0,{$height} " . implode(' ', $points) . " {$width},{$height}",
            'grid' => $grid,
            'labels' => $labels,
            'lasttop' => round($y($last) / $height * 100, 2),
            'summary' => get_string('report:trend:summary', 'local_chronifycompliance', (object) [
                'title' => $trend['title'], 'min' => base_report::number(min($values)),
                'max' => base_report::number(max($values)), 'last' => base_report::number($last),
            ]),
            'rows' => $rows,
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
