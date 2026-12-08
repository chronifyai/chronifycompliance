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
use local_chronifycompliance\data\datasets\forums;
use local_chronifycompliance\data\datasets\grading as dataset;
use local_chronifycompliance\data\datasets\sessions;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Teacher activity: whether teachers visit their courses, reply to learners and keep up with grading. Teachers and
 * their courses come from the grading dataset, days in a course from the sessions dataset, and replies from the
 * forums dataset. Built from the RepTeacherActivity design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacheractivity extends designed_report {
    /** @var int Days without a teacher in the course that count as no teacher activity. */
    public const AWAY_DAYS = 14;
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
        return 'teacheractivity';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 42;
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
        return 'RepTeacherActivity';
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
     * The catalog watches courses with no teacher activity.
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
     * Day as YYYYMMDD of a time.
     *
     * @param int $time
     * @return int
     */
    private static function day(int $time): int {
        return (new sessions())->day($time);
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
        $teach = '{' . dataset::TABLE_TEACHER . '}';
        $ses = '{' . sessions::TABLE . '}';
        $where = "t.pass = :pass AND {$scope}";
        $from = self::from_time($filters);
        $away = self::day(time() - (self::AWAY_DAYS - 1) * DAYSECS);
        $f = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT CASE WHEN t.teacherid > 0 THEN t.teacherid END) AS teachers,
                    COUNT(DISTINCT CASE WHEN t.teacherid > 0 AND EXISTS (SELECT 1 FROM {$ses} s
                        WHERE s.userid = t.teacherid AND s.courseid = t.courseid AND s.day >= :from)
                        THEN t.teacherid END) AS active,
                    COUNT(DISTINCT CASE WHEN t.teacherid = 0 AND t.learners > 0 THEN t.courseid END) AS noteacher
               FROM {$teach} t WHERE {$where}",
            $params + ['from' => self::day($from)]
        );
        $f->away = (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT t.courseid) FROM {$teach} t
              WHERE {$where} AND t.teacherid > 0 AND t.learners > 0
                AND NOT EXISTS (SELECT 1 FROM {$teach} t2 JOIN {$ses} s ON s.userid = t2.teacherid AND s.courseid = t2.courseid
                                 WHERE t2.pass = t.pass AND t2.courseid = t.courseid AND s.day >= :away)",
            $params + ['away' => $away]
        );

        // Time to the first reply in forums of these courses, this period and the one before.
        [$fscope, $fparams] = design::scope_sql($filters, 'p.courseid');
        $fpass = basedataset::get_complete_pass('forums');
        $replies = "FROM {" . forums::TABLE . "} p WHERE p.pass = :fpass AND {$fscope} AND p.isstart = 1 AND p.replytime > 0
                      AND p.created >= :rfrom AND p.created < :rto";
        $f->reply = self::median('p.replytime', $replies, $fparams + ['fpass' => $fpass, 'rfrom' => $from, 'rto' => time() + 1]);
        $f->replybefore = self::median(
            'p.replytime',
            $replies,
            $fparams + ['fpass' => $fpass, 'rfrom' => $from - $filters->period * DAYSECS, 'rto' => $from]
        );

        // Teachers active each week.
        $tz = \core_date::get_server_timezone();
        $monday = usergetmidnight(strtotime('monday this week', time()), $tz);
        $start = $monday - (self::WEEKS - 1) * WEEKSECS;
        $rs = $DB->get_recordset_sql(
            "SELECT DISTINCT s.userid, s.day FROM {$ses} s
               JOIN {$teach} t ON t.teacherid = s.userid AND t.courseid = s.courseid
              WHERE {$where} AND t.teacherid > 0 AND s.day >= :start",
            $params + ['start' => self::day($start)]
        );
        $weeks = array_fill(0, self::WEEKS, []);
        foreach ($rs as $r) {
            $d = \DateTime::createFromFormat('Ymd H:i', $r->day . ' 12:00', \core_date::get_server_timezone_object());
            $i = (int) floor(($d->getTimestamp() - $start) / WEEKSECS);
            if ($i >= 0 && $i < self::WEEKS) {
                $weeks[$i][(int) $r->userid] = true;
            }
        }
        $rs->close();
        $f->weeks = [];
        foreach ($weeks as $i => $users) {
            $time = $start + $i * WEEKSECS;
            $f->weeks[] = [self::month_label($time) . ' ' . userdate($time, '%d', 99, false), count($users)];
        }

        // Courses without a teacher, and courses whose teachers were away longest.
        $f->noteachers = $DB->get_records_sql(
            "SELECT t.courseid, MAX(t.learners) AS learners, MAX(c.fullname) AS name
               FROM {$teach} t JOIN {course} c ON c.id = t.courseid
              WHERE {$where} AND t.teacherid = 0 AND t.learners > 0
           GROUP BY t.courseid ORDER BY MAX(t.learners) DESC, t.courseid",
            $params,
            0,
            self::COURSES
        );
        $f->longest = $DB->get_records_sql(
            "SELECT t.courseid, MAX(t.lastaccess) AS lastaccess, MAX(c.fullname) AS name
               FROM {$teach} t JOIN {course} c ON c.id = t.courseid
              WHERE {$where} AND t.teacherid > 0 AND t.learners > 0
           GROUP BY t.courseid ORDER BY MAX(t.lastaccess) ASC, t.courseid",
            $params,
            0,
            self::COURSES
        );
        return $f;
    }

    /**
     * Headline: courses with no teacher activity.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!$f->away) {
            return get_string('report:teacheractivity:headline:none', $component, self::AWAY_DAYS);
        }
        return get_string(
            $f->away === 1 ? 'report:teacheractivity:headline:one' : 'report:teacheractivity:headline',
            $component,
            ['courses' => self::number($f->away), 'days' => self::AWAY_DAYS]
        );
    }

    /**
     * Active teachers, courses without a teacher, courses with no teacher activity, time to the first forum reply.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:teacheractivity:' . $id, $component, $a);
        $f = $this->figures($filters);
        $before = null;
        if (self::extra($filters, 'scope') === '') {
            $then = self::totals_before('grading', 7);
            $before = isset($then['awaycourses']) ? (int) $then['awaycourses'] : null;
        }
        [$awaysub, $awaytone] = self::count_change($f->away, $before);
        if ($awaysub === '' && $f->away) {
            $awaytone = 'crit';
        }
        $replysub = '';
        $replytone = 'info';
        if ($f->reply !== null && $f->replybefore !== null && round($f->reply / HOURSECS) !== round($f->replybefore / HOURSECS)) {
            $was = self::duration_text((int) $f->replybefore);
            [$replysub, $replytone] = $f->reply < $f->replybefore ? [$s('reply:down', $was), 'ok'] : [$s('reply:up', $was), 'warn'];
        }
        return [
            ['label' => $s('active'), 'value' => self::number($f->active), 'sub' => $s('active:of', self::number($f->teachers)),
                'tone' => 'info'],
            ['label' => $s('noteacher'), 'value' => self::number($f->noteacher), 'sub' => $f->noteacher ? $s('noteacher:sub') : '',
                'tone' => $f->noteacher ? 'crit' : 'ok'],
            ['label' => $s('away', self::AWAY_DAYS), 'value' => self::number($f->away), 'sub' => $awaysub, 'tone' => $awaytone],
            ['label' => $s('reply'), 'value' => $f->reply === null ? '-' : self::duration_text((int) $f->reply), 'sub' => $replysub,
                'tone' => $replytone],
        ];
    }

    /**
     * Teachers active each week; courses without a teacher; courses whose teachers were away longest.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:teacheractivity:' . $id, $component, $a);
        $f = $this->figures($filters);
        $last = count($f->weeks) - 1;
        $cols = [];
        foreach ($f->weeks as $i => [$label, $n]) {
            $cols[] = [$label, $n, $i === $last ? 'accent' : 'ink'];
        }
        $none = [];
        $i = 0;
        foreach ($f->noteachers as $c) {
            $none[] = [self::course_text($c->name), (int) $c->learners, self::number($c->learners), $i++ === 0 ? 'crit' : 'ink'];
        }
        $longest = [];
        foreach ($f->longest as $c) {
            $days = (int) $c->lastaccess ? (int) floor((time() - (int) $c->lastaccess) / DAYSECS) : 0;
            $tone = !(int) $c->lastaccess || $days >= 28 ? 'crit' : ($days >= 16 ? 'warn' : 'ink');
            $longest[] = [self::course_text($c->name), (int) $c->lastaccess ? $days : 0,
                (int) $c->lastaccess ? $s('daysshort', self::number($days)) : get_string('design:never', $component), $tone];
        }
        return [
            ['ratio' => null, 'cards' => [['title' => $s('card:weeks'), 'sub' => $s('card:weeks:sub'), 'note' => '',
                'chart' => design::columns($cols, 170)]]],
            ['ratio' => '3fr 2fr', 'cards' => [
                ['title' => $s('card:noteacher'), 'sub' => $s('card:noteacher:sub'), 'note' => '',
                    'chart' => design::hbars($none, 160)],
                ['title' => $s('card:longest'), 'sub' => $s('card:longest:sub'), 'note' => '',
                    'chart' => design::hbars($longest, 160)],
            ]],
        ];
    }

    /**
     * One row per teacher and course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $params['pass'] = $this->pass();
        $from = self::day(self::from_time($filters));
        $rfrom = self::from_time($filters);
        $fpass = basedataset::get_complete_pass('forums');
        $pass = $this->pass();
        $now = time();
        $title = fn(string $name) => new \lang_string('report:teacheractivity:col:' . $name, $component);
        return [
            'table' => dataset::TABLE_TEACHER,
            'joins' => [
                'LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'JOIN {user} lcct ON lcct.id = {alias}.teacherid',
            ],
            'where' => "{alias}.pass = :pass AND {alias}.teacherid > 0 AND {$scope}",
            'params' => $params,
            'columns' => [
                ['name' => 'teacher', 'title' => $title('teacher'), 'type' => self::TEXT, 'field' => 'lcct.lastname',
                    'link' => ['url' => '/local/chronifycompliance/person.php', 'param' => 'id', 'field' => 'lcct.id'],
                    'extra' => ['tfirstname' => 'lcct.firstname', 'tlastname' => 'lcct.lastname'],
                    'format' => fn($v, $row) => $row ? self::person_name((object) ['firstname' => $row->tfirstname,
                        'lastname' => $row->tlastname]) : ''],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
                ['name' => 'lastaccess', 'title' => $title('lastaccess'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.lastaccess', 'format' => fn($v) => self::days_ago((int) $v)],
                ['name' => 'days', 'title' => $title('days'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(DISTINCT ds.day) FROM {" . sessions::TABLE . "} ds
                                 WHERE ds.userid = {alias}.teacherid AND ds.courseid = {alias}.courseid AND ds.day >= {$from})"],
                ['name' => 'hours', 'title' => $title('hours'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT COALESCE(SUM(dt2.seconds), 0) FROM " . timetrack::days_sql() . " dt2
                                  WHERE dt2.userid = {alias}.teacherid AND dt2.courseid = {alias}.courseid AND dt2.day >= {$from})",
                    'format' => fn($v) => self::active_time((int) $v)],
                ['name' => 'reply', 'title' => $title('reply'), 'type' => self::INT, 'right' => true,
                    'field' => "COALESCE((SELECT AVG(fp.replytime) FROM {" . forums::TABLE . "} fp WHERE fp.pass = {$fpass}
                                AND fp.courseid = {alias}.courseid AND fp.isstart = 1 AND fp.replytime > 0
                                AND fp.created >= {$rfrom} AND fp.created <= {$now}), 0)",
                    'format' => fn($v) => (int) $v > 0 ? self::duration_text((int) $v) : '-'],
                ['name' => 'waiting', 'title' => $title('waiting'), 'type' => self::INT,
                    'field' => "COALESCE((SELECT SUM(gw.waiting) FROM {" . dataset::TABLE . "} gw WHERE gw.pass = {$pass}
                                AND gw.courseid = {alias}.courseid), 0)"],
            ],
            'sort' => ['lastaccess', SORT_ASC],
        ];
    }

    /**
     * Last access in days: Today, 1 day ago, 31 days ago, or Never.
     *
     * @param int $time
     * @return string
     */
    private static function days_ago(int $time): string {
        $component = 'local_chronifycompliance';
        if ($time <= 0) {
            return get_string('design:never', $component);
        }
        $days = (int) floor((usergetmidnight(time()) - usergetmidnight($time)) / DAYSECS);
        if ($days <= 0) {
            return get_string('design:today', $component);
        }
        return get_string('design:ago', $component, self::amount($days, 'day'));
    }
}
