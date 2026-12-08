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

use local_chronifycompliance\data\datasets\grading as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Needs grading: each teacher's list of work to grade, across assignments, quiz answers graded by hand and graded
 * forums. Built from the RepNeedsGrading design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class needsgrading extends designed_report {
    /** @var int Teachers in the card. */
    private const TEACHERS = 5;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'needsgrading';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 111;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'grading';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepNeedsGrading';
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
     * The catalog watches the work waiting for a grade.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'up'];
    }

    /**
     * Work waiting now: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Course or category, and teacher.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $options = [['value' => '', 'label' => get_string('report:needsgrading:allteachers', $component)]];
        $teachers = $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.firstname, u.lastname
               FROM {" . dataset::TABLE_TEACHER . "} t
               JOIN {user} u ON u.id = t.teacherid
              WHERE t.pass = :pass
           ORDER BY u.lastname, u.firstname",
            ['pass' => $this->pass()]
        );
        foreach ($teachers as $teacher) {
            $options[] = ['value' => (string) $teacher->id, 'label' => self::person_name($teacher)];
        }
        return [
            design::scope_select($filters),
            ['name' => 'teacher', 'label' => get_string('report:needsgrading:teacher', $component),
                'options' => design::mark($options, self::extra($filters, 'teacher'))],
        ];
    }

    /**
     * Condition on a table with a course id for the filters.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scope, $params] = design::scope_sql($filters, "{$alias}.courseid");
        $where = "{$alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        $teacher = (int) self::extra($filters, 'teacher');
        if ($teacher > 0) {
            $where .= " AND {$alias}.courseid IN (SELECT ft.courseid FROM {" . dataset::TABLE_TEACHER . "} ft
                                                  WHERE ft.pass = :tpass AND ft.teacherid = :teacher)";
            $params += ['tpass' => $this->pass(), 'teacher' => $teacher];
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
        [$where, $params] = $this->where($filters, 'w');
        [$twhere, $tparams] = $this->where($filters, 't');
        $wait = '{' . dataset::TABLE . '}';
        $teach = '{' . dataset::TABLE_TEACHER . '}';
        $f = $DB->get_record_sql(
            "SELECT COALESCE(SUM(w.waiting), 0) AS waiting, COALESCE(SUM(w.week), 0) AS week,
                    COUNT(DISTINCT CASE WHEN w.waiting > 0 THEN w.courseid END) AS courses,
                    MIN(CASE WHEN w.oldest > 0 THEN w.oldest END) AS oldest
               FROM {$wait} w WHERE {$where}",
            $params
        );
        $t = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT CASE WHEN t.teacherid > 0 THEN t.teacherid END) AS teachers,
                    COUNT(DISTINCT t.courseid) AS allcourses,
                    COUNT(DISTINCT CASE WHEN t.teacherid > 0 AND EXISTS (SELECT 1 FROM {$wait} tw
                        WHERE tw.pass = t.pass AND tw.courseid = t.courseid AND tw.waiting > 0) THEN t.teacherid END) AS busy
               FROM {$teach} t WHERE {$twhere}",
            $tparams
        );
        $f->teachers = (int) $t->teachers;
        $f->busy = (int) $t->busy;
        $f->allcourses = (int) $t->allcourses;
        $f->kinds = $DB->get_records_sql_menu(
            "SELECT w.kind, SUM(w.waiting) FROM {$wait} w WHERE {$where} GROUP BY w.kind",
            $params
        );
        $f->top = $DB->get_records_sql(
            "SELECT t.teacherid, SUM(w.waiting) AS waiting, MIN(CASE WHEN w.oldest > 0 THEN w.oldest END) AS oldest
               FROM {$teach} t
               JOIN {$wait} w ON w.pass = t.pass AND w.courseid = t.courseid
              WHERE {$twhere} AND t.teacherid > 0 AND w.waiting > 0
           GROUP BY t.teacherid
           ORDER BY SUM(w.waiting) DESC, t.teacherid",
            $tparams,
            0,
            self::TEACHERS
        );
        $f->users = $f->top ? $DB->get_records_list('user', 'id', array_keys($f->top), '', 'id, firstname, lastname') : [];
        return $f;
    }

    /**
     * Days since a time, whole days.
     *
     * @param int|null $time
     * @return int
     */
    private static function days_since(?int $time): int {
        return $time ? max(0, (int) floor((time() - $time) / DAYSECS)) : 0;
    }

    /**
     * Headline: how much work waits, and the oldest.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->waiting) {
            return get_string('report:needsgrading:headline:none', $component);
        }
        $key = (int) $f->waiting === 1 ? 'report:needsgrading:headline:one' : 'report:needsgrading:headline';
        return get_string($key, $component, ['waiting' => self::number($f->waiting),
            'oldest' => self::amount(self::days_since((int) $f->oldest), 'day')]);
    }

    /**
     * Waiting, waiting over 7 days, teachers with work waiting, courses with work waiting.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:needsgrading:' . $id, $component, $a);
        $f = $this->figures($filters);
        $waiting = (int) $f->waiting;
        $before = null;
        if (self::extra($filters, 'scope') === '' && !(int) self::extra($filters, 'teacher')) {
            $then = self::totals_before('grading', 7);
            $before = isset($then['waiting']) ? (int) $then['waiting'] : null;
        }
        [$sub, $tone] = self::count_change($waiting, $before);
        return [
            ['label' => $s('waiting'), 'value' => self::number($waiting), 'sub' => $sub, 'tone' => $tone],
            ['label' => $s('week'), 'value' => self::number($f->week),
                'sub' => $waiting ? $s('week:share', (int) round($f->week / $waiting * 100)) : '',
                'tone' => (int) $f->week ? 'crit' : 'ok'],
            ['label' => $s('teachers'), 'value' => self::number($f->busy), 'sub' => $s('teachers:of', self::number($f->teachers)),
                'tone' => 'info'],
            ['label' => $s('courses'), 'value' => self::number($f->courses),
                'sub' => $s('courses:of', self::number($f->allcourses)), 'tone' => 'info'],
        ];
    }

    /**
     * Waiting by kind, and the teachers with the most waiting.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:needsgrading:' . $id, $component, $a);
        $f = $this->figures($filters);
        $kinds = [];
        foreach ([dataset::KIND_ASSIGN, dataset::KIND_QUIZ, dataset::KIND_FORUM] as $kind) {
            $n = (int) ($f->kinds[$kind] ?? 0);
            $kinds[] = [$s('kind:' . $kind), $n, self::number($n), 'ink'];
        }
        $teachers = [];
        foreach ($f->top as $teacherid => $row) {
            $days = self::days_since((int) $row->oldest);
            $tone = $days >= 21 ? 'crit' : ($days >= 14 ? 'warn' : ($days <= 3 ? 'accent' : 'ink'));
            $teachers[] = [self::person_name($f->users[$teacherid] ?? null), (int) $row->waiting, self::number($row->waiting),
                $tone];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $s('card:kind'), 'sub' => $s('card:kind:sub'), 'note' => $s('card:kind:note'),
                    'chart' => design::hbars($kinds, 120)],
                ['title' => $s('card:teachers'), 'sub' => $s('card:teachers:sub'), 'note' => '',
                    'chart' => design::hbars($teachers, 120)],
            ],
        ]];
    }

    /**
     * One row per teacher and course with work waiting.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $pass = $this->pass();
        $wait = '{' . dataset::TABLE . '}';
        $where = "{alias}.pass = :pass AND {$scope}
                  AND EXISTS (SELECT 1 FROM {$wait} ew WHERE ew.pass = {$pass} AND ew.courseid = {alias}.courseid
                                                         AND ew.waiting > 0)";
        $params['pass'] = $pass;
        $teacher = (int) self::extra($filters, 'teacher');
        if ($teacher > 0) {
            $where .= ' AND {alias}.teacherid = :teacher';
            $params['teacher'] = $teacher;
        }
        $now = time();
        $weekday = \local_chronifycompliance\local\timetrack::day($now - 6 * DAYSECS);
        $sum = fn(string $kind) => "COALESCE((SELECT SUM(kw.waiting) FROM {$wait} kw WHERE kw.pass = {$pass}
                                     AND kw.courseid = {alias}.courseid AND kw.kind = '{$kind}'), 0)";
        $title = fn(string $name) => new \lang_string('report:needsgrading:col:' . $name, $component);
        return [
            'table' => dataset::TABLE_TEACHER,
            'joins' => [
                'LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'LEFT JOIN {user} lcct ON lcct.id = {alias}.teacherid',
            ],
            'where' => $where,
            'params' => $params,
            'columns' => [
                ['name' => 'teacher', 'title' => $title('teacher'), 'type' => self::TEXT, 'field' => 'lcct.lastname',
                    'link' => ['url' => '/local/chronifycompliance/person.php', 'param' => 'id', 'field' => 'lcct.id'],
                    'extra' => ['tfirstname' => 'lcct.firstname', 'tlastname' => 'lcct.lastname'],
                    'format' => fn($v, $row) => $row && $row->tlastname !== null
                        ? self::person_name((object) ['firstname' => $row->tfirstname, 'lastname' => $row->tlastname])
                        : get_string('report:needsgrading:noteacher', $component)],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
                ['name' => 'assignments', 'title' => $title('assignments'), 'type' => self::INT,
                    'field' => $sum(dataset::KIND_ASSIGN)],
                ['name' => 'quiz', 'title' => $title('quiz'), 'type' => self::INT, 'field' => $sum(dataset::KIND_QUIZ)],
                ['name' => 'forums', 'title' => $title('forums'), 'type' => self::INT, 'field' => $sum(dataset::KIND_FORUM)],
                ['name' => 'oldest', 'title' => $title('oldest'), 'type' => self::INT, 'right' => true,
                    'field' => "COALESCE((SELECT {$now} - MIN(ow.oldest) FROM {$wait} ow WHERE ow.pass = {$pass}
                                AND ow.courseid = {alias}.courseid AND ow.waiting > 0 AND ow.oldest > 0), 0)",
                    'format' => fn($v) => (int) $v > 0 ? self::amount(floor((int) $v / DAYSECS), 'day') : '-'],
                ['name' => 'grading', 'title' => $title('grading'), 'type' => self::INT, 'right' => true,
                    'field' => self::time_sum_sql("td.userid = {alias}.teacherid AND td.courseid = {alias}.courseid
                                                   AND td.kind = 'grading' AND td.day >= {$weekday}"),
                    'format' => fn($v) => self::active_time((int) $v)],
            ],
            'sort' => ['oldest', SORT_DESC],
        ];
    }
}
