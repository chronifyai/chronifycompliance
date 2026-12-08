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
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\data\datasets\sessions;
use local_chronifycompliance\data\datasets\timespent as dataset;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Time spent: an estimate of the time learners spend in courses, from clicks grouped into sessions. Daily seconds come
 * from the sessions dataset, figures per course from the timespent dataset, learners and completions from the course
 * progress dataset. Built from the RepTimeSpent design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timespent extends designed_report {
    /** @var int Courses in the card. */
    private const COURSES = 5;
    /** @var int Learners a course needs to show in the card. */
    private const MIN_LEARNERS = 5;
    /** @var int Days without a visit after which a learner has stopped part way. */
    private const STOPPED_DAYS = 14;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'timespent';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 18;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'timespent';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepTimeSpent';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_LEARNERS;
    }

    /**
     * The catalog watches the median time per learner: down is worrying.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'down'];
    }

    /**
     * Description, with the session gap in minutes.
     *
     * @return string
     */
    public function get_description(): string {
        if (timetrack::start_day()) {
            return get_string('report:timespent:desc:measured', 'local_chronifycompliance');
        }
        return get_string('report:timespent:desc', 'local_chronifycompliance', (int) (sessions::get_gap() / MINSECS));
    }

    /**
     * The note under the chart when the period starts before measuring began.
     *
     * @param filters $filters
     * @return string
     */
    private static function measured_note(filters $filters): string {
        $start = timetrack::start_day();
        if (!$start || (new sessions())->day(self::from_time($filters)) >= $start) {
            return '';
        }
        $time = \DateTime::createFromFormat('Ymd H:i:s', $start . ' 12:00:00', \core_date::get_server_timezone_object());
        return get_string('report:timespent:measuredsince', 'local_chronifycompliance', self::short_date($time->getTimestamp()));
    }

    /**
     * Hours with est. when most of them are estimates.
     *
     * @param int|float|null $seconds
     * @param \stdClass|null $row With seconds and estseconds of the course.
     * @return string
     */
    private static function hours_est($seconds, ?\stdClass $row): string {
        $text = self::hours($seconds);
        if ($row && timetrack::start_day() && (int) $row->estseconds * 2 > (int) $row->rowseconds) {
            $text = get_string('report:timespent:est', 'local_chronifycompliance', $text);
        }
        return $text;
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
     * Seconds per learner and course of a run of days, from the learners of the progress dataset.
     *
     * @param filters $filters
     * @param int $fromday
     * @param int $today Last day, included.
     * @param string $extra More conditions on the progress row (alias p).
     * @return array [FROM ... GROUP BY, params]
     */
    private static function pairs(filters $filters, int $fromday, int $today, string $extra = ''): array {
        [$scope, $params] = design::scope_sql($filters, 's.courseid');
        $params += ['ppass' => basedataset::get_complete_pass('progress'), 'fromday' => $fromday, 'today' => $today];
        return ["FROM (SELECT s.userid, s.courseid, SUM(s.seconds) AS seconds
                         FROM " . timetrack::days_sql() . " s
                         JOIN {" . progress::TABLE . "} p ON p.pass = :ppass AND p.userid = s.userid AND p.courseid = s.courseid
                        WHERE s.day >= :fromday AND s.day <= :today AND s.seconds > 0 AND {$scope} {$extra}
                     GROUP BY s.userid, s.courseid) t", $params];
    }

    /**
     * Work out the figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function compute_figures(filters $filters): \stdClass {
        global $DB;
        $ses = new sessions();
        $from = self::from_time($filters);
        $fromday = $ses->day($from);
        $today = $ses->day(time());
        $beforeday = $ses->day($from - $filters->period * DAYSECS);
        $lastbefore = $ses->day($from - DAYSECS);

        [$sql, $params] = self::pairs($filters, $fromday, $today);
        $f = $DB->get_record_sql("SELECT COUNT(1) AS pairs, COALESCE(SUM(t.seconds), 0) AS seconds {$sql}", $params);
        $f->median = self::median('t.seconds', $sql, $params);
        [$bsql, $bparams] = self::pairs($filters, $beforeday, $lastbefore);
        $f->secondsbefore = (int) $DB->get_field_sql("SELECT COALESCE(SUM(t.seconds), 0) {$bsql}", $bparams);
        [$csql, $cparams] = self::pairs($filters, $fromday, $today, 'AND p.timecompleted > 0');
        $f->completers = (int) $DB->count_records_sql("SELECT COUNT(1) {$csql}", $cparams);
        $f->mediancompleted = self::median('t.seconds', $csql, $cparams);
        $stopped = time() - self::STOPPED_DAYS * DAYSECS;
        [$isql, $iparams] = self::pairs($filters, $fromday, $today, 'AND p.timecompleted = 0 AND p.lastaccess >= ' . $stopped);
        $f->medianprogress = self::median('t.seconds', $isql, $iparams);
        [$ssql, $sparams] = self::pairs($filters, $fromday, $today, 'AND p.timecompleted = 0 AND p.lastaccess < ' . $stopped);
        $f->medianstopped = self::median('t.seconds', $ssql, $sparams);

        [$scope, $sparams2] = design::scope_sql($filters, 's.courseid');
        $f->sessions = (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(s.sessions), 0) FROM " . timetrack::days_sql() . " s
               JOIN {" . progress::TABLE . "} p ON p.pass = :ppass AND p.userid = s.userid AND p.courseid = s.courseid
              WHERE s.day >= :fromday AND {$scope}",
            $sparams2 + ['ppass' => basedataset::get_complete_pass('progress'), 'fromday' => $fromday]
        );
        $days = $DB->get_records_sql_menu(
            "SELECT s.day, SUM(s.seconds) FROM " . timetrack::days_sql() . " s
               JOIN {" . progress::TABLE . "} p ON p.pass = :ppass AND p.userid = s.userid AND p.courseid = s.courseid
              WHERE s.day >= :fromday AND {$scope}
           GROUP BY s.day",
            $sparams2 + ['ppass' => basedataset::get_complete_pass('progress'), 'fromday' => $fromday]
        );
        $tz = \core_date::get_server_timezone_object();
        $byday = [];
        foreach ($days as $day => $seconds) {
            $d = \DateTime::createFromFormat('Ymd H:i:s', $day . ' 00:00:00', $tz);
            $byday[$d->getTimestamp()] = round($seconds / HOURSECS, 1);
        }
        $f->line = self::per_day($from, $filters->period, $byday);

        [$cscope, $cparams2] = design::scope_sql($filters, 'c.courseid');
        $f->courses = $DB->get_records_sql(
            "SELECT c.courseid, c.median, co.fullname
               FROM {" . dataset::TABLE . "} c JOIN {course} co ON co.id = c.courseid
              WHERE c.pass = :pass AND c.period = :period AND c.learners >= :min AND {$cscope}
           ORDER BY c.median DESC, c.courseid",
            $cparams2 + ['pass' => $this->pass(), 'period' => $filters->period, 'min' => self::MIN_LEARNERS],
            0,
            self::COURSES
        );
        return $f;
    }

    /**
     * Hours as on the board, for example 3.2 h.
     *
     * @param int|float|null $seconds
     * @return string
     */
    private static function hours($seconds): string {
        $hours = self::number(round((float) $seconds / HOURSECS, 1), 1);
        return get_string('report:timespent:hoursshort', 'local_chronifycompliance', $hours);
    }

    /**
     * Headline: the median time per learner and course.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if ($f->median === null) {
            return get_string('report:timespent:headline:none', $component);
        }
        return get_string('report:timespent:headline', $component, ['hours' => self::number(round($f->median / HOURSECS, 1), 1),
            'days' => $filters->period]);
    }

    /**
     * Hours in courses, median per learner, median for completers, sessions.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:timespent:' . $id, $component, $a);
        $f = $this->figures($filters);
        $sub = '';
        $tone = 'info';
        if ((int) $f->secondsbefore > 0) {
            $pct = (int) round(($f->seconds - $f->secondsbefore) / $f->secondsbefore * 100);
            $sub = $pct === 0 ? $s('hours:same') : $s('hours:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
        }
        return [
            ['label' => $s('hours'), 'value' => self::number(round($f->seconds / HOURSECS)), 'sub' => $sub, 'tone' => $tone],
            ['label' => $s('median'), 'value' => $f->median === null ? '-' : self::hours($f->median), 'sub' => '',
                'tone' => 'info'],
            ['label' => $s('completed'), 'value' => $f->mediancompleted === null ? '-' : self::hours($f->mediancompleted),
                'sub' => $f->completers ? $s('completed:across', self::number($f->completers)) : '', 'tone' => 'info'],
            ['label' => $s('sessions'), 'value' => self::number($f->sessions), 'sub' => '', 'tone' => 'info'],
        ];
    }

    /**
     * Hours per day; median hours by course; completed and not yet.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $component = 'local_chronifycompliance';
        $s = fn($id, $a = null) => get_string('report:timespent:' . $id, $component, $a);
        $f = $this->figures($filters);
        $courses = [];
        $i = 0;
        foreach ($f->courses as $c) {
            $courses[] = [self::course_text($c->fullname), round($c->median / HOURSECS, 1), self::hours($c->median),
                $i++ === 0 ? 'accent' : 'ink'];
        }
        $groups = [
            [$s('group:completed'), $f->mediancompleted, 'ink'],
            [$s('group:progress'), $f->medianprogress, 'ink'],
            [$s('group:stopped'), $f->medianstopped, 'warn'],
        ];
        $bars = [];
        foreach ($groups as [$label, $seconds, $tone]) {
            $bars[] = [$label, round((float) $seconds / HOURSECS, 1), $seconds === null ? '-' : self::hours($seconds), $tone];
        }
        $note = '';
        if ($f->mediancompleted && $f->medianstopped !== null) {
            $note = $s('card:groups:note', (int) round($f->medianstopped / $f->mediancompleted * 100));
        }
        return [
            ['ratio' => null, 'cards' => [['title' => $s('card:days'), 'sub' => $s('card:days:sub'),
                'note' => self::measured_note($filters),
                'chart' => design::line($f->line, self::day_ticks(self::from_time($filters), $filters->period), 170)]]],
            ['ratio' => '3fr 2fr', 'cards' => [
                ['title' => $s('card:courses'), 'sub' => $s('card:courses:sub'), 'note' => '',
                    'chart' => design::hbars($courses, 160)],
                ['title' => $s('card:groups'), 'sub' => $s('card:groups:sub'), 'note' => $note,
                    'chart' => design::hbars($bars, 130)],
            ]],
        ];
    }

    /**
     * One row per course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $params += ['pass' => $this->pass(), 'period' => $filters->period];
        $title = fn(string $name) => new \lang_string('report:timespent:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE,
            'joins' => [
                'LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'LEFT JOIN {course_categories} lcck ON lcck.id = lccc.category',
            ],
            'where' => "{alias}.pass = :pass AND {alias}.period = :period AND {$scope}",
            'params' => $params,
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
                ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => 'lcck.name',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'learners', 'title' => $title('learners'), 'type' => self::INT, 'field' => '{alias}.learners'],
                ['name' => 'hours', 'title' => $title('hours'), 'type' => self::INT, 'field' => '{alias}.seconds',
                    'format' => fn($v) => self::number(round((int) $v / HOURSECS))],
                ['name' => 'median', 'title' => $title('median'), 'type' => self::INT, 'right' => true, 'field' => '{alias}.median',
                    'extra' => ['estseconds' => '{alias}.estseconds', 'rowseconds' => '{alias}.seconds'],
                    'format' => fn($v, $row) => self::hours_est($v, $row)],
                ['name' => 'completed', 'title' => $title('completed'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.mediancompleted',
                    'format' => fn($v, $row) => (int) $v > 0 ? self::hours_est($v, $row) : '-'],
            ],
            'sort' => ['hours', SORT_DESC],
        ];
    }
}
