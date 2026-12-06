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
use local_chronifycompliance\report\catalog_prefs;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;
use local_chronifycompliance\report\summary_store;
use local_chronifycompliance\report\template_store;
use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * Reports catalog: recently opened reports, pinned reports as large tiles, and every other report as a tile, sorted
 * by what needs a look, by use or by name. Reads the saved summaries only, never a report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reports_catalog implements renderable, templatable {
    /** @var string Page of the catalog and of each report. */
    public const URL = '/local/chronifycompliance/reports.php';

    /** @var string|null Sort asked for in the address, or null for the saved sort. */
    private ?string $sort;

    /**
     * Constructor.
     *
     * @param string|null $sort
     */
    public function __construct(?string $sort = null) {
        $this->sort = $sort;
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/reports_catalog';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $USER;
        $component = 'local_chronifycompliance';
        $prefs = catalog_prefs::get();
        $sort = in_array($this->sort, catalog_prefs::SORTS, true) ? $this->sort : $prefs['sort'];
        $data = summary_store::get();
        $reports = report_registry::get_allowed_reports();

        $pinned = [];
        foreach ($prefs['pins'] as $id) {
            if (!isset($reports[$id])) {
                continue;
            }
            $pinned[] = $this->tile($reports[$id], $data, true, (int) $USER->id);
        }

        $tiles = [];
        foreach ($reports as $id => $report) {
            if (!in_array($id, $prefs['pins'], true)) {
                $tiles[] = $this->tile($report, $data, false, (int) $USER->id) + [
                    'order' => $report->get_order(),
                    'used' => $prefs['used'][$id] ?? 0,
                ];
            }
        }
        if ($sort === catalog_prefs::SORT_AZ) {
            usort($tiles, fn($a, $b) => \core_text::strtolower($a['name']) <=> \core_text::strtolower($b['name']));
        } else if ($sort === catalog_prefs::SORT_USED) {
            usort($tiles, fn($a, $b) => [$b['used'], $a['order']] <=> [$a['used'], $b['order']]);
        } else {
            usort($tiles, fn($a, $b) => [$b['lookpercent'], $a['order']] <=> [$a['lookpercent'], $b['order']]);
        }
        $looks = array_values(array_filter($tiles, fn($t) => $t['look'] !== null));
        $quiet = array_values(array_filter($tiles, fn($t) => $t['look'] === null));
        $grouped = $sort === catalog_prefs::SORT_LOOK && $looks;

        $recent = [];
        foreach ($prefs['recent'] as $item) {
            if (!isset($reports[$item['report']])) {
                continue;
            }
            $report = $reports[$item['report']];
            $template = !empty($item['template']) ? template_store::get_template((int) $item['template'], (int) $USER->id) : null;
            $recent[] = [
                'name' => $template ? get_string('reports:recent:template', $component, ['report' => $report->get_name(),
                    'template' => format_string($template->name)]) : $report->get_name(),
                'url' => $template ? self::template_url($report, $template) : self::report_url($report),
                'when' => self::when((int) $item['time']),
            ];
        }

        $sorts = [];
        foreach (catalog_prefs::SORTS as $key) {
            $sorts[] = ['label' => get_string('reports:sort:' . $key, $component), 'active' => $key === $sort,
                'url' => (new moodle_url(self::URL, ['sort' => $key]))->out(false)];
        }

        if (!$data['time']) {
            \local_chronifycompliance\task\build_report_summaries::queue();
        }
        return [
            'dataage' => $data['time'] ? get_string('reports:catalog:dataage', $component, userdate(
                $data['time'],
                get_string('strftimedatetimeshort', 'langconfig')
            )) : get_string('reports:catalog:preparing', $component),
            'preparing' => !$data['time'],
            'learnerurl' => (new \moodle_url('/local/chronifycompliance/person.php'))->out(false),
            'learnersuggest' => (new \moodle_url('/local/chronifycompliance/person.php', ['suggest' => 1,
                'sesskey' => sesskey()]))->out(false),
            'courseurl' => (new \moodle_url('/local/chronifycompliance/course.php'))->out(false),
            'dashboardsurl' => (new \moodle_url(dash_gallery::URL))->out(false),
            'coursesuggest' => (new \moodle_url('/local/chronifycompliance/course.php', ['suggest' => 1,
                'sesskey' => sesskey()]))->out(false),
            'recent' => $recent,
            'hasrecent' => (bool) $recent,
            'pinned' => $pinned,
            'haspinned' => (bool) $pinned,
            'sorts' => $sorts,
            'grouped' => $grouped,
            'looks' => $looks,
            'lookcount' => count($looks),
            'quiet' => $grouped ? $quiet : $tiles,
            'quietcount' => count($quiet),
            'summaryline' => $looks ? get_string('reports:catalog:changed', $component, count($looks))
                : get_string('reports:catalog:allquiet', $component),
            'sesskey' => sesskey(),
            'actionurl' => (new moodle_url(self::URL))->out(false),
        ];
    }

    /**
     * Data of one tile.
     *
     * @param base_report $report
     * @param array $data See summary_store::get().
     * @param bool $pinned
     * @param int $userid
     * @return array
     */
    private function tile(base_report $report, array $data, bool $pinned, int $userid): array {
        $component = 'local_chronifycompliance';
        $id = $report->get_id();
        // The tiles' figures are the whole site's: a limited view shows the reports without them.
        $limited = \local_chronifycompliance\local\scope::for_user()->limited();
        $summary = $limited ? null : ($data['reports'][$id] ?? null);
        $look = $limited ? null : summary_store::look($report, $data);
        $templates = [];
        if ($pinned) {
            foreach (template_store::get_templates($userid, $id) as $t) {
                $templates[] = ['name' => format_string($t->name), 'url' => self::template_url($report, $t)];
            }
        }
        $ready = $limited || !empty($summary['ready']);
        $summary = !empty($summary['ready']) ? $summary : null;
        return [
            'id' => $id,
            'name' => $report->get_name(),
            'question' => $report->get_question(),
            'tag' => get_string('reports:tag:' . $report->get_tag(), $component),
            'url' => self::report_url($report),
            'pinned' => $pinned,
            'pinlabel' => get_string($pinned ? 'reports:unpin' : 'reports:pin', $component, $report->get_name()),
            'ready' => $ready,
            'loading' => $data['time'] && !$ready,
            'value' => $summary ? $summary['value'] : null,
            'label' => $summary ? $summary['label'] : null,
            'stats' => $summary ? $summary['stats'] : [],
            'chart' => $pinned && $summary ? self::svg($summary['chart'] ?? null) : null,
            'look' => $look['text'] ?? null,
            'lookpercent' => $look['percent'] ?? 0,
            'templates' => $templates,
            'hastemplates' => (bool) $templates,
        ];
    }

    /**
     * Address of a report.
     *
     * @param base_report $report
     * @return string
     */
    public static function report_url(base_report $report): string {
        return (new moodle_url(self::URL, ['report' => $report->get_id()]))->out(false);
    }

    /**
     * Address of a report opened with a saved template.
     *
     * @param base_report $report
     * @param \stdClass $template
     * @return string
     */
    private static function template_url(base_report $report, \stdClass $template): string {
        $filters = filters::from_array((array) $template->filters);
        return (new moodle_url(self::URL, ['report' => $report->get_id()] + $filters->to_params()))->out(false);
    }

    /**
     * Today, Yesterday or the day of the week, for Recently opened.
     *
     * @param int $time
     * @return string
     */
    private static function when(int $time): string {
        $component = 'local_chronifycompliance';
        $today = usergetmidnight(time());
        if ($time >= $today) {
            return get_string('reports:when:today', $component);
        }
        if ($time >= $today - DAYSECS) {
            return get_string('reports:when:yesterday', $component);
        }
        return userdate($time, get_string('strftimedateshort', 'langconfig'));
    }

    /**
     * A small chart for a pinned tile, drawn as SVG from the saved values; colours come from the plugin's palette.
     *
     * @param array|null $chart See summary_store.
     * @return string|null
     */
    public static function svg(?array $chart): ?string {
        $values = array_map('floatval', $chart['values'] ?? []);
        if (count($values) < 2 || max($values) <= 0) {
            return null;
        }
        $w = 440;
        $h = 90;
        $max = max(max($values), 1);
        $out = '';
        if ($chart['type'] === 'line' && count($values) > 1) {
            $points = [];
            $step = $w / (count($values) - 1);
            foreach ($values as $i => $v) {
                $points[] = round($i * $step, 1) . ',' . round($h - 4 - $v / $max * ($h - 10), 1);
            }
            [$lx, $ly] = explode(',', end($points));
            $out = '<line class="lcc-tile-base" vector-effect="non-scaling-stroke" x1="0" y1="' . ($h - 1) . '" x2="' . $w
                . '" y2="' . ($h - 1) . '"/>'
                . '<polyline class="lcc-tile-line" vector-effect="non-scaling-stroke" points="' . implode(' ', $points) . '"/>'
                . '<rect class="lcc-tile-accent lcc-tile-dot" x="' . ($lx - 7) . '" y="' . ($ly - 3.5) . '" width="7" height="7"/>';
        } else if ($chart['type'] === 'stack') {
            $total = array_sum($values) ?: 1;
            $x = 0;
            foreach (array_slice($values, 0, 4) as $i => $v) {
                $width = round($v / $total * $w, 1);
                $out .= '<rect class="lcc-tile-' . (['ink', 'accent', 'crit', 'grey'][$i]) . '" x="' . $x . '" y="' . ($h / 2 - 12)
                    . '" width="' . $width . '" height="24"/>';
                $x += $width;
            }
        } else {
            $n = count($values);
            $slot = $w / $n;
            foreach ($values as $i => $v) {
                $bh = round($v / $max * ($h - 4), 1);
                $out .= '<rect class="lcc-tile-' . ($i ? 'ink' : 'accent') . '" x="' . round($i * $slot, 1) . '" y="'
                    . round($h - $bh, 1) . '" width="' . round($slot * .62, 1) . '" height="' . $bh . '"/>';
            }
        }
        return '<svg class="lcc-tile-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true"'
            . ' focusable="false">' . $out . '</svg>';
    }
}
