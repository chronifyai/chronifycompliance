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

use local_chronifycompliance\data\datasets\gradebands as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Grade distribution: final course grades as letters, and the share of learners who got a D or F or withdrew, by course
 * and category. Built from the RepGradeDistribution design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradedistribution extends designed_report {
    /** @var int Rows in each card. */
    private const ROWS = 4;
    /** @var string Bands that count as low, for SQL. */
    private const LOW = "('D', 'F', 'W')";

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'gradedistribution';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 113;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'gradebands';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepGradeDistribution';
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
     * The catalog watches the D, F or withdrawn rate.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * Course or category.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        return [design::scope_select($filters)];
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
     * Counts of a period.
     *
     * @param string $where
     * @param array $params
     * @return \stdClass graded, passed, low, all.
     */
    private static function counts(string $where, array $params): \stdClass {
        global $DB;
        return $DB->get_record_sql(
            "SELECT COALESCE(SUM(CASE WHEN g.band <> 'W' THEN 1 ELSE 0 END), 0) AS graded,
                    COALESCE(SUM(CASE WHEN g.band <> 'W' AND g.passed = 1 THEN 1 ELSE 0 END), 0) AS passed,
                    COALESCE(SUM(CASE WHEN g.band IN " . self::LOW . " THEN 1 ELSE 0 END), 0) AS low,
                    COUNT(1) AS total
               FROM {" . dataset::TABLE . "} g WHERE {$where}",
            $params
        );
    }

    /**
     * Work out the figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function compute_figures(filters $filters): \stdClass {
        global $DB;
        [$scope, $params] = design::scope_sql($filters, 'g.courseid');
        $params['pass'] = $this->pass();
        $from = self::from_time($filters);
        $where = "g.pass = :pass AND {$scope} AND g.timemodified >= :from AND g.timemodified < :to";
        $f = self::counts($where, $params + ['from' => $from, 'to' => time() + 1]);
        $f->before = self::counts($where, $params + ['from' => $from - $filters->period * DAYSECS, 'to' => $from]);
        $f->median = self::median(
            'g.percent',
            "FROM {" . dataset::TABLE . "} g WHERE {$where} AND g.band <> 'W'",
            $params + ['from' => $from, 'to' => time() + 1]
        );
        // Letters differ between courses: the median takes the default letters.
        $f->medianband = $f->median === null ? null : dataset::band($f->median, []);

        $table = '{' . dataset::TABLE . '}';
        $p = $params + ['from' => $from, 'to' => time() + 1];
        $f->categories = [];
        $rs = $DB->get_recordset_sql(
            "SELECT c.category, g.band, COUNT(1) AS n
               FROM {$table} g JOIN {course} c ON c.id = g.courseid
              WHERE {$where} GROUP BY c.category, g.band",
            $p
        );
        foreach ($rs as $r) {
            $f->categories[(int) $r->category][$r->band] = (int) $r->n;
        }
        $rs->close();
        uasort($f->categories, fn($a, $b) => array_sum($b) <=> array_sum($a));
        $names = $f->categories ? $DB->get_records_list('course_categories', 'id', array_keys($f->categories), '', 'id, name')
            : [];
        $f->catnames = array_map(fn($c) => format_string($c->name, true, ['context' => \context_system::instance()]), $names);

        $f->courses = [];
        $rs = $DB->get_recordset_sql(
            "SELECT g.courseid, MAX(c.fullname) AS name, COUNT(1) AS total,
                    SUM(CASE WHEN g.band IN " . self::LOW . " THEN 1 ELSE 0 END) AS low
               FROM {$table} g JOIN {course} c ON c.id = g.courseid
              WHERE {$where} GROUP BY g.courseid",
            $p
        );
        foreach ($rs as $r) {
            $f->courses[] = [$r->name, (int) $r->low / (int) $r->total * 100];
        }
        $rs->close();
        usort($f->courses, fn($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
        return $f;
    }

    /**
     * Share of D, F or withdrawn, in percent.
     *
     * @param \stdClass $c Counts.
     * @return float|null
     */
    private static function low_rate(\stdClass $c): ?float {
        return (int) $c->total ? (int) $c->low / (int) $c->total * 100 : null;
    }

    /**
     * Headline: the share of D, F or withdrawn.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $rate = self::low_rate($f);
        if ($rate === null) {
            return get_string('report:gradedistribution:headline:none', 'local_chronifycompliance');
        }
        return get_string('report:gradedistribution:headline', 'local_chronifycompliance', (int) round($rate));
    }

    /**
     * Graded learners, pass rate, D F or withdrawn, median final grade.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:gradedistribution:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $rate = self::low_rate($f);
        $before = self::low_rate($f->before);
        $sub = '';
        $tone = 'info';
        if ($rate !== null && $before !== null) {
            $diff = (int) round($rate - $before);
            $sub = $diff === 0 ? $s('low:same') : $s($diff > 0 ? 'low:up' : 'low:down', abs($diff));
            $tone = $diff > 0 ? 'warn' : 'ok';
        }
        return [
            ['label' => $s('graded'), 'value' => self::number($f->graded), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('passrate'), 'value' => (int) $f->graded ? round($f->passed / $f->graded * 100) . '%' : '-',
                'sub' => (int) $f->graded ? $s('passrate:sub') : '', 'tone' => 'info'],
            ['label' => $s('low'), 'value' => $rate === null ? '-' : round($rate) . '%', 'sub' => $sub, 'tone' => $tone],
            ['label' => $s('median'), 'value' => $f->medianband ?: '-',
                'sub' => $f->median === null ? '' : round($f->median) . '%', 'tone' => 'info'],
        ];
    }

    /**
     * Letters by category; highest D, F or withdrawn by course and by category.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:gradedistribution:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $stack = [];
        $bycat = [];
        foreach ($f->categories as $catid => $bands) {
            $name = $f->catnames[$catid] ?? '';
            $total = array_sum($bands);
            $stack[] = [$name, [$bands['A'] ?? 0, $bands['B'] ?? 0, $bands['C'] ?? 0, $bands['D'] ?? 0,
                ($bands['F'] ?? 0) + ($bands['W'] ?? 0)]];
            $bycat[] = [$name, (($bands['D'] ?? 0) + ($bands['F'] ?? 0) + ($bands['W'] ?? 0)) / $total * 100];
        }
        $stack = array_slice($stack, 0, self::ROWS);
        usort($bycat, fn($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
        $tone = fn(int $i, int $n) => $i === 0 ? ($n > 1 ? 'warn' : 'ink') : ($i === $n - 1 && $n > 2 ? 'accent' : 'ink');
        $cats = [];
        $bycat = array_slice($bycat, 0, self::ROWS);
        foreach ($bycat as $i => [$name, $rate]) {
            $cats[] = [$name, (int) round($rate), round($rate) . '%', $tone($i, count($bycat))];
        }
        $courses = [];
        foreach (array_slice($f->courses, 0, self::ROWS) as $i => [$name, $rate]) {
            $tones = [0 => 'crit', 1 => 'warn'];
            $courses[] = [self::course_text($name), (int) round($rate), round($rate) . '%', $tones[$i] ?? 'ink'];
        }
        $legend = [['A', 'accent'], ['B', 'ink'], ['C', 'pale'], ['D', 'warn'], [$s('legend:fw'), 'crit']];
        return [
            ['ratio' => null, 'cards' => [[
                'title' => $s('card:letters'), 'sub' => $s('card:letters:sub'), 'note' => $stack ? '' : $s('card:empty'),
                'chart' => design::stack($stack, $legend),
            ]]],
            ['ratio' => '3fr 2fr', 'cards' => [
                ['title' => $s('card:courses'), 'sub' => $s('card:share'), 'note' => $courses ? '' : $s('card:empty'),
                    'chart' => design::hbars($courses, 160)],
                ['title' => $s('card:categories'), 'sub' => $s('card:share'), 'note' => $cats ? '' : $s('card:empty'),
                    'chart' => design::hbars($cats, 120)],
            ]],
        ];
    }

    /**
     * One row per course with grades in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:gradedistribution:col:' . $name, $component);
        [$scope, $params] = design::scope_sql($filters, '{alias}.id');
        $pass = $this->pass();
        $from = self::from_time($filters);
        $to = time() + 1;
        $table = '{' . dataset::TABLE . '}';
        $same = "b.pass = {$pass} AND b.courseid = {alias}.id AND b.timemodified >= {$from} AND b.timemodified < {$to}";
        $band = fn(string $b) => "(SELECT COUNT(1) FROM {$table} b WHERE {$same} AND b.band = '{$b}')";
        $columns = [
            ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => '{alias}.fullname',
                'format' => fn($v) => self::course_text($v),
                'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.id']],
            ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => 'lcccat.name',
                'format' => fn($v) => format_string((string) $v, true, ['context' => \context_system::instance()])],
            ['name' => 'graded', 'title' => $title('graded'), 'type' => self::INT, 'right' => true,
                'field' => "(SELECT COUNT(1) FROM {$table} b WHERE {$same} AND b.band <> 'W')"],
        ];
        foreach (['A', 'B', 'C', 'D', 'F'] as $b) {
            $columns[] = ['name' => \core_text::strtolower($b), 'title' => $title(\core_text::strtolower($b)), 'type' => self::INT,
                'right' => true, 'field' => $band($b)];
        }
        $columns[] = ['name' => 'withdrawn', 'title' => $title('withdrawn'), 'type' => self::INT, 'right' => true,
            'field' => $band('W')];
        $columns[] = ['name' => 'rate', 'title' => $title('rate'), 'type' => self::INT, 'right' => true,
            'field' => "(SELECT 100 * SUM(CASE WHEN b.band IN " . self::LOW . " THEN 1 ELSE 0 END) / COUNT(1)
                           FROM {$table} b WHERE {$same})",
            'format' => fn($v) => (int) $v . '%'];
        return [
            'table' => 'course',
            'joins' => ['LEFT JOIN {course_categories} lcccat ON lcccat.id = {alias}.category'],
            'where' => "{$scope} AND EXISTS (SELECT 1 FROM {$table} b WHERE {$same})",
            'params' => $params,
            'columns' => $columns,
            'sort' => ['rate', SORT_DESC],
        ];
    }
}
