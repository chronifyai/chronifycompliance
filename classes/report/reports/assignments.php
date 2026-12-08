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

use local_chronifycompliance\data\datasets\assignments as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Assignments: what is waiting to be graded, how fast teachers grade, and which assignments come in late. Built from
 * the RepAssignments design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignments extends designed_report {
    /** @var int Teachers in the Time to grade card. */
    private const TEACHERS = 5;
    /** @var float Median days to grade from which a teacher shows in amber. */
    private const SLOW_DAYS = 4.0;
    /** @var float Median days to grade from which a teacher shows in red. */
    private const VERY_SLOW_DAYS = 6.0;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'assignments';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 110;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'assignments';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepAssignments';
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
     * The catalog watches the submissions waiting to be graded.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'up'];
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
        $options = [['value' => '', 'label' => get_string('report:assignments:allteachers', $component)]];
        $teachers = $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.firstname, u.lastname
               FROM {" . dataset::TABLE_ITEM . "} i
               JOIN {user} u ON u.id = i.teacherid
              WHERE i.pass = :pass
           ORDER BY u.lastname, u.firstname",
            ['pass' => $this->pass()]
        );
        foreach ($teachers as $teacher) {
            $options[] = ['value' => (string) $teacher->id, 'label' => self::person_name($teacher)];
        }
        return [
            design::scope_select($filters),
            ['name' => 'teacher', 'label' => get_string('report:assignments:teacher', $component),
                'options' => design::mark($options, self::extra($filters, 'teacher'))],
        ];
    }

    /**
     * Condition on submissions for the filters.
     *
     * @param filters $filters
     * @param string $alias Alias of the submissions table.
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scope, $params] = design::scope_sql($filters, "{$alias}.courseid");
        $where = "{$alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        $teacher = (int) self::extra($filters, 'teacher');
        if ($teacher > 0) {
            $where .= " AND {$alias}.assignid IN (SELECT ti.assignid FROM {" . dataset::TABLE_ITEM . "} ti
                                                  WHERE ti.pass = :tpass AND ti.teacherid = :teacher)";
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
        [$where, $params] = $this->where($filters, 's');
        $now = time();
        $from = self::from_time($filters);
        $before = $from - $filters->period * DAYSECS;
        $table = '{' . dataset::TABLE . '}';
        $f = $DB->get_record_sql(
            "SELECT COALESCE(SUM(s.waiting), 0) AS waiting,
                    COALESCE(SUM(CASE WHEN s.waiting = 1 AND s.timesubmitted < :week THEN 1 ELSE 0 END), 0) AS week,
                    COALESCE(SUM(CASE WHEN s.timesubmitted < :from1 AND (s.waiting = 1 OR s.timegraded >= :from2)
                                      THEN 1 ELSE 0 END), 0) AS waitingbefore,
                    COALESCE(SUM(CASE WHEN s.timesubmitted >= :from3 THEN 1 ELSE 0 END), 0) AS submitted,
                    COALESCE(SUM(CASE WHEN s.timesubmitted >= :from4 THEN s.late ELSE 0 END), 0) AS late
               FROM {$table} s
              WHERE {$where}",
            $params + ['week' => $now - 8 * DAYSECS, 'from1' => $from, 'from2' => $from, 'from3' => $from, 'from4' => $from]
        );
        $days = '(s.timegraded - s.timesubmitted) / ' . DAYSECS . '.0';
        $f->median = self::median($days, "FROM {$table} s WHERE {$where} AND s.timegraded >= :gfrom", $params + ['gfrom' => $from]);
        $f->medianbefore = self::median(
            $days,
            "FROM {$table} s WHERE {$where} AND s.timegraded >= :gbefore AND s.timegraded < :gto",
            $params + ['gbefore' => $before, 'gto' => $from]
        );
        $f->ages = $DB->get_record_sql(
            "SELECT COALESCE(SUM(CASE WHEN s.timesubmitted >= :a2 THEN 1 ELSE 0 END), 0) AS a0,
                    COALESCE(SUM(CASE WHEN s.timesubmitted < :a2b AND s.timesubmitted >= :a7 THEN 1 ELSE 0 END), 0) AS a3,
                    COALESCE(SUM(CASE WHEN s.timesubmitted < :a7b AND s.timesubmitted >= :a14 THEN 1 ELSE 0 END), 0) AS a8,
                    COALESCE(SUM(CASE WHEN s.timesubmitted < :a14b THEN 1 ELSE 0 END), 0) AS a15
               FROM {$table} s
              WHERE {$where} AND s.waiting = 1",
            $params + ['a2' => $now - 3 * DAYSECS, 'a2b' => $now - 3 * DAYSECS, 'a7' => $now - 8 * DAYSECS,
                'a7b' => $now - 8 * DAYSECS, 'a14' => $now - 15 * DAYSECS, 'a14b' => $now - 15 * DAYSECS]
        );
        $graders = $DB->get_records_sql(
            "SELECT s.graderid, COUNT(1) AS graded
               FROM {$table} s
              WHERE {$where} AND s.timegraded >= :gfrom AND s.graderid > 0
           GROUP BY s.graderid
           ORDER BY COUNT(1) DESC, s.graderid",
            $params + ['gfrom' => $from],
            0,
            self::TEACHERS
        );
        $f->teachers = [];
        if ($graders) {
            $users = $DB->get_records_list('user', 'id', array_keys($graders), '', 'id, firstname, lastname');
            foreach (array_keys($graders) as $graderid) {
                $median = self::median(
                    $days,
                    "FROM {$table} s WHERE {$where} AND s.timegraded >= :gfrom AND s.graderid = :grader",
                    $params + ['gfrom' => $from, 'grader' => $graderid]
                );
                $f->teachers[] = [self::person_name($users[$graderid] ?? null), (float) $median];
            }
            usort($f->teachers, fn($a, $b) => $a[1] <=> $b[1]);
        }
        return $f;
    }

    /**
     * Headline: what is waiting to be graded.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->waiting) {
            return get_string('report:assignments:headline:none', $component);
        }
        $a = ['waiting' => self::number($f->waiting), 'week' => self::number($f->week)];
        if (!(int) $f->week) {
            return get_string('report:assignments:headline:recent', $component, $a);
        }
        return get_string('report:assignments:headline', $component, $a);
    }

    /**
     * Waiting, waiting more than 7 days, median time to grade, submitted late.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:assignments:' . $id, $component, $a);
        $f = $this->figures($filters);
        $waiting = (int) $f->waiting;
        $before = (int) $f->waitingbefore;

        $waitingsub = '';
        $waitingtone = 'info';
        if ($before > 0) {
            $pct = (int) round(($waiting - $before) / $before * 100);
            $waitingsub = $pct === 0 ? $s('waiting:same') : $s('waiting:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
            $waitingtone = $pct > 0 ? 'crit' : ($pct < 0 ? 'ok' : 'info');
        }

        $mediansub = '';
        $mediantone = 'info';
        if ($f->median !== null && $f->medianbefore !== null) {
            $was = self::amount($f->medianbefore, 'day', 1);
            if (round($f->median, 1) < round($f->medianbefore, 1)) {
                [$mediansub, $mediantone] = [$s('median:down', $was), 'ok'];
            } else if (round($f->median, 1) > round($f->medianbefore, 1)) {
                [$mediansub, $mediantone] = [$s('median:up', $was), 'warn'];
            }
        }

        $submitted = (int) $f->submitted;
        return [
            ['label' => $s('waiting'), 'value' => self::number($waiting), 'sub' => $waitingsub, 'tone' => $waitingtone],
            ['label' => $s('week'), 'value' => self::number($f->week),
                'sub' => $waiting ? $s('week:share', (int) round($f->week / $waiting * 100)) : '',
                'tone' => (int) $f->week ? 'crit' : 'ok'],
            ['label' => $s('median'), 'value' => $f->median === null ? '-' : self::amount($f->median, 'day', 1),
                'sub' => $mediansub, 'tone' => $mediantone],
            ['label' => $s('late'), 'value' => ($submitted ? (int) round($f->late / $submitted * 100) : 0) . '%',
                'sub' => $s('late:of', self::number($submitted)), 'tone' => 'info'],
        ];
    }

    /**
     * Waiting by age, and time to grade by teacher.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:assignments:' . $id, $component, $a);
        $f = $this->figures($filters);
        $a = $f->ages;
        $old = (int) $a->a15;
        $teachers = [];
        foreach ($f->teachers as $i => [$name, $days]) {
            $tone = $days >= self::VERY_SLOW_DAYS ? 'crit' : ($days >= self::SLOW_DAYS ? 'warn' : ($i === 0 ? 'accent' : 'ink'));
            $teachers[] = [$name, round($days, 1), $s('daysshort', self::number($days, 1)), $tone];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                [
                    'title' => $s('card:age'),
                    'sub' => $s('card:age:sub'),
                    'note' => $old > 1 ? $s('card:age:note', self::number($old)) : ($old === 1 ? $s('card:age:noteone') : ''),
                    'chart' => design::hbars([
                        [$s('age:0'), (int) $a->a0, self::number($a->a0), 'accent'],
                        [$s('age:3'), (int) $a->a3, self::number($a->a3), 'ink'],
                        [$s('age:8'), (int) $a->a8, self::number($a->a8), 'warn'],
                        [$s('age:15'), $old, self::number($old), 'crit'],
                    ], 120),
                ],
                [
                    'title' => $s('card:teachers'),
                    'sub' => $s('card:teachers:sub'),
                    'note' => '',
                    'chart' => design::hbars($teachers, 120),
                ],
            ],
        ]];
    }

    /**
     * One row per assignment.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $where = "{alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        $teacher = (int) self::extra($filters, 'teacher');
        if ($teacher > 0) {
            $where .= ' AND {alias}.teacherid = :teacher';
            $params['teacher'] = $teacher;
        }
        $pass = $this->pass();
        $now = time();
        $from = self::from_time($filters);
        $sub = "FROM {" . dataset::TABLE . "} lccs WHERE lccs.pass = {$pass} AND lccs.assignid = {alias}.assignid";
        $title = fn(string $name) => new \lang_string('report:assignments:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE_ITEM,
            'joins' => [
                'LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'LEFT JOIN {user} lcct ON lcct.id = {alias}.teacherid',
            ],
            'where' => $where,
            'params' => $params,
            'columns' => [
                ['name' => 'assignment', 'title' => $title('assignment'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/mod/assign/view.php', 'param' => 'id', 'field' => '{alias}.cmid']],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'waiting', 'title' => $title('waiting'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(1) {$sub} AND lccs.waiting = 1)"],
                ['name' => 'oldest', 'title' => $title('oldest'), 'type' => self::INT, 'right' => true,
                    'field' => "COALESCE((SELECT {$now} - MIN(lccs.timesubmitted) {$sub} AND lccs.waiting = 1), 0)",
                    'format' => fn($v) => (int) $v > 0 ? self::amount(floor((int) $v / DAYSECS), 'day') : '-'],
                ['name' => 'late', 'title' => $title('late'), 'type' => self::PERCENT,
                    'field' => "(SELECT ROUND(100.0 * SUM(lccs.late) / COUNT(1)) {$sub} AND lccs.timesubmitted >= {$from})"],
                self::time_column('time', 'report:assignments:col:time', self::cm_time_sql('{alias}.cmid')),
                ['name' => 'teacher', 'title' => $title('teacher'), 'type' => self::TEXT, 'field' => 'lcct.lastname',
                    'link' => ['url' => '/local/chronifycompliance/person.php', 'param' => 'id', 'field' => 'lcct.id'],
                    'extra' => ['tfirstname' => 'lcct.firstname', 'tlastname' => 'lcct.lastname'],
                    'format' => fn($v, $row) => $row && $row->tlastname !== null
                        ? self::person_name((object) ['firstname' => $row->tfirstname, 'lastname' => $row->tlastname]) : ''],
            ],
            'sort' => ['waiting', SORT_DESC],
        ];
    }
}
