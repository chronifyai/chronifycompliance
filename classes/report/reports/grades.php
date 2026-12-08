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

use local_chronifycompliance\data\datasets\grades as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Grades: the spread of final grades in each course, and courses that grade much higher or lower than the rest. Built
 * from the RepGrades design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grades extends designed_report {
    /** @var float Course average above which a course grades much higher. */
    public const HIGH = 92.0;
    /** @var float Course average below which a course grades much lower. */
    public const LOW = 55.0;
    /** @var int Graded learners a course needs before it is compared. */
    public const MIN_GRADED = 5;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'grades';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 112;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'grades';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepGrades';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_ASSESSMENT;
    }

    /**
     * The catalog watches the pass rate.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 1, 'bad' => 'down'];
    }

    /**
     * Course or category, and the grade shown (the course total).
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $component = 'local_chronifycompliance';
        return [
            design::scope_select($filters),
            ['name' => 'grade', 'label' => get_string('report:grades:grade', $component),
                'options' => design::mark([['value' => '', 'label' => get_string('report:grades:coursetotal', $component)]], '')],
        ];
    }

    /**
     * Grades changed in a time window, as SQL.
     *
     * @param filters $filters
     * @param int $from
     * @param int|null $to
     * @return array [where, params] for the alias g.
     */
    private function where(filters $filters, int $from, ?int $to = null): array {
        [$scope, $params] = design::scope_sql($filters, 'g.courseid');
        $where = "g.pass = :pass AND g.timemodified >= :from AND {$scope}";
        $params += ['pass' => $this->pass(), 'from' => $from];
        if ($to !== null) {
            $where .= ' AND g.timemodified < :to';
            $params['to'] = $to;
        }
        return [$where, $params];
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
        $table = '{' . dataset::TABLE . '}';
        $from = self::from_time($filters);
        [$where, $params] = $this->where($filters, $from);
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS graded, AVG(g.percent) AS average, COALESCE(SUM(g.passed), 0) AS passed,
                    COUNT(DISTINCT g.courseid) AS courses
               FROM {$table} g WHERE {$where}",
            $params
        );
        [$bwhere, $bparams] = $this->where($filters, $from - $filters->period * DAYSECS, $from);
        $f->before = $DB->get_field_sql("SELECT AVG(g.percent) FROM {$table} g WHERE {$bwhere}", $bparams);
        $courses = $DB->get_records_sql(
            "SELECT g.courseid, AVG(g.percent) AS average
               FROM {$table} g WHERE {$where}
           GROUP BY g.courseid
             HAVING COUNT(1) >= :min",
            $params + ['min' => self::MIN_GRADED]
        );
        $f->high = count(array_filter($courses, fn($c) => (float) $c->average > self::HIGH));
        $f->low = count(array_filter($courses, fn($c) => (float) $c->average < self::LOW));
        $f->buckets = array_fill(0, 10, 0);
        $rows = $DB->get_records_sql(
            "SELECT CASE WHEN g.percent >= 90 THEN 9 ELSE FLOOR(g.percent / 10) END AS bucket, COUNT(1) AS learners
               FROM {$table} g WHERE {$where}
           GROUP BY CASE WHEN g.percent >= 90 THEN 9 ELSE FLOOR(g.percent / 10) END",
            $params
        );
        foreach ($rows as $row) {
            $f->buckets[max(0, min(9, (int) $row->bucket))] = (int) $row->learners;
        }
        $mark = $DB->get_records_sql(
            "SELECT g.gradepass, COUNT(1) AS n FROM {$table} g WHERE {$where}
           GROUP BY g.gradepass ORDER BY COUNT(1) DESC, g.gradepass",
            $params,
            0,
            1
        );
        $f->mark = $mark ? (float) reset($mark)->gradepass : dataset::DEFAULT_PASS;
        return $f;
    }

    /**
     * Headline: the average final grade.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->graded) {
            return get_string('report:grades:headline:none', $component);
        }
        return get_string('report:grades:headline', $component, ['average' => (int) round($f->average),
            'courses' => self::number($f->courses)]);
    }

    /**
     * Average, pass rate, grading much higher, grading much lower.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:grades:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $graded = (int) $f->graded;
        $sub = '';
        if ($graded && $f->before !== null && $f->before !== false) {
            $points = (int) round($f->average) - (int) round($f->before);
            $sub = $points === 0 ? $s('average:same') : $s('average:' . ($points > 0 ? 'up' : 'down'), abs($points));
        }
        return [
            ['label' => $s('average'), 'value' => $graded ? (int) round($f->average) . '%' : '-', 'sub' => $sub, 'tone' => 'info'],
            ['label' => $s('passrate'), 'value' => $graded ? (int) round($f->passed / $graded * 100) . '%' : '-',
                'sub' => $s('passrate:sub'), 'tone' => 'info'],
            ['label' => $s('high'), 'value' => self::number($f->high), 'sub' => $s('high:sub', (int) self::HIGH), 'tone' => 'warn'],
            ['label' => $s('low'), 'value' => self::number($f->low), 'sub' => $s('low:sub', (int) self::LOW), 'tone' => 'warn'],
        ];
    }

    /**
     * Spread of final grades.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:grades:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $cols = [];
        foreach ($f->buckets as $i => $learners) {
            $label = $i === 9 ? '90-100' : ($i * 10) . '-' . ($i * 10 + 9);
            $tone = $i === 9 ? 'accent' : (($i + 1) * 10 <= $f->mark ? 'pale' : 'ink');
            $cols[] = [$label, $learners, $tone];
        }
        $below = (int) $f->graded - (int) $f->passed;
        $mark = round($f->mark);
        return [[
            'ratio' => null,
            'cards' => [[
                'title' => $s('card:spread'),
                'sub' => $s('card:spread:sub'),
                'note' => $below > 1 ? $s('card:spread:note', self::number($below))
                    : ($below === 1 ? $s('card:spread:noteone') : ''),
                'chart' => design::columns($cols, 200, [$mark, $s('card:spread:pass', $mark)]),
            ]],
        ]];
    }

    /**
     * One row per graded course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $title = fn(string $name) => new \lang_string('report:grades:col:' . $name, 'local_chronifycompliance');
        $min = self::MIN_GRADED;
        $high = self::HIGH;
        $low = self::LOW;
        $labels = [];
        foreach (['higher', 'usual', 'lower'] as $key) {
            $labels[$key] = get_string('report:grades:compared:' . $key, 'local_chronifycompliance');
        }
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
                ['name' => 'graded', 'title' => $title('graded'), 'type' => self::INT, 'field' => '{alias}.graded'],
                ['name' => 'average', 'title' => $title('average'), 'type' => self::PERCENT, 'field' => '{alias}.average'],
                ['name' => 'median', 'title' => $title('median'), 'type' => self::PERCENT, 'field' => '{alias}.median'],
                ['name' => 'passrate', 'title' => $title('passrate'), 'type' => self::PERCENT, 'field' => '{alias}.passrate'],
                ['name' => 'compared', 'title' => $title('compared'), 'type' => self::TEXT, 'right' => false,
                    'field' => "CASE WHEN {alias}.graded >= {$min} AND {alias}.average > {$high} THEN 'higher'
                                     WHEN {alias}.graded >= {$min} AND {alias}.average < {$low} THEN 'lower'
                                     ELSE 'usual' END",
                    'tones' => ['higher' => 'warn', 'lower' => 'warn', 'usual' => 'info'],
                    'format' => fn($v) => $labels[(string) $v] ?? ''],
            ],
            'sort' => ['average', SORT_DESC],
        ];
    }
}
