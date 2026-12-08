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

use local_chronifycompliance\data\dataset as basedataset;
use local_chronifycompliance\data\datasets\overdue as dataset;
use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\local\required;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\profile_fields;

/**
 * Overdue training: who is past the due date of a required course, set on the Required training page, and whose
 * renewal in Certifications has lapsed. Built from the RepOverdueTraining design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class overduetraining extends designed_report {
    /** @var int Days ahead that count as due soon. */
    public const SOON_DAYS = 14;
    /** @var int Rows in each card. */
    private const ROWS = 5;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'overduetraining';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 33;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'overdue';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepOverdueTraining';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_COMPLIANCE;
    }

    /**
     * The catalog watches people overdue.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * Due dates are about today: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Required course and profile field value.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $names = $DB->get_records_sql_menu(
            "SELECT courseid, MAX(name) FROM {" . dataset::TABLE . "}
              WHERE pass = :pass AND kind = :kind GROUP BY courseid",
            ['pass' => $this->pass(), 'kind' => dataset::KIND_REQUIRED]
        );
        $names = array_map(fn($n) => self::course_text($n), $names);
        \core_collator::asort($names);
        $options = [['value' => '', 'label' => get_string('report:overduetraining:allcourses', $component)]];
        foreach ($names as $id => $name) {
            $options[] = ['value' => (string) $id, 'label' => $name];
        }
        $selects = [['name' => 'course', 'label' => get_string('report:overduetraining:course', $component),
            'options' => design::mark($options, self::extra($filters, 'course'))]];
        if ($field = self::field_select($filters)) {
            $selects[] = $field;
        }
        return $selects;
    }

    /**
     * Condition for the filters.
     *
     * @param filters $filters
     * @param string $alias Alias of the overdue table.
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scopesql, $params] = self::scope_where($alias);
        $where = "{$alias}.pass = :pass AND {$scopesql}";
        $params['pass'] = $this->pass();
        if ($course = (int) self::extra($filters, 'course')) {
            $where .= " AND {$alias}.courseid = :course";
            $params['course'] = $course;
        }
        [$fsql, $fparams] = self::field_sql($filters, "{$alias}.userid");
        return [$where . " AND {$fsql}", $params + $fparams];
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
        [$where, $params] = $this->where($filters, 'o');
        $now = time();
        $table = '{' . dataset::TABLE . '}';
        $overdue = dataset::overdue_sql('o', $now);
        $req = dataset::KIND_REQUIRED;
        $f = $DB->get_record_sql(
            "SELECT COALESCE(SUM(CASE WHEN o.kind = '{$req}' THEN 1 ELSE 0 END), 0) AS enrolments,
                    COALESCE(SUM(CASE WHEN o.kind = '{$req}' AND o.due <= :now1 THEN 1 ELSE 0 END), 0) AS due,
                    COALESCE(SUM(CASE WHEN o.kind = '{$req}' AND o.due <= :now2 AND o.timecompleted > 0
                                       AND o.timecompleted <= o.due THEN 1 ELSE 0 END), 0) AS ontime,
                    COALESCE(SUM(CASE WHEN o.due >= :now3 AND o.due < :soon AND
                                       (o.kind <> '{$req}' OR o.timecompleted = 0) THEN 1 ELSE 0 END), 0) AS soon,
                    COUNT(DISTINCT CASE WHEN {$overdue} THEN o.userid END) AS people,
                    COALESCE(SUM(CASE WHEN {$overdue} THEN 1 ELSE 0 END), 0) AS overduerows,
                    COALESCE(SUM(CASE WHEN {$overdue} AND o.kind <> '{$req}' THEN 1 ELSE 0 END), 0) AS lapsed
               FROM {$table} o WHERE {$where}",
            $params + ['now1' => $now, 'now2' => $now, 'now3' => $now, 'soon' => $now + self::SOON_DAYS * DAYSECS]
        );
        $f->courses = $DB->get_records_sql(
            "SELECT o.courseid, MAX(o.name) AS name, COUNT(DISTINCT o.userid) AS people
               FROM {$table} o WHERE {$where} AND {$overdue}
           GROUP BY o.courseid ORDER BY COUNT(DISTINCT o.userid) DESC, MAX(o.name)",
            $params,
            0,
            self::ROWS
        );
        $f->groups = [];
        if ($field = self::field()) {
            $f->groups = $DB->get_records_sql(
                "SELECT pf.value, COUNT(DISTINCT o.userid) AS people
                   FROM {$table} o
                   JOIN {" . people::TABLE_FIELDS . "} pf ON pf.pass = :ppass AND pf.userid = o.userid AND pf.field = :pfield
                  WHERE {$where} AND {$overdue} AND pf.value <> ''
               GROUP BY pf.value ORDER BY COUNT(DISTINCT o.userid) DESC, pf.value",
                $params + ['ppass' => basedataset::get_complete_pass('people'), 'pfield' => $field['key']],
                0,
                self::ROWS
            );
        }
        $f->filtered = self::extra($filters, 'course') !== '' || self::extra($filters, 'field') !== '';
        return $f;
    }

    /**
     * Profile field of the Renewal periods page.
     *
     * @return array|null
     */
    private static function field(): ?array {
        return certifications::field();
    }

    /**
     * Headline: how many people are overdue.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $component = 'local_chronifycompliance';
        if (!required::get() && !(int) $this->figures($filters)->overduerows) {
            return get_string('report:overduetraining:headline:setup', $component);
        }
        $f = $this->figures($filters);
        if (!(int) $f->people) {
            return get_string('report:overduetraining:headline:none', $component);
        }
        return get_string('report:overduetraining:headline', $component, self::number($f->people));
    }

    /**
     * Required enrolments, done on time, overdue, due in the next 14 days.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:overduetraining:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        [$change, $tone] = ['', 'crit'];
        if (!$f->filtered) {
            $before = self::totals_before('overdue', 7)['overdue'] ?? null;
            [$change] = self::count_change((int) $f->people, $before);
        }
        return [
            ['label' => $s('enrolments'), 'value' => self::number($f->enrolments), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('ontime'), 'value' => (int) $f->due ? round($f->ontime / $f->due * 100) . '%' : '-',
                'sub' => (int) $f->due ? $s('ontime:sub') : '', 'tone' => 'ok'],
            ['label' => $s('overdue'), 'value' => self::number($f->people), 'sub' => $change, 'tone' => $tone],
            ['label' => $s('soon'), 'value' => self::number($f->soon), 'sub' => (int) $f->soon ? $s('soon:sub') : '',
                'tone' => 'warn'],
        ];
    }

    /**
     * Overdue by profile field value, and courses with the most overdue.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:overduetraining:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $tones = ['crit', 'warn'];
        $field = self::field();
        $groups = [];
        foreach (array_values($f->groups) as $i => $g) {
            $label = html_entity_decode(strip_tags(profile_fields::label_value($field['key'], $g->value)), ENT_QUOTES);
            $groups[] = [$label, (int) $g->people, self::number($g->people), $tones[$i] ?? 'ink'];
        }
        $courses = [];
        foreach (array_values($f->courses) as $i => $c) {
            $courses[] = [self::course_text($c->name), (int) $c->people, self::number($c->people), $tones[$i] ?? 'ink'];
        }
        $a = ['field' => $field ? \core_text::strtolower($field['label']) : ''];
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $field ? $s('card:groups', $a) : $s('card:groupsnone'), 'sub' => $s('card:groups:sub'),
                    'note' => $groups ? '' : $s((int) $f->people ? 'card:groups:novalues' : 'card:empty'),
                    'chart' => design::hbars($groups, 120)],
                ['title' => $s('card:courses'), 'sub' => $s('card:courses:sub'),
                    'note' => (int) $f->lapsed ? $s('card:courses:lapsed', ['lapsed' => self::number($f->lapsed),
                        'all' => self::number($f->overduerows)]) : ($courses ? '' : $s('card:empty')),
                    'chart' => design::hbars($courses, 160)],
            ],
        ]];
    }

    /**
     * One row per person and course overdue.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:overduetraining:col:' . $name, $component);
        $now = time();
        $field = self::field();
        $columns = [
            ['name' => 'person', 'title' => $title('person'), 'type' => self::TEXT, 'field' => 'lccu.lastname',
                'link' => ['url' => '/local/chronifycompliance/person.php', 'param' => 'id', 'field' => 'lccu.id'],
                'extra' => ['pfirstname' => 'lccu.firstname'],
                'format' => fn($v, $row) => self::person_name((object) ['firstname' => $row->pfirstname ?? '', 'lastname' => $v])],
            ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => '{alias}.name',
                'format' => fn($v) => self::course_text($v),
                'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
        ];
        if ($field) {
            $pass = basedataset::get_complete_pass('people');
            $key = $field['key'];
            $columns[] = ['name' => 'field', 'title' => new \lang_string('reports:col:profile', $component, $field['label']),
                'type' => self::TEXT,
                'field' => "(SELECT MAX(lccpf.value) FROM {" . people::TABLE_FIELDS . "} lccpf
                              WHERE lccpf.pass = {$pass} AND lccpf.userid = {alias}.userid AND lccpf.field = '{$key}')",
                'format' => fn($v) => html_entity_decode(strip_tags(profile_fields::label_value($key, $v)), ENT_QUOTES)];
        }
        $columns[] = ['name' => 'due', 'title' => $title('due'), 'type' => self::INT, 'right' => true,
            'field' => '{alias}.due', 'format' => fn($v) => self::short_date((int) $v)];
        $columns[] = ['name' => 'days', 'title' => $title('days'), 'type' => self::INT, 'right' => true,
            'field' => "({$now} - {alias}.due)", 'format' => fn($v) => self::number(max(1, ceil((int) $v / DAYSECS)))];
        $columns[] = ['name' => 'progress', 'title' => $title('progress'), 'type' => self::INT, 'right' => true,
            'field' => '{alias}.progress',
            'format' => fn($v) => (int) $v < 0 ? get_string('report:overduetraining:lapsed', $component) : (int) $v . '%'];
        $columns[] = self::person_time_column('report:overduetraining:col:time', '{alias}.userid', '{alias}.courseid');
        return [
            'table' => dataset::TABLE,
            'joins' => ['JOIN {user} lccu ON lccu.id = {alias}.userid'],
            'where' => $where . ' AND ' . dataset::overdue_sql('{alias}', $now),
            'params' => $params,
            'columns' => $columns,
            'sort' => ['days', SORT_DESC],
        ];
    }

    /**
     * Program managers, teachers and advisors, each cut to what they cover.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [\local_chronifycompliance\local\scope::COURSES, \local_chronifycompliance\local\scope::PEOPLE];
    }
}
