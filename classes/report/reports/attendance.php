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

use local_chronifycompliance\data\datasets\attendance as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Attendance: who misses sessions recorded with the Attendance activity (mod_attendance), and past sessions with no
 * record yet. Shown only when the activity is installed. Built from the RepAttendance design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attendance extends designed_report {
    /** @var int Weeks in the chart. */
    private const WEEKS = 6;
    /** @var int Courses in each card. */
    private const COURSES = 4;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'attendance';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 121;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'attendance';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepAttendance';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_ENGAGEMENT;
    }

    /**
     * Shown when the Attendance activity is installed.
     *
     * @return bool
     */
    public function is_available(): bool {
        return dataset::is_installed();
    }

    /**
     * The catalog watches learners below the threshold.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * Course or category, and profile field value.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $selects = [design::scope_select($filters)];
        if ($field = self::field_select($filters)) {
            $selects[] = $field;
        }
        return $selects;
    }

    /**
     * Rate of present or late among the learners recorded, as a SQL expression on sums.
     *
     * @return string
     */
    private static function counts(): string {
        return "COALESCE(SUM(CASE WHEN l.kind = '" . dataset::PRESENT . "' THEN 1 ELSE 0 END), 0) AS present,
                COALESCE(SUM(CASE WHEN l.kind = '" . dataset::LATE . "' THEN 1 ELSE 0 END), 0) AS late,
                COALESCE(SUM(CASE WHEN l.kind = '" . dataset::ABSENT . "' THEN 1 ELSE 0 END), 0) AS absent";
    }

    /**
     * Rate in percent, or null with nobody recorded.
     *
     * @param \stdClass $r With present, late and absent.
     * @return float|null
     */
    private static function rate(\stdClass $r): ?float {
        $all = (int) $r->present + (int) $r->late + (int) $r->absent;
        return $all ? ((int) $r->present + (int) $r->late) / $all * 100 : null;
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
        $pass = $this->pass();
        $from = self::from_time($filters);
        $now = time();
        [$scope, $sparams] = design::scope_sql($filters, 's.courseid');
        $sess = '{' . dataset::TABLE_SESSION . '}';
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS held, COALESCE(SUM(CASE WHEN s.taken = 0 THEN 1 ELSE 0 END), 0) AS nottaken
               FROM {$sess} s WHERE s.pass = :pass AND {$scope} AND s.sessdate >= :from AND s.sessdate <= :now",
            $sparams + ['pass' => $pass, 'from' => $from, 'now' => $now]
        );
        $f->nottakencourses = $DB->get_records_sql(
            "SELECT s.courseid, MAX(c.fullname) AS name, COUNT(1) AS sessions
               FROM {$sess} s JOIN {course} c ON c.id = s.courseid
              WHERE s.pass = :pass AND {$scope} AND s.taken = 0 AND s.sessdate >= :from AND s.sessdate <= :now
           GROUP BY s.courseid ORDER BY COUNT(1) DESC, MAX(c.fullname)",
            $sparams + ['pass' => $pass, 'from' => $from, 'now' => $now],
            0,
            self::COURSES
        );

        [$lscope, $lparams] = design::scope_sql($filters, 'l.courseid');
        [$fsql, $fparams] = self::field_sql($filters, 'l.userid');
        $log = '{' . dataset::TABLE . '}';
        $where = "l.pass = :pass AND {$lscope} AND {$fsql}";
        $params = $lparams + $fparams + ['pass' => $pass];
        $f->now = $DB->get_record_sql(
            "SELECT " . self::counts() . " FROM {$log} l WHERE {$where} AND l.sessdate >= :from",
            $params + ['from' => $from]
        );
        $f->before = $DB->get_record_sql(
            "SELECT " . self::counts() . " FROM {$log} l WHERE {$where} AND l.sessdate >= :from AND l.sessdate < :to",
            $params + ['from' => $from - $filters->period * DAYSECS, 'to' => $from]
        );

        // Learners and those below the threshold, per course in the period.
        $threshold = dataset::threshold();
        $f->learners = 0;
        $f->below = [];
        $rs = $DB->get_recordset_sql(
            "SELECT l.userid, l.courseid, " . self::counts() . "
               FROM {$log} l WHERE {$where} AND l.sessdate >= :from GROUP BY l.userid, l.courseid",
            $params + ['from' => $from]
        );
        $learners = [];
        foreach ($rs as $r) {
            $rate = self::rate($r);
            if ($rate === null) {
                continue;
            }
            $learners[(int) $r->userid] = true;
            if ($rate < $threshold) {
                $f->below[(int) $r->userid] = true;
            }
        }
        $rs->close();
        $f->learners = count($learners);

        // Courses with the lowest rate.
        $f->courses = [];
        $rs = $DB->get_recordset_sql(
            "SELECT l.courseid, MAX(c.fullname) AS name, " . self::counts() . "
               FROM {$log} l JOIN {course} c ON c.id = l.courseid
              WHERE {$where} AND l.sessdate >= :from GROUP BY l.courseid",
            $params + ['from' => $from]
        );
        foreach ($rs as $r) {
            if (($rate = self::rate($r)) !== null) {
                $f->courses[] = [$r->name, $rate];
            }
        }
        $rs->close();
        usort($f->courses, fn($a, $b) => [$a[1], $a[0]] <=> [$b[1], $b[0]]);
        $f->courses = array_slice($f->courses, 0, self::COURSES);

        // Rate each week.
        $tz = \core_date::get_server_timezone();
        $monday = usergetmidnight(strtotime('monday this week', $now), $tz);
        $start = $monday - (self::WEEKS - 1) * WEEKSECS;
        $f->weeks = [];
        for ($i = 0; $i < self::WEEKS; $i++) {
            $time = $start + $i * WEEKSECS;
            $r = $DB->get_record_sql(
                "SELECT " . self::counts() . " FROM {$log} l WHERE {$where} AND l.sessdate >= :wfrom AND l.sessdate < :wto",
                $params + ['wfrom' => $time, 'wto' => $time + WEEKSECS]
            );
            $f->weeks[] = [self::month_label($time) . ' ' . userdate($time, '%d', 99, false), self::rate($r)];
        }
        return $f;
    }

    /**
     * Headline: learners below the threshold.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $component = 'local_chronifycompliance';
        $f = $this->figures($filters);
        if (!$f->learners) {
            return get_string('report:attendance:headline:none', $component);
        }
        return get_string('report:attendance:headline', $component, ['count' => self::number(count($f->below)),
            'threshold' => dataset::threshold()]);
    }

    /**
     * Sessions held, attendance rate, below the threshold, sessions not taken.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:attendance:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $rate = self::rate($f->now);
        $before = self::rate($f->before);
        $sub = '';
        $tone = 'ok';
        if ($rate !== null && $before !== null) {
            $diff = (int) round($rate - $before);
            $sub = $diff === 0 ? $s('rate:same')
                : $s($diff > 0 ? 'rate:up' : 'rate:down', abs($diff));
            $tone = $diff < 0 ? 'warn' : 'ok';
        }
        $threshold = dataset::threshold();
        return [
            ['label' => $s('held'), 'value' => self::number($f->held), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('rate'), 'value' => $rate === null ? '-' : round($rate) . '%', 'sub' => $sub, 'tone' => $tone],
            ['label' => $s('below', $threshold), 'value' => self::number(count($f->below)),
                'sub' => $f->learners ? $s('below:sub', self::number($f->learners)) : '', 'tone' => 'crit'],
            ['label' => $s('nottaken'), 'value' => self::number($f->nottaken), 'sub' => $s('nottaken:sub'), 'tone' => 'warn'],
        ];
    }

    /**
     * Rate each week; courses with the lowest rate and sessions not taken.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:attendance:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $cols = [];
        $last = count($f->weeks) - 1;
        foreach ($f->weeks as $i => [$label, $rate]) {
            $cols[] = [$label, $rate === null ? 0 : (int) round($rate), $i === $last ? 'accent' : 'ink'];
        }
        $threshold = dataset::threshold();
        $courses = [];
        foreach ($f->courses as $i => [$name, $rate]) {
            $tone = $rate < $threshold ? ($i === 0 ? 'crit' : 'warn') : ($i === count($f->courses) - 1 ? 'accent' : 'ink');
            $courses[] = [self::course_text($name), (int) round($rate), round($rate) . '%', $tone];
        }
        $nottaken = [];
        foreach (array_values($f->nottakencourses) as $i => $c) {
            $nottaken[] = [self::course_text($c->name), (int) $c->sessions, self::number($c->sessions), $i === 0 ? 'warn' : 'ink'];
        }
        return [
            ['ratio' => null, 'cards' => [[
                'title' => $s('card:weeks'), 'sub' => $s('card:rate:sub'), 'note' => '',
                'chart' => design::columns($cols, 170),
            ]]],
            ['ratio' => '3fr 2fr', 'cards' => [
                ['title' => $s('card:courses'), 'sub' => $s('card:rate:sub'), 'note' => $courses ? '' : $s('card:empty'),
                    'chart' => design::hbars($courses, 160)],
                ['title' => $s('card:nottaken'), 'sub' => $s('card:nottaken:sub'),
                    'note' => $nottaken ? '' : $s('card:nottaken:none'), 'chart' => design::hbars($nottaken, 160)],
            ]],
        ];
    }

    /**
     * One row per learner and course with a session in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:attendance:col:' . $name, $component);
        $pass = $this->pass();
        $from = self::from_time($filters);
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        [$fsql, $fparams] = self::field_sql($filters, '{alias}.userid');
        $log = '{' . dataset::TABLE . '}';
        $same = "a.pass = {$pass} AND a.userid = {alias}.userid AND a.courseid = {alias}.courseid AND a.sessdate >= {$from}";
        $count = fn(string $kinds) => "(SELECT COUNT(1) FROM {$log} a WHERE {$same} AND a.kind IN ({$kinds}))";
        $p = "'" . dataset::PRESENT . "'";
        $l = "'" . dataset::LATE . "'";
        $x = "'" . dataset::ABSENT . "'";
        return [
            'table' => dataset::TABLE_USER,
            'joins' => ['JOIN {user} lccu ON lccu.id = {alias}.userid', 'JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {$scope} AND {$fsql} AND {alias}.lastsession >= :from",
            'params' => $params + $fparams + ['pass' => $pass, 'from' => $from],
            'columns' => [
                ['name' => 'learner', 'title' => $title('learner'), 'type' => self::TEXT, 'field' => 'lccu.lastname',
                    'link' => ['url' => '/local/chronifycompliance/person.php', 'param' => 'id', 'field' => 'lccu.id'],
                    'extra' => ['pfirstname' => 'lccu.firstname'],
                    'format' => fn($v, $row) => self::person_name((object) ['firstname' => $row->pfirstname ?? '',
                        'lastname' => $v])],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
                ['name' => 'sessions', 'title' => $title('sessions'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT COUNT(1) FROM {$log} a WHERE {$same})"],
                ['name' => 'present', 'title' => $title('present'), 'type' => self::INT, 'right' => true,
                    'field' => $count($p)],
                ['name' => 'late', 'title' => $title('late'), 'type' => self::INT, 'right' => true, 'field' => $count($l)],
                ['name' => 'absent', 'title' => $title('absent'), 'type' => self::INT, 'right' => true, 'field' => $count($x)],
                ['name' => 'rate', 'title' => $title('rate'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT CASE WHEN COUNT(1) = 0 THEN -1 ELSE
                                    100 * SUM(CASE WHEN a.kind IN ({$p}, {$l}) THEN 1 ELSE 0 END) / COUNT(1) END
                                   FROM {$log} a WHERE {$same} AND a.kind IN ({$p}, {$l}, {$x}))",
                    'format' => fn($v) => (int) $v < 0 ? '-' : (int) $v . '%'],
            ],
            'sort' => ['rate', SORT_ASC],
        ];
    }
}
