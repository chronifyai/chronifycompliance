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

use local_chronifycompliance\data\datasets\questionbank as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Question bank: questions per course and category, and questions no quiz uses. Built from the RepQuestionBank design
 * board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questionbank extends designed_report {
    /** @var int Rows of each chart. */
    private const CHART_ROWS = 6;
    /** @var int Course categories in the Used and unused card. */
    private const STACK_ROWS = 3;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'questionbank';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 116;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'questionbank';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepQuestionBank';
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
     * The catalog watches questions not used in any quiz.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 1, 'bad' => 'up'];
    }

    /**
     * The question bank is a picture of today: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Short name of a question type.
     *
     * @param string $qtype
     * @return string
     */
    public static function type_name(string $qtype): string {
        if (str_starts_with($qtype, 'dd')) {
            $qtype = 'dd';
        } else if (str_starts_with($qtype, 'calculated')) {
            $qtype = 'calculated';
        }
        $manager = get_string_manager();
        if ($manager->string_exists('report:questionbank:type:' . $qtype, 'local_chronifycompliance')) {
            return get_string('report:questionbank:type:' . $qtype, 'local_chronifycompliance');
        }
        return $manager->string_exists('pluginname', 'qtype_' . $qtype) ? get_string('pluginname', 'qtype_' . $qtype) : $qtype;
    }

    /**
     * Question type chosen, or ''.
     *
     * @param filters $filters
     * @return string
     */
    private static function qtype(filters $filters): string {
        $qtype = self::extra($filters, 'qtype');
        return preg_match('/^[a-z0-9_]{1,100}$/', $qtype) ? $qtype : '';
    }

    /**
     * Course or category, and question type.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $types = $DB->get_fieldset_sql(
            "SELECT DISTINCT qtype FROM {" . dataset::TABLE . "} WHERE pass = :pass",
            ['pass' => $this->pass()]
        );
        $named = [];
        foreach ($types as $qtype) {
            $named[$qtype] = self::type_name((string) $qtype);
        }
        \core_collator::asort($named);
        $options = [['value' => '', 'label' => get_string('report:questionbank:alltypes', $component)]];
        foreach ($named as $qtype => $name) {
            $options[] = ['value' => (string) $qtype, 'label' => $name];
        }
        return [
            design::scope_select($filters),
            ['name' => 'qtype', 'label' => get_string('report:questionbank:qtype', $component),
                'options' => design::mark($options, self::qtype($filters))],
        ];
    }

    /**
     * Condition on questions for the filters.
     *
     * @param filters $filters
     * @return array [sql, params] for the alias q.
     */
    private function where(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, 'q.courseid');
        $where = "q.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        if ($qtype = self::qtype($filters)) {
            $where .= ' AND q.qtype = :qtype';
            $params['qtype'] = $qtype;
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
        global $DB;
        [$where, $params] = $this->where($filters);
        $table = '{' . dataset::TABLE . '}';
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS questions, COALESCE(SUM(1 - q.used), 0) AS unused, COALESCE(SUM(q.hidden), 0) AS hidden
               FROM {$table} q WHERE {$where}",
            $params
        );
        [$cscope, $cparams] = design::scope_sql($filters, 'c.courseid');
        $f->categories = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {" . dataset::TABLE_CATEGORY . "} c WHERE c.pass = :pass AND {$cscope}",
            $cparams + ['pass' => $this->pass()]
        );
        $types = [];
        $counts = $DB->get_records_sql("SELECT q.qtype, COUNT(1) AS n FROM {$table} q WHERE {$where} GROUP BY q.qtype", $params);
        foreach ($counts as $t) {
            $name = self::type_name((string) $t->qtype);
            $types[$name] = ($types[$name] ?? 0) + (int) $t->n;
        }
        arsort($types);
        $f->types = array_slice($types, 0, self::CHART_ROWS, true);
        $tops = [];
        $rows = $DB->get_records_sql(
            "SELECT cc.path, COUNT(1) AS n, COALESCE(SUM(q.used), 0) AS used
               FROM {$table} q
               JOIN {course} c ON c.id = q.courseid
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE {$where}
           GROUP BY cc.path",
            $params
        );
        foreach ($rows as $row) {
            $top = (int) explode('/', trim((string) $row->path, '/'))[0];
            $tops[$top] = $tops[$top] ?? [0, 0];
            $tops[$top][0] += (int) $row->n;
            $tops[$top][1] += (int) $row->used;
        }
        uasort($tops, fn($a, $b) => $b[0] <=> $a[0]);
        $tops = array_slice($tops, 0, self::STACK_ROWS, true);
        $names = $tops ? $DB->get_records_list('course_categories', 'id', array_keys($tops), '', 'id, name') : [];
        $f->tops = [];
        foreach ($tops as $id => [$n, $used]) {
            $f->tops[] = [self::course_text($names[$id]->name ?? ''), $used, $n - $used];
        }
        return $f;
    }

    /**
     * Headline: questions and those not used.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->questions) {
            return get_string('report:questionbank:headline:none', $component);
        }
        $a = ['questions' => self::number($f->questions), 'unused' => self::number($f->unused)];
        return get_string('report:questionbank:headline' . ((int) $f->unused ? '' : ':allused'), $component, $a);
    }

    /**
     * Questions, not used, categories, hidden.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:questionbank:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $questions = (int) $f->questions;
        return [
            ['label' => $s('questions'), 'value' => self::number($questions), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('unused'), 'value' => self::number($f->unused),
                'sub' => $questions ? $s('unused:share', (int) round($f->unused / $questions * 100)) : '', 'tone' => 'warn'],
            ['label' => $s('categories'), 'value' => self::number($f->categories), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('hidden'), 'value' => self::number($f->hidden), 'sub' => $s('hidden:sub'), 'tone' => 'info'],
        ];
    }

    /**
     * Questions by type, and used and unused by course category.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:questionbank:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $types = [];
        foreach ($f->types as $name => $n) {
            $types[] = [$name, $n, self::number($n), 'ink'];
        }
        $stack = [];
        foreach ($f->tops as [$name, $used, $unused]) {
            $stack[] = [$s('card:used:row', $name), [$used, $unused]];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $s('card:types'), 'sub' => $s('card:types:sub'), 'note' => '',
                    'chart' => design::hbars($types, 130)],
                ['title' => $s('card:used'), 'sub' => $s('card:used:sub'), 'note' => '',
                    'chart' => design::stack($stack, [[$s('card:used:used'), 'ink'], [$s('card:used:unused'), 'pale']])],
            ],
        ]];
    }

    /**
     * Last used: today, yesterday, never, or the date.
     *
     * @param int $time
     * @return string
     */
    public static function last_used(int $time): string {
        $component = 'local_chronifycompliance';
        if ($time <= 0) {
            return get_string('report:questionbank:never', $component);
        }
        $today = usergetmidnight(time());
        if ($time >= $today) {
            return get_string('report:questionbank:today', $component);
        }
        if ($time >= $today - DAYSECS) {
            return get_string('report:questionbank:yesterday', $component);
        }
        return self::short_date($time);
    }

    /**
     * A date as on the board, for example 2 Mar 2026.
     *
     * @param int $time
     * @return string
     */
    public static function short_date(int $time): string {
        return $time > 0 ? userdate($time, get_string('report:questionbank:dateformat', 'local_chronifycompliance')) : '';
    }

    /**
     * One row per question category that holds questions.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $pass = $this->pass();
        $sub = "FROM {" . dataset::TABLE . "} lccq WHERE lccq.pass = {$pass} AND lccq.categoryid = {alias}.categoryid";
        if ($qtype = self::qtype($filters)) {
            $sub .= " AND lccq.qtype = '{$qtype}'";
        }
        $title = fn(string $name) => new \lang_string('report:questionbank:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE_CATEGORY,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {$scope} AND EXISTS (SELECT 1 {$sub})",
            'params' => $params + ['pass' => $pass],
            'columns' => [
                ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/question/edit.php', 'param' => 'courseid', 'field' => '{alias}.courseid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'questions', 'title' => $title('questions'), 'type' => self::INT, 'field' => "(SELECT COUNT(1) {$sub})"],
                ['name' => 'unused', 'title' => $title('unused'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(1) {$sub} AND lccq.used = 0)"],
                ['name' => 'lastused', 'title' => $title('lastused'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT MAX(lccq.lastused) {$sub})", 'format' => fn($v) => self::last_used((int) $v)],
                ['name' => 'lastedited', 'title' => $title('lastedited'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT MAX(lccq.timemodified) {$sub})", 'format' => fn($v) => self::short_date((int) $v)],
            ],
            'sort' => ['unused', SORT_DESC],
        ];
    }
}
