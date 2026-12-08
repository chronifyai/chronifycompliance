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

use local_chronifycompliance\data\datasets\completiontime as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Time to complete: how long a course takes from enrolment to completion, and how that compares with the time each
 * course expects (from its start to its end date). Built from the RepTimeToComplete design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timetocomplete extends designed_report {
    /** @var int Completions a course needs before it can be the quickest or slowest. */
    public const MIN_COMPLETIONS = 3;
    /** @var int Courses in the chart. */
    private const CHART_ROWS = 6;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'timetocomplete';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 32;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'completiontime';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepTimeToComplete';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_COURSES;
    }

    /**
     * The catalog watches the share finished in the expected time.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 3, 'bad' => 'down'];
    }

    /**
     * Course or category, and where the expected time comes from.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $component = 'local_chronifycompliance';
        return [
            design::scope_select($filters),
            ['name' => 'expected', 'label' => get_string('report:timetocomplete:expected', $component),
                'options' => design::mark(
                    [['value' => '', 'label' => get_string('report:timetocomplete:fromenddate', $component)]],
                    ''
                )],
        ];
    }

    /**
     * Figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function figures(filters $filters): \stdClass {
        return $this->once('figures', $filters, fn() => $this->compute_figures($filters));
    }

    /**
     * Work out the figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function compute_figures(filters $filters): \stdClass {
        global $DB;
        [$scope, $params] = design::scope_sql($filters, 't.courseid');
        $params['pass'] = $this->pass();
        $from = self::from_time($filters);
        $table = '{' . dataset::TABLE . '}';
        $days = '(t.timecompleted - t.timeenrolled) / ' . DAYSECS . '.0';
        $where = "FROM {$table} t WHERE t.pass = :pass AND {$scope}";
        $f = new \stdClass();
        $f->median = self::median($days, "{$where} AND t.timecompleted >= :from", $params + ['from' => $from]);
        $f->before = self::median(
            $days,
            "{$where} AND t.timecompleted >= :before AND t.timecompleted < :to",
            $params + ['before' => $from - $filters->period * DAYSECS, 'to' => $from]
        );
        $counts = $DB->get_record_sql(
            "SELECT COUNT(1) AS completions,
                    COALESCE(SUM(CASE WHEN t.expected > 0 THEN 1 ELSE 0 END), 0) AS withexpected,
                    COALESCE(SUM(CASE WHEN t.expected > 0 AND t.timecompleted - t.timeenrolled <= t.expected * " . DAYSECS . "
                                      THEN 1 ELSE 0 END), 0) AS inexpected
               {$where} AND t.timecompleted >= :from",
            $params + ['from' => $from]
        );
        foreach ((array) $counts as $name => $value) {
            $f->$name = (int) $value;
        }
        [$cscope, $cparams] = design::scope_sql($filters, 'k.courseid');
        $f->courses = $DB->get_records_sql(
            "SELECT k.id, k.courseid, k.completions, k.median, k.low, k.high, k.expected, c.fullname
               FROM {" . dataset::TABLE_COURSE . "} k
               JOIN {course} c ON c.id = k.courseid
              WHERE k.pass = :pass AND k.period = :period AND {$cscope} AND k.completions >= :min
           ORDER BY k.completions DESC, k.courseid",
            $cparams + ['pass' => $this->pass(), 'period' => $filters->period, 'min' => self::MIN_COMPLETIONS]
        );
        return $f;
    }

    /**
     * Headline: the median time to complete.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if ($f->median === null) {
            return get_string('report:timetocomplete:headline:none', $component);
        }
        return get_string('report:timetocomplete:headline', $component, self::amount(round($f->median), 'day'));
    }

    /**
     * Median, quickest course, slowest course, finished in the expected time.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:timetocomplete:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $sub = '';
        $tone = 'info';
        if ($f->median !== null && $f->before !== null && round($f->median) != round($f->before)) {
            $down = round($f->median) < round($f->before);
            $sub = $s('median:' . ($down ? 'down' : 'up'), self::amount(round($f->before), 'day'));
            $tone = $down ? 'ok' : 'warn';
        }
        $sorted = array_values($f->courses);
        usort($sorted, fn($a, $b) => (float) $a->median <=> (float) $b->median);
        $quick = $sorted[0] ?? null;
        $slow = $sorted ? end($sorted) : null;
        $days = fn($c) => $c ? self::amount(round((float) $c->median), 'day') : '-';
        return [
            ['label' => $s('median'), 'value' => $f->median === null ? '-' : self::amount(round($f->median), 'day'),
                'sub' => $sub, 'tone' => $tone],
            ['label' => $s('quickest'), 'value' => $days($quick), 'sub' => $quick ? self::course_text($quick->fullname) : '',
                'tone' => 'info'],
            ['label' => $s('slowest'), 'value' => $days($slow), 'sub' => $slow ? self::course_text($slow->fullname) : '',
                'tone' => 'warn'],
            ['label' => $s('inexpected'),
                'value' => $f->withexpected ? (int) round($f->inexpected / $f->withexpected * 100) . '%' : '-',
                'sub' => $s('inexpected:of', self::number($f->withexpected)), 'tone' => 'info'],
        ];
    }

    /**
     * A round top for the day scale: the next multiple of 7 (two weeks per tick when there is room).
     *
     * @param float $max
     * @return int
     */
    public static function scale(float $max): int {
        $step = max(1, (int) ceil($max / 5 / 7)) * 7;
        return $step * 5;
    }

    /**
     * Time to complete, by course.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:timetocomplete:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $courses = array_slice(array_values($f->courses), 0, self::CHART_ROWS);
        usort($courses, fn($a, $b) => (float) $a->median <=> (float) $b->median);
        $max = 1.0;
        $late = null;
        $rows = [];
        foreach ($courses as $c) {
            $expected = (int) $c->expected ?: null;
            $max = max($max, (float) $c->high, (float) ($expected ?? 0));
            $rows[] = [self::course_text($c->fullname), (float) $c->low, (float) $c->median, (float) $c->high, $expected,
                \core_text::strtoupper(self::amount(round((float) $c->median), 'day'))];
            if ($expected && (float) $c->high > $expected && (!$late || (float) $c->median > (float) $late->median)) {
                $late = $c;
            }
        }
        $scale = self::scale($max);
        $ticks = [];
        for ($i = 0; $i <= 5; $i++) {
            $ticks[] = $i === 5 ? \core_text::strtoupper(self::amount($scale, 'day')) : (string) ($scale / 5 * $i);
        }
        $note = $late ? $s('card:courses:note', ['course' => self::course_text($late->fullname),
            'days' => self::amount((int) $late->expected, 'day')]) : '';
        return [[
            'ratio' => null,
            'cards' => [[
                'title' => $s('card:courses'),
                'sub' => $s('card:courses:sub'),
                'note' => $note,
                'chart' => design::ranges($rows, $scale, $ticks, [$s('legend:range'), $s('legend:median'), $s('legend:expected')]),
            ]],
        ]];
    }

    /**
     * One row per course with completions in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $title = fn(string $name) => new \lang_string('report:timetocomplete:col:' . $name, 'local_chronifycompliance');
        $days = fn($v) => $v === null ? '' : self::amount(round((float) $v), 'day');
        return [
            'table' => dataset::TABLE_COURSE,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'LEFT JOIN {course_categories} lcck ON lcck.id = lccc.category'],
            'where' => "{alias}.pass = :pass AND {alias}.period = :period AND {$scope}",
            'params' => $params + ['pass' => $this->pass(), 'period' => $filters->period],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => 'lcck.name',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'completions', 'title' => $title('completions'), 'type' => self::INT, 'field' => '{alias}.completions'],
                ['name' => 'median', 'title' => $title('median'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.median', 'format' => $days],
                ['name' => 'time', 'title' => $title('time'), 'type' => self::INT, 'right' => true,
                    'field' => self::usual_time_sql('mediancompleted', '{alias}.courseid'),
                    'format' => fn($v) => (int) $v > 0 ? self::active_time((int) $v) : ''],
                ['name' => 'middle', 'title' => $title('middle'), 'type' => self::INT, 'right' => true, 'field' => '{alias}.low',
                    'extra' => ['middlehigh' => '{alias}.high'],
                    'format' => fn($v, $row) => get_string(
                        'report:timetocomplete:middle',
                        'local_chronifycompliance',
                        ['low' => self::number(round((float) $v)), 'high' => $days($row->middlehigh ?? 0)]
                    )],
                ['name' => 'inexpected', 'title' => $title('inexpected'), 'type' => self::PERCENT,
                    'field' => 'CASE WHEN {alias}.expected > 0 THEN 100.0 * {alias}.inexpected / {alias}.completions END'],
            ],
            'sort' => ['median', SORT_DESC],
        ];
    }
}
