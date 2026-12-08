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

/**
 * Summaries behind the reports catalog: each report's headlines and chart values, saved by a task after the nightly
 * refresh so the catalog reads one setting and never runs a report. Keeps three weeks of the watched values to say
 * which reports changed since the week before.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary_store {
    /** @var string Plugin setting holding the summaries (JSON). */
    public const CONFIG = 'reportsummaries';
    /** @var int Days of watched values kept. */
    public const KEEP_DAYS = 21;
    /** @var int Change, in percent, that asks for a look. */
    public const LOOK_PERCENT = 10;
    /** @var int Points kept for line charts on the tiles. */
    public const LINE_POINTS = 30;
    /** @var int Bars kept for bar charts on the tiles. */
    public const BAR_POINTS = 8;

    /**
     * Summarise every report from the plugin's own tables and save it.
     *
     * @param int|null $now
     * @return array See get().
     */
    public static function build(?int $now = null): array {
        $now = $now ?? time();
        $filters = filters::from_array([]);
        $reports = [];
        $values = [];
        foreach (report_registry::get_reports() as $id => $report) {
            if (!$report->is_ready()) {
                $reports[$id] = ['ready' => false];
                continue;
            }
            try {
                $headlines = array_values($report->get_headlines($filters));
                $index = (int) ($report->get_watch()['index'] ?? 0);
                $watched = $headlines[$index] ?? ($headlines[0] ?? ['label' => '', 'value' => '']);
                $others = array_values(array_filter($headlines, fn($k) => $k !== $index, ARRAY_FILTER_USE_KEY));
                $stats = array_slice(array_merge([$watched], $others), 0, 3);
                $raw = self::raw((string) $watched['value']);
                $reports[$id] = [
                    'ready' => true,
                    'value' => (string) $watched['value'],
                    'label' => (string) $watched['label'],
                    'raw' => $raw,
                    'stats' => array_map(fn($h) => ['label' => (string) $h['label'], 'value' => (string) $h['value']], $stats),
                    'chart' => self::chart($report, $filters),
                ];
                if ($raw !== null) {
                    $values[$id] = $raw;
                }
            } catch (\Throwable $e) {
                debugging('Report summary failed for ' . $id . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
                $reports[$id] = ['ready' => false];
            }
        }
        $history = self::get()['history'];
        $history[gmdate('Ymd', $now)] = $values;
        krsort($history);
        $history = array_slice($history, 0, self::KEEP_DAYS, true);
        $data = ['time' => $now, 'reports' => $reports, 'history' => $history];
        set_config(self::CONFIG, json_encode($data), 'local_chronifycompliance');
        return $data;
    }

    /**
     * The saved summaries.
     *
     * @return array ['time' => int (0 before the first build), 'reports' => id => summary, 'history' => Ymd => id => value]
     */
    public static function get(): array {
        $data = json_decode((string) get_config('local_chronifycompliance', self::CONFIG), true);
        $data = is_array($data) ? $data : [];
        return [
            'time' => (int) ($data['time'] ?? 0),
            'reports' => (array) ($data['reports'] ?? []),
            'history' => (array) ($data['history'] ?? []),
        ];
    }

    /**
     * Whether a report changed enough since the week before to need a look.
     *
     * @param base_report $report
     * @param array $data See get().
     * @return array|null ['text' => why, 'percent' => size of the change], or null when it is quiet.
     */
    public static function look(base_report $report, array $data): ?array {
        $watch = $report->get_watch();
        $summary = $data['reports'][$report->get_id()] ?? null;
        if (!$watch || empty($summary['ready']) || !isset($summary['raw']) || !$data['time']) {
            return null;
        }
        $weekago = (int) gmdate('Ymd', $data['time'] - 7 * DAYSECS);
        $before = null;
        foreach ($data['history'] as $day => $values) {
            if ((int) $day <= $weekago && isset($values[$report->get_id()])) {
                $before = (float) $values[$report->get_id()];
                break;
            }
        }
        if ($before === null) {
            return null;
        }
        $now = (float) $summary['raw'];
        $up = $now > $before;
        if ($now == $before || ($up ? 'up' : 'down') !== $watch['bad']) {
            return null;
        }
        $component = 'local_chronifycompliance';
        if ($before <= 0) {
            return ['text' => get_string('reports:look:new', $component, ['label' => $summary['label'],
                'value' => $summary['value']]), 'percent' => 1000];
        }
        $percent = (int) round(abs($now - $before) / $before * 100);
        if ($percent < self::LOOK_PERCENT) {
            return null;
        }
        return ['text' => get_string('reports:look:' . ($up ? 'up' : 'down'), $component, ['label' => $summary['label'],
            'percent' => $percent]), 'percent' => $percent];
    }

    /**
     * The number in a formatted headline, in the smallest unit for sizes, or null when there is none.
     *
     * @param string $value For example 1,284 or 61% or 1.1 TB.
     * @return float|null
     */
    public static function raw(string $value): ?float {
        $sep = get_string('thousandssep', 'langconfig');
        $value = str_replace([$sep, ',', "\u{00A0}", "\u{202F}"], '', $value);
        $value = str_replace(get_string('decsep', 'langconfig'), '.', $value);
        if (!preg_match('/-?\d+(\.\d+)?/', $value, $m)) {
            return null;
        }
        $units = ['KB' => 1, 'MB' => 1024, 'GB' => 1024 ** 2, 'TB' => 1024 ** 3];
        foreach ($units as $unit => $factor) {
            if (stripos($value, $unit) !== false) {
                return (float) $m[0] * $factor;
            }
        }
        return (float) $m[0];
    }

    /**
     * The report's chart reduced for a tile: the first series' values and the kind of chart.
     *
     * @param base_report $report
     * @param filters $filters
     * @return array|null ['type' => line, bar or stack, 'values' => float[]], or null without a chart.
     */
    private static function chart(base_report $report, filters $filters): ?array {
        $trend = $report->get_trend($filters);
        if ($trend && !empty($trend['days'])) {
            return ['type' => 'line', 'values' => array_slice(
                array_map('floatval', array_values($trend['days'])),
                -self::LINE_POINTS
            )];
        }
        $chart = $report->get_chart($filters);
        if (!$chart || !$chart->get_series()) {
            return null;
        }
        $series = $chart->get_series();
        $values = array_map('floatval', array_values($series[0]->get_values()));
        if (count($values) < 2 && count($series) > 1) {
            // One value per series, for example one bar per file type.
            $values = array_map(fn($s) => (float) (array_values($s->get_values())[0] ?? 0), $series);
        }
        if (count($values) < 2) {
            return null;
        }
        if ($chart instanceof \core\chart_pie) {
            return ['type' => 'stack', 'values' => $values];
        }
        if ($chart instanceof \core\chart_line) {
            return ['type' => 'line', 'values' => array_slice($values, -self::LINE_POINTS)];
        }
        return ['type' => 'bar', 'values' => array_slice($values, 0, self::BAR_POINTS)];
    }
}
