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
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\profile_fields;
use local_chronifycompliance\report\report_registry;
use local_chronifycompliance\reportbuilder\local\systemreports\report_table;
use moodle_url;
use renderer_base;

/**
 * Reports workspace: the list of reports and the open report, in the common layout (title, data age with Refresh
 * now, filters, headline numbers, one chart, detail table with exports), or the first load in progress.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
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
        $reports = report_registry::get_allowed_reports();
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
        return $this->report instanceof designed_report ? 'local_chronifycompliance/report_designed'
            : 'local_chronifycompliance/report_view';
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

        // The switcher lists pinned reports first, then the rest by name.
        $pins = \local_chronifycompliance\report\catalog_prefs::get()['pins'];
        $list = [];
        foreach (report_registry::get_allowed_reports() as $id => $item) {
            $list[] = ['name' => $item->get_name(), 'active' => $id === $report->get_id(),
                'pinned' => in_array($id, $pins, true),
                'url' => (new moodle_url($url, ['report' => $id, 'period' => $this->filters->period]))->out(false)];
        }
        usort($list, fn($a, $b) => [!$a['pinned'], \core_text::strtolower($a['name'])]
            <=> [!$b['pinned'], \core_text::strtolower($b['name'])]);
        $pinned = in_array($report->get_id(), $pins, true);

        $offered = $report->get_filters();
        $filters = [];
        $periods = [];
        if (in_array('period', $offered, true)) {
            $params = ['report' => $report->get_id()] + $this->filters->to_params();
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
            $categorylist = \local_chronifycompliance\local\scope::for_user()->filter_categories(
                \core_course_category::make_categories_list()
            );
            foreach ($categorylist as $id => $name) {
                $options[] = ['value' => $id, 'label' => $name, 'selected' => (int) $id === $this->filters->categoryid];
            }
            $filters[] = ['name' => 'category', 'label' => get_string('category'), 'options' => $options];
        }

        $people = in_array('people', $offered, true) ? $this->export_people_filters($report, $url) : null;

        $dataset = dataset_registry::get_dataset($report->get_dataset());
        $canrefresh = has_capability('local/chronifycompliance:runscan', $context);
        $data = [
            'reports' => $list,
            'catalogurl' => $url->out(false),
            'tag' => get_string('reports:tag:' . $report->get_tag(), $component),
            'pinned' => $pinned,
            'pinlabel' => get_string($pinned ? 'reports:unpin' : 'reports:pin', $component, $report->get_name()),
            'sesskey' => sesskey(),
            'returnto' => 'report',
            'id' => $report->get_id(),
            'name' => $report->get_name(),
            'description' => $report->get_description(),
            'dataage' => $output->render(new data_age($report->get_dataset(), null, $canrefresh)),
            'actionurl' => $url->out(false),
            'period' => $this->filters->period,
            'periods' => $periods,
            'filters' => $filters,
            'hasfilters' => (bool) $filters,
            'hascontrols' => ($periods || $filters) && !$people,
            'people' => $people,
            'ready' => $report->is_ready(),
        ];
        $invite = invitation::for_page('reports', new moodle_url('https://chronifyai.com'));
        $data['invitation'] = $invite ? $output->render($invite) : null;

        if (!$data['ready']) {
            $progress = $dataset ? refresher::get_progress($dataset) : null;
            return $data + ['hasprogress' => $progress !== null, 'progress' => (int) $progress];
        }

        $table = system_report_factory::create(
            report_table::class,
            $context,
            $component,
            '',
            0,
            ['report' => $report->get_id(), 'filters' => json_encode($this->filters->to_array())]
        );
        $exports = [];
        $download = new moodle_url('/reportbuilder/download.php', [
            'id' => $table->get_report_persistent()->get('id'),
            'parameters' => json_encode(['report' => $report->get_id(), 'filters' => json_encode($this->filters->to_array())]),
        ]);
        foreach (['csv', 'excel', 'pdf'] as $format) {
            $exports[] = ['label' => get_string('dataformat', 'dataformat_' . $format),
                'url' => (new moodle_url($download, ['download' => $format]))->out(false)];
        }
        if ($report instanceof designed_report) {
            return array_merge($data, ['exports' => $exports], $this->export_designed($report, $output));
        }
        $trend = $report->get_trend($this->filters);
        $chart = $trend ? null : $report->get_chart($this->filters);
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
     * The page of a designed report, as its design board: headline sentence, dropdown filters, four numbers, cards
     * and the table.
     *
     * @param designed_report $report
     * @param renderer_base $output
     * @return array
     */
    private function export_designed(designed_report $report, renderer_base $output): array {
        $f = $this->filters;
        $url = new moodle_url('/local/chronifycompliance/reports.php', ['report' => $report->get_id()] + $f->to_params());
        $selects = [];
        foreach ($report->get_selects($f) as $select) {
            $selects[] = $select + ['id' => 'lcc-dsel-' . $select['name'], 'field' => 'x[' . $select['name'] . ']'];
        }
        // The dropdowns submit the other filters as they are.
        $hidden = [];
        foreach ($f->to_params() as $name => $value) {
            $chosen = array_map(fn($s) => 'x[' . $s['name'] . ']', $selects);
            if (!in_array($name, $chosen, true)) {
                $hidden[] = ['name' => $name, 'value' => $value];
            }
        }
        $lead = $report->get_lead_panel($f);
        $rows = [];
        foreach ($report->get_cards($f) as $row) {
            $rows[] = ['ratio' => $row['ratio'] ?? null, 'two' => count($row['cards']) > 1, 'cards' => $row['cards']];
        }
        return [
            'headline' => $report->get_headline($f),
            'periods' => $report->has_period() ? $this->periods($report) : [],
            'selects' => $selects,
            'hidden' => $hidden,
            'hascontrols' => $report->has_period() || $selects,
            'numbers' => $numbers = $report->get_numbers($f),
            'numbercount' => count($numbers),
            'cardrows' => $rows,
            'leadpanel' => $lead ? $output->render_from_template($lead[0], $lead[1]) : null,
            'designedtable' => !$report->has_table() ? null : designed_table::export(
                $report,
                $f,
                $url,
                optional_param('tsort', '', PARAM_ALPHANUMEXT),
                optional_param('tdir', '', PARAM_ALPHA),
                optional_param('tpage', 0, PARAM_INT)
            ),
        ];
    }

    /**
     * Period choices of a report.
     *
     * @param base_report $report
     * @return array[]
     */
    private function periods(base_report $report): array {
        $component = 'local_chronifycompliance';
        $url = new moodle_url('/local/chronifycompliance/reports.php');
        $params = ['report' => $report->get_id()] + $this->filters->to_params();
        $periods = [];
        foreach (filters::PERIODS as $days) {
            $label = $days === 365 ? get_string('reports:period:year', $component)
                : get_string('reports:period:short', $component, $days);
            $periods[] = ['label' => $label, 'active' => $days === $this->filters->period,
                'url' => (new moodle_url($url, ['period' => $days] + $params))->out(false)];
        }
        return $periods;
    }

    /**
     * Filter bar of the reports about people: search, course or category, profile fields, status, and templates.
     *
     * @param \local_chronifycompliance\report\base_report $report
     * @param moodle_url $url
     * @return array
     */
    private function export_people_filters(\local_chronifycompliance\report\base_report $report, moodle_url $url): array {
        global $DB, $USER;
        $component = 'local_chronifycompliance';
        $f = $this->filters;
        $offered = $report->get_filters();
        $base = ['report' => $report->get_id()];
        $pass = \local_chronifycompliance\data\dataset::get_complete_pass('people');

        $courses = [];
        if (in_array('courses', $offered, true)) {
            $records = \local_chronifycompliance\local\scope::for_user()->filter_courses(
                $DB->get_records_select_menu('course', 'id <> :site', ['site' => SITEID], 'fullname', 'id, fullname')
            );
            foreach ($records as $id => $name) {
                $courses[] = ['value' => $id, 'label' => format_string($name, true, ['context' => \context_system::instance()]),
                    'selected' => in_array((int) $id, $f->courses, true)];
            }
        }
        $categories = [];
        $categorylist = \local_chronifycompliance\local\scope::for_user()->filter_categories(
            \core_course_category::make_categories_list()
        );
        foreach ($categorylist as $id => $name) {
            $categories[] = ['value' => $id, 'label' => $name, 'selected' => in_array((int) $id, $f->categories, true)];
        }

        $known = profile_fields::get_fields();
        $active = [];
        foreach ($f->profile as $key => $values) {
            $options = [];
            foreach (profile_fields::get_values($key, $pass) as $value => $label) {
                $options[] = ['value' => $value, 'label' => $label, 'selected' => in_array((string) $value, $values, true)];
            }
            foreach ($values as $value) {
                if (!in_array($value, array_column($options, 'value'), true)) {
                    $options[] = ['value' => $value, 'label' => s($value), 'selected' => true];
                }
            }
            $params = $f->to_params();
            $remove = new moodle_url($url, $base + $params + ['removefield' => $key]);
            $active[] = ['key' => $key, 'label' => $known[$key]['label'], 'options' => $options,
                'removeurl' => $remove->out(false)];
        }
        $groups = [];
        foreach ([profile_fields::STANDARD, profile_fields::CUSTOM] as $group) {
            $fields = [];
            foreach ($known as $key => $field) {
                if ($field['group'] === $group && !isset($f->profile[$key])) {
                    $fields[] = ['key' => $key, 'label' => $field['label']];
                }
            }
            if ($fields) {
                $groups[] = ['label' => get_string('filters:fields:' . $group, $component), 'fields' => $fields];
            }
        }

        $statuses = [];
        if (in_array('status', $offered, true)) {
            foreach (array_merge([''], \local_chronifycompliance\report\filters::STATUSES) as $status) {
                $statuses[] = ['value' => $status, 'selected' => $status === $f->status,
                    'label' => get_string('filters:status:' . ($status ?: 'all'), $component)];
            }
        }

        $paces = [];
        if (in_array('pace', $offered, true)) {
            $current = (string) ($f->extra['pace'] ?? '');
            $paces[] = ['value' => '', 'label' => get_string('filters:pace:all', $component), 'selected' => $current === ''];
            foreach (['fast', 'ontime', 'slow'] as $pace) {
                $paces[] = ['value' => $pace, 'label' => get_string('time:pace:' . $pace, $component),
                    'selected' => $current === $pace];
            }
        }

        $templates = [];
        foreach (\local_chronifycompliance\report\template_store::get_templates((int) $USER->id, $report->get_id()) as $t) {
            $applied = \local_chronifycompliance\report\filters::from_array($t->filters + ['period' => $f->period]);
            $templates[] = [
                'id' => $t->id,
                'name' => s($t->name),
                'url' => (new moodle_url($url, $base + $applied->to_params()))->out(false),
                'active' => \local_chronifycompliance\report\template_store::matches($t, $f),
            ];
        }

        $short = function (array $labels) use ($component): string {
            $labels = array_values($labels);
            if (count($labels) <= 2) {
                return implode(', ', $labels);
            }
            return get_string('filters:andmore', $component, (object) ['first' => implode(', ', array_slice($labels, 0, 2)),
                'more' => count($labels) - 2]);
        };
        $summary = [];
        if ($courses || $f->showby === 'category') {
            $summary[] = ['label' => get_string('filters:showby', $component),
                'value' => get_string('filters:showby:' . $f->showby, $component)];
            $chosen = $f->showby === 'course' ? array_filter($courses, fn($c) => $c['selected'])
                : array_filter($categories, fn($c) => $c['selected']);
            $summary[] = ['label' => get_string($f->showby === 'course' ? 'filters:courses' : 'filters:categories', $component),
                'value' => $chosen ? $short(array_column($chosen, 'label')) : get_string('reports:all', $component)];
        }
        foreach ($active as $field) {
            $chosen = array_filter($field['options'], fn($o) => $o['selected']);
            $summary[] = ['label' => $field['label'],
                'value' => $chosen ? $short(array_column($chosen, 'label')) : get_string('filters:anyvalue', $component)];
        }
        if ($f->search !== '') {
            $summary[] = ['label' => get_string('filters:search', $component), 'value' => s($f->search)];
        }
        if (!empty($f->extra['pace'])) {
            $summary[] = ['label' => get_string('filters:pace', $component),
                'value' => get_string('time:pace:' . clean_param($f->extra['pace'], PARAM_ALPHA), $component)];
        }
        if ($f->status !== '') {
            $summary[] = ['label' => get_string('filters:status', $component),
                'value' => get_string('filters:status:' . $f->status, $component)];
        }

        return [
            'summary' => $summary,
            'search' => $f->search,
            'bycourse' => $f->showby === 'course',
            'showcourses' => (bool) $courses,
            'courses' => $courses,
            'categories' => $categories,
            'fields' => $active,
            'hasfields' => (bool) $active,
            'fieldgroups' => $groups,
            'canadd' => (bool) $groups,
            'statuses' => $statuses,
            'hasstatus' => (bool) $statuses,
            'paces' => $paces,
            'haspace' => (bool) $paces,
            'period' => $f->period,
            'templates' => $templates,
            'hastemplates' => (bool) $templates,
            'filtersjson' => json_encode($f->get_people_filters()),
            'sesskey' => sesskey(),
            'reportid' => $report->get_id(),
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
     * Charts in the plugin's colors, whatever the theme's chart colours: the accent of the Plugin colors setting
     * first, then ink, red and grey. A pie gets one colour per slice, with a legend. A series that already has a
     * colour (failures in red) keeps it.
     *
     * @param \core\chart_base $chart
     * @return \core\chart_base
     */
    public static function style_chart(\core\chart_base $chart): \core\chart_base {
        $colours = \local_chronifycompliance\local\palette::chart_colours();
        $series = array_values($chart->get_series());
        if ($chart instanceof \core\chart_pie) {
            foreach ($series as $one) {
                $count = count($one->get_values());
                $one->set_colors(array_map(fn($i) => $colours[$i % count($colours)], range(0, max(0, $count - 1))));
            }
            $chart->set_legend_options(['display' => true]);
            return $chart;
        }
        foreach ($series as $i => $one) {
            // A report may give a series its own meaning colour (failures in red); the others follow the palette.
            if ($one->get_color() === null) {
                $one->set_color($colours[$i % count($colours)]);
            }
        }
        $chart->set_legend_options(['display' => count($series) > 1]);
        return $chart;
    }
}
