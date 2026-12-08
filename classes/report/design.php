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
 * The charts of the design boards, as template data for local_chronifycompliance/report_designed: horizontal bars,
 * columns with a marker line, a line with a shaded area, stacked bars with a legend, ranges with a median and an
 * expected time, and the course steps of Drop off points. Also the Course or category dropdown most reports share.
 *
 * Tones: accent (the plugin's accent colour), ink, warn, crit, pale.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class design {
    /** @var int Width of the line chart's coordinate space. */
    public const LINE_WIDTH = 1000;
    /** @var int Courses offered in the Course or category dropdown; more sites choose by category. */
    public const MAX_SCOPE_COURSES = 300;

    /**
     * Horizontal bars: a label, a bar against the largest value, and the value.
     *
     * @param array[] $rows Each: [label, value, display, tone].
     * @param int $labelwidth Pixels.
     * @return array
     */
    public static function hbars(array $rows, int $labelwidth = 150): array {
        $max = max(array_merge([0], array_map(fn($r) => (float) $r[1], $rows))) ?: 1;
        return ['hbars' => [
            'labelwidth' => $labelwidth,
            'rows' => array_map(fn($r) => [
                'label' => $r[0],
                'raw' => (float) $r[1],
                'width' => round((float) $r[1] / $max * 100, 1),
                'display' => $r[2],
                'tone' => $r[3] ?? 'ink',
            ], $rows),
        ]];
    }

    /**
     * Columns with their value above and a label below, and an optional dashed marker line (for example the pass mark).
     *
     * @param array[] $cols Each: [label, value, tone].
     * @param int $height Pixels.
     * @param array|null $marker [left (percent of the width), text].
     * @return array
     */
    public static function columns(array $cols, int $height = 180, ?array $marker = null): array {
        $max = max(array_merge([0], array_map(fn($c) => (float) $c[1], $cols))) ?: 1;
        return ['columns' => [
            'height' => $height,
            'cols' => array_map(fn($c) => [
                'label' => $c[0],
                'raw' => (float) $c[1],
                'display' => base_report::number($c[1]),
                'bar' => round((float) $c[1] / $max * ($height - 24)),
                'tone' => $c[2] ?? 'ink',
            ], $cols),
            'marker' => $marker ? ['left' => round($marker[0], 1), 'text' => $marker[1]] : null,
        ]];
    }

    /**
     * A line over a shaded area, with grid lines at a quarter, half and three quarters and a square on the last value.
     *
     * @param float[] $values
     * @param string[] $labels Spread under the chart.
     * @param int $height Pixels.
     * @param array|null $compare A second line, dashed, at the same points (null where unknown), with legend: [values,
     *     name of this line, name of the second line].
     * @return array
     */
    public static function line(array $values, array $labels, int $height = 180, ?array $compare = null): array {
        $values = array_values(array_map('floatval', $values));
        if (count($values) < 2) {
            $values = array_pad($values, 2, $values[0] ?? 0.0);
        }
        $others = $compare ? array_values($compare[0]) : [];
        $max = (max(array_merge($values, array_filter($others, fn($v) => $v !== null))) ?: 1) * 1.15;
        $w = self::LINE_WIDTH;
        $points = [];
        foreach ($values as $i => $v) {
            $points[] = round($i * $w / (count($values) - 1), 1) . ',' . round($height - $v * $height / $max, 1);
        }
        $comparepoints = [];
        foreach ($others as $i => $v) {
            if ($v !== null && $i < count($values)) {
                $comparepoints[] = round($i * $w / (count($values) - 1), 1) . ',' . round($height - $v * $height / $max, 1);
            }
        }
        return ['line' => [
            'dashedpoints' => count($comparepoints) > 1 ? implode(' ', $comparepoints) : null,
            'dashedlegend' => count($comparepoints) > 1 ? ['this' => $compare[1], 'other' => $compare[2]] : null,
            'height' => $height,
            'width' => $w,
            'values' => $values,
            'points' => implode(' ', $points),
            'area' => '0,' . $height . ' ' . implode(' ', $points) . ' ' . $w . ',' . $height,
            'grid' => array_map(fn($g) => ['y' => round($height * $g, 1)], [.25, .5, .75]),
            'lasttop' => round($height - end($values) * $height / $max, 1),
            'labels' => array_map(fn($l) => ['label' => $l], $labels),
        ]];
    }

    /**
     * Stacked bars, one per row, with the first part's share on the right and a legend.
     *
     * @param array[] $rows Each: [label, parts (numbers, in legend order)].
     * @param array[] $legend Each: [name, tone].
     * @return array
     */
    public static function stack(array $rows, array $legend): array {
        $out = [];
        foreach ($rows as [$label, $parts]) {
            $total = array_sum($parts) ?: 1;
            $segments = [];
            foreach (array_values($parts) as $i => $part) {
                $segments[] = ['width' => round($part / $total * 100, 2), 'tone' => $legend[$i][1], 'name' => $legend[$i][0]];
            }
            $out[] = ['label' => $label, 'segments' => $segments, 'share' => round($parts[0] / $total * 100) . '%'];
        }
        return ['stack' => [
            'rows' => $out,
            'legend' => array_map(fn($l) => ['name' => $l[0], 'tone' => $l[1]], $legend),
        ]];
    }

    /**
     * Ranges on a day scale: the middle half of learners as a bar, the median as a tick (red when the slower learners
     * of the middle half are past the expected time) and the expected time as a dashed line, with an axis and a legend.
     *
     * @param array[] $rows Each: [label, low, median, high, expected or null, display].
     * @param float $scale Largest value on the axis.
     * @param string[] $ticks Axis labels, spread evenly.
     * @param string[] $legend Names of the bar, the median and the expected time.
     * @return array
     */
    public static function ranges(array $rows, float $scale, array $ticks, array $legend): array {
        $pos = fn($v) => round(min((float) $v, $scale) / ($scale ?: 1) * 100, 1);
        return ['ranges' => [
            'rows' => array_map(fn($r) => [
                'label' => $r[0],
                'left' => $pos($r[1]),
                'width' => round($pos($r[3]) - $pos($r[1]), 1),
                'median' => $pos($r[2]),
                'late' => $r[4] !== null && $r[3] > $r[4],
                'expected' => $r[4] !== null ? $pos($r[4]) : null,
                'display' => $r[5],
            ], $rows),
            'ticks' => array_map(fn($t) => ['label' => $t], $ticks),
            'legend' => ['range' => $legend[0], 'median' => $legend[1], 'expected' => $legend[2]],
        ]];
    }

    /**
     * Steps in order with the number who reached each, the number who stopped there, and the biggest drop in red.
     *
     * @param array[] $rows Each: [label, reached].
     * @param string $started Text for the first step.
     * @param string $stopped Text for later steps with {$a} for the number who stopped.
     * @return array
     */
    public static function steps(array $rows, string $started, string $stopped): array {
        $first = (float) ($rows[0][1] ?? 0) ?: 1;
        $drops = [];
        foreach ($rows as $i => $r) {
            $drops[$i] = $i ? max(0, (int) $rows[$i - 1][1] - (int) $r[1]) : 0;
        }
        $biggest = $drops ? array_search(max($drops), $drops, true) : -1;
        $out = [];
        foreach ($rows as $i => $r) {
            $big = $i === $biggest && $drops[$i] > 0;
            $out[] = [
                'index' => $i + 1,
                'label' => $r[0],
                'width' => round((float) $r[1] / $first * 100, 1),
                'display' => base_report::number($r[1]),
                'delta' => $i ? str_replace('{$a}', base_report::number($drops[$i]), $stopped) : $started,
                'tone' => $big ? 'crit' : ($i ? 'ink' : 'accent'),
                'big' => $big,
            ];
        }
        return ['steps' => ['rows' => $out]];
    }

    /**
     * The Course or category dropdown: All courses, every category, and courses while there are not too many.
     *
     * @param filters $filters
     * @param string $alllabel Label of the first option.
     * @return array
     */
    public static function scope_select(filters $filters, string $alllabel = ''): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $current = (string) ($filters->extra['scope'] ?? '');
        $options = [['value' => '', 'label' => $alllabel ?: get_string('design:allcourses', $component)]];
        $scope = \local_chronifycompliance\local\scope::for_user();
        foreach ($scope->filter_categories(\core_course_category::make_categories_list()) as $id => $name) {
            $options[] = ['value' => 'k' . $id, 'label' => $name];
        }
        $count = $scope->site ? $DB->count_records_select('course', 'id <> :site', ['site' => SITEID])
            : count($scope->course_ids() ?? []);
        if ($count <= self::MAX_SCOPE_COURSES) {
            $courses = $scope->filter_courses(
                $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'fullname', 'id, fullname')
            );
            foreach ($courses as $course) {
                $options[] = ['value' => 'c' . $course->id, 'label' => format_string(
                    $course->fullname,
                    true,
                    ['context' => \context_course::instance($course->id)]
                )];
            }
        }
        return ['name' => 'scope', 'label' => get_string('design:scope', $component), 'options' => self::mark($options, $current)];
    }

    /**
     * Course condition of the Course or category dropdown.
     *
     * @param filters $filters
     * @param string $column Course id column.
     * @return array [sql, params]; sql is '1 = 1' for all courses.
     */
    public static function scope_sql(filters $filters, string $column): array {
        return filters::within_scope(
            self::chosen_scope_sql($filters, $column),
            \local_chronifycompliance\local\scope::for_user()->course_sql($column)
        );
    }

    /**
     * The course or category chosen in the report's scope dropdown alone.
     *
     * @param filters $filters
     * @param string $column
     * @return array [sql, params]
     */
    private static function chosen_scope_sql(filters $filters, string $column): array {
        global $DB;
        $scope = (string) ($filters->extra['scope'] ?? '');
        if (preg_match('/^c(\d+)$/', $scope, $m)) {
            return ["{$column} = :scopecourse", ['scopecourse' => (int) $m[1]]];
        }
        if (preg_match('/^k(\d+)$/', $scope, $m) && ($path = $DB->get_field('course_categories', 'path', ['id' => (int) $m[1]]))) {
            return ["{$column} IN (SELECT sc.id FROM {course} sc JOIN {course_categories} scc ON scc.id = sc.category
                                    WHERE scc.path = :scopepath OR scc.path LIKE :scopepathsub)",
                ['scopepath' => $path, 'scopepathsub' => $path . '/%']];
        }
        return ['1 = 1', []];
    }

    /**
     * Mark the chosen option of a dropdown.
     *
     * @param array[] $options Each: value, label.
     * @param string $current
     * @return array[]
     */
    public static function mark(array $options, string $current): array {
        return array_map(fn($o) => $o + ['selected' => (string) $o['value'] === $current], $options);
    }
}
