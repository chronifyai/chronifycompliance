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

use local_chronifycompliance\data\datasets\quizzes as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Quizzes: average scores, attempts per learner, and the questions most people get wrong. Built from the RepQuizzes
 * design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizzes extends designed_report {
    /** @var int Attempts a question needs before it can be among the hardest. */
    public const MIN_ATTEMPTS = 20;
    /** @var int Quizzes offered in the Quiz dropdown. */
    private const MAX_QUIZZES = 300;
    /** @var int Characters of a question name in the chart. */
    private const LABEL_LENGTH = 30;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'quizzes';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 114;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'quizzes';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepQuizzes';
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
     * The catalog watches the share passed at the first attempt.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'down'];
    }

    /**
     * Course or category, and quiz.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        [$scope, $params] = design::scope_sql($filters, 'i.courseid');
        $quizzes = $DB->get_records_select(
            dataset::TABLE_ITEM,
            "pass = :pass AND {$scope}",
            $params + ['pass' => $this->pass()],
            'name, quizid',
            'id, quizid, name',
            0,
            self::MAX_QUIZZES
        );
        $options = [['value' => '', 'label' => get_string('report:quizzes:allquizzes', $component)]];
        foreach ($quizzes as $quiz) {
            $options[] = ['value' => (string) $quiz->quizid, 'label' => self::course_text($quiz->name)];
        }
        return [
            design::scope_select($filters),
            ['name' => 'quiz', 'label' => get_string('report:quizzes:quiz', $component),
                'options' => design::mark($options, self::extra($filters, 'quiz'))],
        ];
    }

    /**
     * Condition for the filters on a table with quizid and courseid.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scope, $params] = design::scope_sql($filters, "{$alias}.courseid");
        $where = "{$alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        if (($quiz = (int) self::extra($filters, 'quiz')) > 0) {
            $where .= " AND {$alias}.quizid = :quiz";
            $params['quiz'] = $quiz;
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
        [$where, $params] = $this->where($filters, 'a');
        $from = self::from_time($filters);
        $before = $from - $filters->period * DAYSECS;
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS attempts, AVG(a.score) AS average,
                    COALESCE(SUM(CASE WHEN a.attempt = 1 THEN 1 ELSE 0 END), 0) AS firsts,
                    COALESCE(SUM(CASE WHEN a.attempt = 1 THEN a.passed ELSE 0 END), 0) AS firstpassed
               FROM {$table} a WHERE {$where} AND a.timefinish >= :from",
            $params + ['from' => $from]
        );
        $b = $DB->get_record_sql(
            "SELECT COUNT(1) AS attempts,
                    COALESCE(SUM(CASE WHEN a.attempt = 1 THEN 1 ELSE 0 END), 0) AS firsts,
                    COALESCE(SUM(CASE WHEN a.attempt = 1 THEN a.passed ELSE 0 END), 0) AS firstpassed
               FROM {$table} a WHERE {$where} AND a.timefinish >= :before AND a.timefinish < :to",
            $params + ['before' => $before, 'to' => $from]
        );
        $f->beforeattempts = (int) $b->attempts;
        $f->beforefirst = (int) $b->firsts ? $b->firstpassed / $b->firsts * 100 : null;
        $f->learners = (int) $DB->count_records_sql(
            "SELECT COUNT(1) FROM (SELECT DISTINCT a.quizid, a.userid FROM {$table} a
                                    WHERE {$where} AND a.timefinish >= :from) l",
            $params + ['from' => $from]
        );
        $f->tries = array_fill(1, 4, 0);
        $rows = $DB->get_records_sql(
            "SELECT CASE WHEN p.first >= 4 THEN 4 ELSE p.first END AS try, COUNT(1) AS learners
               FROM (SELECT a.quizid, a.userid, MIN(a.attempt) AS first
                       FROM {$table} a
                      WHERE {$where} AND a.passed = 1 AND a.timefinish >= :from
                   GROUP BY a.quizid, a.userid) p
           GROUP BY CASE WHEN p.first >= 4 THEN 4 ELSE p.first END",
            $params + ['from' => $from]
        );
        foreach ($rows as $row) {
            $f->tries[max(1, min(4, (int) $row->try))] = (int) $row->learners;
        }
        [$qwhere, $qparams] = $this->where($filters, 'q');
        $min = self::MIN_ATTEMPTS;
        $f->hardest = $DB->get_records_sql(
            "SELECT q.id, q.name, q.attempts, q.correct
               FROM {" . dataset::TABLE_QUESTION . "} q
              WHERE {$qwhere} AND q.attempts >= {$min}
           ORDER BY 1.0 * q.correct / q.attempts, q.attempts DESC, q.id",
            $qparams,
            0,
            5
        );
        $f->quizzes = (int) $DB->count_records_sql(
            "SELECT COUNT(1) FROM (SELECT a.quizid FROM {$table} a WHERE {$where}
                                 GROUP BY a.quizid HAVING COUNT(1) >= {$min}) z",
            $params
        );
        return $f;
    }

    /**
     * Headline: passed at the first attempt.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->firsts) {
            return get_string('report:quizzes:headline:none', $component);
        }
        return get_string('report:quizzes:headline', $component, (int) round($f->firstpassed / $f->firsts * 100));
    }

    /**
     * Attempts, average score, passed at the first attempt, attempts per learner.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:quizzes:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $attempts = (int) $f->attempts;
        $attemptsub = '';
        if ($f->beforeattempts > 0) {
            $pct = (int) round(($attempts - $f->beforeattempts) / $f->beforeattempts * 100);
            $attemptsub = $pct === 0 ? $s('attempts:same') : $s('attempts:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
        }
        $first = (int) $f->firsts ? $f->firstpassed / $f->firsts * 100 : null;
        $firstsub = '';
        $firsttone = 'info';
        if ($first !== null && $f->beforefirst !== null) {
            $points = (int) round($first) - (int) round($f->beforefirst);
            $firstsub = $points === 0 ? $s('first:same') : $s('first:' . ($points > 0 ? 'up' : 'down'), abs($points));
            $firsttone = $points < 0 ? 'warn' : ($points > 0 ? 'ok' : 'info');
        }
        return [
            ['label' => $s('attempts'), 'value' => self::number($attempts), 'sub' => $attemptsub, 'tone' => 'info'],
            ['label' => $s('average'), 'value' => $attempts ? (int) round($f->average) . '%' : '-', 'sub' => '', 'tone' => 'info'],
            ['label' => $s('first'), 'value' => $first === null ? '-' : (int) round($first) . '%', 'sub' => $firstsub,
                'tone' => $firsttone],
            ['label' => $s('perlearner'), 'value' => $f->learners ? self::number($attempts / $f->learners, 1) : '-',
                'sub' => '', 'tone' => 'info'],
        ];
    }

    /**
     * Questions most people get wrong, and attempts needed to pass.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:quizzes:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $rows = [];
        foreach ($f->hardest as $q) {
            $pct = (int) round($q->correct / $q->attempts * 100);
            $tone = $pct < 35 ? 'crit' : ($pct < 45 ? 'warn' : 'ink');
            $rows[] = [shorten_text((string) $q->name, self::LABEL_LENGTH, false, '...'), $pct, $pct . '%', $tone];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                [
                    'title' => $s('card:hardest'),
                    'sub' => $s('card:hardest:sub'),
                    'note' => $s('card:hardest:note', ['quizzes' => self::number($f->quizzes), 'min' => self::MIN_ATTEMPTS]),
                    'chart' => design::hbars($rows, 210),
                ],
                [
                    'title' => $s('card:tries'),
                    'sub' => $s('card:tries:sub'),
                    'note' => '',
                    'chart' => design::columns([
                        [$s('try:1'), $f->tries[1], 'accent'],
                        [$s('try:2'), $f->tries[2], 'ink'],
                        [$s('try:3'), $f->tries[3], 'ink'],
                        [$s('try:4'), $f->tries[4], 'pale'],
                    ], 170),
                ],
            ],
        ]];
    }

    /**
     * One row per quiz.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $pass = $this->pass();
        $from = self::from_time($filters);
        $sub = "FROM {" . dataset::TABLE . "} lcca WHERE lcca.pass = {$pass} AND lcca.quizid = {alias}.quizid
                 AND lcca.timefinish >= {$from}";
        $title = fn(string $name) => new \lang_string('report:quizzes:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE_ITEM,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => $where,
            'params' => $params,
            'columns' => [
                ['name' => 'quiz', 'title' => $title('quiz'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/mod/quiz/view.php', 'param' => 'id', 'field' => '{alias}.cmid']],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'attempts', 'title' => $title('attempts'), 'type' => self::INT, 'field' => "(SELECT COUNT(1) {$sub})"],
                ['name' => 'average', 'title' => $title('average'), 'type' => self::PERCENT,
                    'field' => "(SELECT AVG(lcca.score) {$sub})"],
                ['name' => 'firstpass', 'title' => $title('firstpass'), 'type' => self::PERCENT,
                    'field' => "(SELECT 100.0 * SUM(lcca.passed) / COUNT(1) {$sub} AND lcca.attempt = 1)"],
                ['name' => 'time', 'title' => $title('time'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT AVG(lcca.duration) {$sub})",
                    'format' => fn($v) => $v === null ? '' : self::amount(max(1, round((float) $v / MINSECS)), 'minshort')],
            ],
            'sort' => ['attempts', SORT_DESC],
        ];
    }
}
