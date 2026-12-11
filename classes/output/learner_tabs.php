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

namespace local_chronifycompliance\output;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\course\risk_explain;
use local_chronifycompliance\learner\activity_data;
use local_chronifycompliance\learner\person;
use local_chronifycompliance\learner\time_data;
use local_chronifycompliance\learner\timeline_data;
use local_chronifycompliance\learner\training_data;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\risk_score;
use moodle_url;
use renderer_base;

/**
 * Template data of each tab of the learner report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_tabs {
    /** @var int Rows per page in a course table. */
    public const PER_PAGE = 25;
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param person $person
     * @param renderer_base $output
     */
    public function __construct(
        /** @var person The person. */
        private person $person,
        /** @var renderer_base Renderer. */
        private renderer_base $output
    ) {
    }

    /**
     * Data of a tab.
     *
     * @param string $tab
     * @return array
     */
    public function export(string $tab): array {
        $method = 'export_' . $tab;
        return method_exists($this, $method) ? $this->$method() : [];
    }

    /**
     * A status pill.
     *
     * @param string $status
     * @return array label, status
     */
    public static function status(string $status): array {
        return ['label' => get_string('learnerreport:status:' . $status, self::C), 'status' => $status];
    }

    /**
     * Time in a course with its pace tag, or empty when time tracking is off.
     *
     * @param \stdClass|null $time From time_data::courses().
     * @return string HTML
     */
    public static function time_html(?\stdClass $time): string {
        if (!timetrack::enabled() || !$time || $time->seconds === null) {
            return '';
        }
        $html = s(base_report::active_time($time->seconds, $time->est));
        $tag = time_data::pace_tag($time->pace);
        return $html . ($tag ? ' ' . $tag : '');
    }

    /**
     * Finish by of a learning course: the day at their pace, red when after the due date, or the day they completed it.
     *
     * @param \stdClass $c A course of person::learning().
     * @return array|null ['date', 'late', 'sub']
     */
    private static function finish(\stdClass $c): ?array {
        if ($c->timecompleted) {
            return ['date' => get_string('learnerreport:done', self::C, designed_report::short_date($c->timecompleted)),
                'late' => false, 'sub' => ''];
        }
        if ($c->finishby === -1) {
            return ['date' => get_string('coursereport:lr:nopace', self::C), 'late' => true, 'sub' => ''];
        }
        if ($c->finishby > 0) {
            $late = $c->due > 0 && $c->finishby > $c->due;
            return ['date' => designed_report::short_date($c->finishby), 'late' => $late,
                'sub' => $late ? get_string('coursereport:lr:afterdue', self::C) : ''];
        }
        return null;
    }

    /**
     * Summary: where they stand, the numbers, the courses they learn in and teach, and problems from checks.
     *
     * @return array
     */
    private function export_summary(): array {
        $userid = (int) $this->person->user->id;
        $n = $this->person->numbers();
        $tracking = timetrack::enabled();
        $times = $tracking ? $this->person->mine(time_data::courses($userid), true) : [];
        $focus = $this->person->focus();

        $numbers = [
            ['label' => get_string('learnerreport:num:enrolled', self::C), 'value' => $n->learning + $n->teaching,
                'sub' => get_string('learnerreport:num:enrolledsub', self::C, $n), 'tone' => 'info'],
            ['label' => get_string('learnerreport:num:completed', self::C), 'value' => $n->completed,
                'sub' => get_string('learnerreport:num:completedsub', self::C, $n->learning), 'tone' => 'ok'],
            ['label' => get_string('learnerreport:num:overdue', self::C), 'value' => $n->overdue,
                'sub' => get_string('learnerreport:num:overduesub', self::C), 'tone' => $n->overdue ? 'crit' : 'info'],
            ['label' => $n->band === '' ? get_string('risk:band:high', self::C) : risk_explain::band_label($n->band),
                'value' => $n->bandcount, 'sub' => \core_text::strtoupper($n->bandcourse),
                'tone' => $n->band === risk_score::HIGH ? 'crit' : ($n->band === risk_score::MEDIUM ? 'warn' : 'info')],
        ];
        if ($tracking) {
            $site = time_data::site($userid);
            $visits = time_data::visits($userid);
            $numbers[] = ['label' => get_string('learnerreport:num:site', self::C),
                'value' => base_report::active_time($site->seconds ?? 0, $site->est),
                'sub' => get_string('learnerreport:num:visits', self::C, $visits->count), 'tone' => 'info'];
        }

        $hide = optional_param('hidecompleted', 0, PARAM_BOOL);
        $learning = [];
        foreach ($this->person->learning() as $c) {
            if ($hide && $c->status === person::COMPLETED) {
                continue;
            }
            $sub = $c->required ? get_string('learnerreport:requiredin', self::C, $c->category) : $c->category;
            $parts = risk_score::decode($c->parts);
            $cm = $c->nextcmid && !$c->timecompleted ? (get_fast_modinfo($c->courseid)->cms[$c->nextcmid] ?? null) : null;
            $learning[] = [
                'course' => $c->fullname,
                'url' => (new moodle_url('/local/chronifycompliance/learner.php', ['courseid' => $c->courseid,
                    'userid' => $userid]))->out(false),
                'sub' => $sub,
                'status' => self::status($c->status),
                'progress' => $c->progress . '%',
                'risk' => $c->timecompleted || $c->band === '' ? null : [
                    'band' => $c->band,
                    'label' => \core_text::strtoupper(risk_explain::band_label($c->band)),
                    'url' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $c->courseid,
                        'tab' => 'learners', 'why' => $userid]))->out(false),
                    'reasons' => array_map(
                        fn($r) => ['text' => risk_explain::reason($r, $parts[$r]['facts'] ?? [])],
                        array_slice($c->reasons, 0, 2)
                    ),
                ],
                'time' => self::time_html($times[$c->courseid] ?? null),
                'due' => $c->due && !$c->timecompleted ? designed_report::short_date($c->due) : '',
                'finish' => self::finish($c),
                'next' => $cm ? get_string(
                    $c->nextmins ? 'coursereport:lr:next' : 'coursereport:lr:nextnotime',
                    self::C,
                    (object) ['name' => $cm->get_formatted_name(), 'minutes' => $c->nextmins]
                ) : null,
                'shade' => $c->status === person::OVERDUE ? 'crit' : ($c->status === person::AT_RISK ? 'warn' : ''),
            ];
        }
        $teaching = [];
        foreach ($this->person->teaching() as $c) {
            $teaching[] = [
                'course' => $c->fullname,
                'url' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $c->courseid]))->out(false),
                'sub' => $c->category,
                'status' => self::status($c->status),
                'learners' => $c->learners,
                'waiting' => $c->waiting,
                'oldest' => $c->oldest ? designed_report::duration_text(time() - $c->oldest) : '',
                'time' => $tracking ? self::time_html($times[$c->courseid] ?? null) : '',
                'last' => designed_report::last_used($c->lastaccess),
            ];
        }
        $pager = self::page($learning, 'lp');

        $problems = [];
        foreach ($this->person->problems() as $f) {
            $check = \local_chronifycompliance\check\check_registry::get_check($f->checkid);
            $course = get_course($f->courseid);
            $problems[] = [
                'name' => $check ? $check->get_name() : $f->checkid,
                'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
                'effect' => $f->get_message(),
                'severity' => $f->severity >= base_check::SEVERITY_CRITICAL ? 'critical' : 'warning',
                'severitylabel' => get_string($f->severity >= base_check::SEVERITY_CRITICAL ? 'severity:critical'
                    : 'severity:warning', self::C),
            ];
        }

        $focusnext = null;
        if ($focus && $focus->nextcmid) {
            $cm = get_fast_modinfo($focus->courseid)->cms[$focus->nextcmid] ?? null;
            $focusnext = $cm ? get_string(
                $focus->nextmins ? 'coursereport:lr:next' : 'coursereport:lr:nextnotime',
                self::C,
                (object) ['name' => $cm->get_formatted_name(), 'minutes' => $focus->nextmins]
            ) : null;
        }
        return [
            'standing' => $this->person->standing(),
            'help' => $this->person->help(),
            'nextstep' => $focusnext,
            'explainurl' => $focus ? (new moodle_url('/local/chronifycompliance/learner.php', ['courseid' => $focus->courseid,
                'userid' => $userid]))->out(false) : null,
            'explainlabel' => $focus ? get_string('learnerreport:explain', self::C, $focus->fullname) : '',
            'numbers' => $numbers,
            'numbercount' => count($numbers),
            'tracking' => $tracking,
            'learning' => $pager['rows'],
            'haslearning' => (bool) $learning,
            'learningcount' => get_string('learnerreport:coursecount', self::C, count($this->person->learning())),
            'learningpages' => $pager['pages'],
            'togglecompleted' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $userid,
                'hidecompleted' => (int) !$hide]))->out(false),
            'togglelabel' => get_string($hide ? 'learnerreport:showcompleted' : 'learnerreport:hidecompleted', self::C),
            'teaching' => $teaching,
            'hasteaching' => (bool) $teaching,
            'teachingcount' => get_string('learnerreport:coursecount', self::C, count($teaching)),
            'problems' => $problems,
            'hasproblems' => (bool) $problems,
            'problemcount' => get_string('learnerreport:problemcount', self::C, count($problems)),
            'completionurl' => (new moodle_url('/local/chronifycompliance/completion.php'))->out(false),
        ];
    }

    /**
     * Training: required courses, certificates and what comes up.
     *
     * @return array
     */
    private function export_training(): array {
        $userid = (int) $this->person->user->id;
        $now = time();
        $required = $this->person->mine(training_data::required($userid, $now));
        $count = fn($status) => array_values(array_filter($required, fn($r) => $r->status === $status));
        $done = array_values(array_filter($required, fn($r) => $r->status === person::COMPLETED));
        $soon = $count(training_data::DUE_SOON);
        $overdue = $count(person::OVERDUE);
        $numbers = [
            ['label' => get_string('learnerreport:tr:required', self::C), 'value' => count($required),
                'sub' => get_string('learnerreport:tr:requiredsub', self::C), 'tone' => 'info'],
            ['label' => get_string('learnerreport:tr:uptodate', self::C), 'value' => count($done),
                'sub' => $done[0]->name ?? '', 'tone' => 'ok'],
            ['label' => get_string('learnerreport:tr:soon', self::C), 'value' => count($soon),
                'sub' => $soon[0]->name ?? '', 'tone' => 'warn'],
            ['label' => get_string('learnerreport:tr:overdue', self::C), 'value' => count($overdue),
                'sub' => $overdue ? get_string('learnerreport:days', self::C, max(array_column($overdue, 'overdue'))) : '',
                'tone' => 'crit'],
        ];
        $rows = [];
        $learning = $this->person->learning();
        foreach ($required as $r) {
            $completed = designed_report::short_date($r->timecompleted);
            $c = $learning[(int) $r->courseid] ?? null;
            $finish = null;
            if ($c && !$c->timecompleted && $c->finishby !== 0) {
                $late = $c->finishby === -1 || ($r->due > 0 && $c->finishby > $r->due);
                $finish = ['date' => $c->finishby === -1 ? get_string('coursereport:lr:nopace', self::C)
                    : designed_report::short_date($c->finishby), 'late' => $late,
                    'sub' => get_string('learnerreport:tr:atpace', self::C)];
            }
            $rows[] = [
                'course' => $r->name,
                'url' => (new moodle_url('/local/chronifycompliance/learner.php', ['courseid' => $r->courseid,
                    'userid' => $userid]))->out(false),
                'why' => $r->why,
                'status' => self::status($r->status === training_data::DUE_SOON ? 'duesoon' : $r->status),
                'due' => designed_report::short_date($r->due),
                'finish' => $finish,
                'completed' => $completed && $r->lastonly ? get_string('learnerreport:tr:last', self::C, $completed) : $completed,
                'renews' => self::every($r->months),
                'cert' => $r->certstate ? self::status($r->certstate) : null,
                'shade' => $r->status === person::OVERDUE ? 'crit' : ($r->status === training_data::DUE_SOON ? 'warn' : ''),
            ];
        }
        $certs = [];
        foreach ($this->person->mine(training_data::certificates($userid, $now)) as $c) {
            $certs[] = ['name' => $c->name, 'course' => $c->course, 'issued' => designed_report::short_date($c->timecompleted),
                'expires' => $c->expires ? designed_report::short_date($c->expires) : get_string('learnerreport:tr:never', self::C),
                'state' => self::status($c->state)];
        }
        $coming = [];
        foreach ($this->person->mine(training_data::coming_up($userid, 5, $now)) as $item) {
            $a = (object) ['course' => s($item->course), 'date' => designed_report::short_date($item->time)];
            $past = $item->time < $now;
            $days = (int) ceil(abs($item->time - $now) / DAYSECS);
            $coming[] = [
                'label' => $past ? get_string('learnerreport:status:overdue', self::C) : self::in_time($days),
                'tone' => $past ? 'crit' : ($days <= training_data::SOON_DAYS ? 'warn' : 'ok'),
                'text' => get_string('learnerreport:coming:' . $item->kind, self::C, $a),
            ];
        }
        return [
            'numbers' => $numbers,
            'required' => $rows,
            'hasrequired' => (bool) $rows,
            'showfinish' => (bool) array_filter(array_column($rows, 'finish')),
            'certificates' => $certs,
            'hascertificates' => (bool) $certs,
            // Shown where a certificate plugin is installed or the person holds a certificate from a renewal.
            'showcertificates' => $certs || \local_chronifycompliance\data\datasets\certifications::sources(),
            'certcount' => get_string('learnerreport:tr:issued', self::C, count($certs)),
            'coming' => $coming,
            'hascoming' => (bool) $coming,
            'past' => self::export_past($userid),
            'haspast' => (bool) \local_chronifycompliance\recert\history::for_user($userid),
            'suggested' => $this->export_suggested($userid, $now),
        ];
    }

    /**
     * Suggested for the person: resets from the course report, where someone confirms them.
     *
     * @param int $userid
     * @param int $now
     * @return array|null
     */
    private function export_suggested(int $userid, int $now): ?array {
        global $DB;
        $user = $DB->get_record('user', ['id' => $userid]);
        if (!$user) {
            return null;
        }
        $rows = [];
        foreach (\local_chronifycompliance\course\suggest::for_user($userid, $now) as $s) {
            if (!\local_chronifycompliance\local\scope::for_user()->allows_course($s->courseid)) {
                continue;
            }
            $words = \local_chronifycompliance\course\suggest::words($s, $user);
            $rows[] = ['what' => $words['whatcourse'], 'detail' => implode('. ', $words['why']) . '. ' . $words['preview'],
                'url' => course_view::url($s->courseid, course_view::TAB_TRAINING)->out(false)];
        }
        return $rows ? ['title' => get_string('suggest:for', self::C, $user->firstname), 'rows' => $rows] : null;
    }

    /**
     * Past completions kept when a course was opened again for renewal.
     *
     * @param int $userid
     * @return array
     */
    private static function export_past(int $userid): array {
        global $DB;
        $records = \local_chronifycompliance\recert\history::for_user($userid);
        if (!$records) {
            return [];
        }
        $courses = $DB->get_records_list(
            'course',
            'id',
            array_unique(array_map(fn($r) => (int) $r->courseid, $records)),
            '',
            'id, fullname'
        );
        $users = course_view::users(array_map(fn($r) => (int) $r->resetby, $records));
        $rows = [];
        foreach ($records as $record) {
            $courseid = (int) $record->courseid;
            $rows[] = [
                'course' => isset($courses[$courseid]) ? format_string($courses[$courseid]->fullname) : '',
                'url' => (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $courseid, 'tab' => 'training']))
                    ->out(false),
            ] + course_view::past_cells($record, $users);
        }
        return $rows;
    }

    /**
     * Time: the numbers, active days, time per course, per week, by hour of the day, and visits.
     *
     * @return array
     */
    private function export_time(): array {
        $userid = (int) $this->person->user->id;
        $now = time();
        $from30 = timetrack::day($now - 30 * DAYSECS);
        $from90 = timetrack::day($now - 91 * DAYSECS);
        $learning = $this->person->learning();
        $teaching = $this->person->teaching();
        $site = time_data::site($userid);
        $percourse30 = $this->person->mine(time_data::per_course($userid, $from30), true);
        $sum = fn($courses) => array_sum(array_intersect_key($percourse30, $courses));
        $days30 = time_data::active_days($userid, 0, $from30);
        $start = timetrack::start_day();
        $numbers = [
            ['label' => get_string('learnerreport:num:site', self::C), 'value' => base_report::active_time(
                $site->seconds ?? 0,
                $site->est
            ), 'sub' => get_string($site->est * 2 > (int) $site->seconds ? 'learnerreport:time:estimated'
                : 'learnerreport:time:measured', self::C), 'tone' => 'info'],
            ['label' => get_string('learnerreport:learning', self::C), 'value' => base_report::active_time($sum($learning)),
                'sub' => get_string('learnerreport:coursecount', self::C, count($learning)), 'tone' => 'info'],
            ['label' => get_string('learnerreport:teaching', self::C), 'value' => base_report::active_time($sum($teaching)),
                'sub' => get_string('learnerreport:coursecount', self::C, count($teaching)), 'tone' => 'info'],
            ['label' => get_string('learnerreport:time:activedays30', self::C), 'value' => $days30->days, 'sub' => '',
                'tone' => 'info'],
        ];

        // Active days: 13 weeks, Monday first, today last.
        $byday = time_data::site_days($userid, $from90);
        $values = array_values(array_filter($byday));
        sort($values);
        $q = fn($f) => $values ? $values[(int) floor((count($values) - 1) * $f)] : 0;
        $cuts = [$q(.25), $q(.5), $q(.75)];
        $date = (new \DateTime('@' . $now))->setTimezone(\core_date::get_server_timezone_object());
        $today = (int) $date->format('Ymd');
        $date->modify('-' . ((int) $date->format('N') - 1 + 12 * 7) . ' days');
        $weeks = [];
        $months = [];
        $active = 0;
        for ($w = 0; $w < 13; $w++) {
            $days = [];
            for ($d = 0; $d < 7; $d++) {
                $key = (int) $date->format('Ymd');
                $seconds = $byday[$key] ?? 0;
                $level = $key > $today ? 'x' : (!$seconds ? 0 : 1 + count(array_filter($cuts, fn($c) => $seconds > $c)));
                $active += (int) ($seconds > 0 && $key <= $today);
                $days[] = ['level' => $level, 'title' => userdate($date->getTimestamp(), get_string(
                    'strftimedateshort',
                    'langconfig'
                )) . ($seconds ? ': ' . base_report::active_time($seconds) : '')];
                if ($date->format('j') === '1' || ($w === 0 && $d === 0)) {
                    $months[$w] = \core_text::strtoupper(userdate($date->getTimestamp(), '%b'));
                }
                $date->modify('+1 day');
            }
            $weeks[] = ['days' => $days];
        }
        $calendar = ['calendar' => [
            'weeks' => $weeks,
            'daylabels' => [get_string('learnerreport:cal:mon', self::C), '', get_string('learnerreport:cal:wed', self::C), '',
                get_string('learnerreport:cal:fri', self::C), '', ''],
            'months' => array_values(array_unique($months)),
            'less' => get_string('learnerreport:cal:less', self::C),
            'more' => get_string('learnerreport:cal:more', self::C),
        ]];

        // Time per course, last 90 days.
        $times = $this->person->mine(time_data::courses($userid), true);
        $rows = [];
        foreach ($this->person->mine(time_data::per_course($userid, $from90), true) as $courseid => $seconds) {
            if (isset($teaching[$courseid])) {
                $name = $teaching[$courseid]->fullname;
                $tone = 'ink';
            } else if (isset($learning[$courseid])) {
                $name = $learning[$courseid]->fullname;
                $tone = ($times[$courseid]->pace ?? '') === \local_chronifycompliance\data\datasets\usertime::PACE_SLOW
                    ? 'warn' : 'accent';
            } else {
                continue;
            }
            $rows[] = [$name, round($seconds / HOURSECS, 2), base_report::active_time($seconds), $tone];
        }
        usort($rows, fn($a, $b) => $b[1] <=> $a[1]);

        // Per week, last 13 weeks.
        $weekly = array_fill(0, 13, 0);
        $labels = array_fill(0, 13, '');
        $date = (new \DateTime('@' . $now))->setTimezone(\core_date::get_server_timezone_object());
        $date->modify('-' . ((int) $date->format('N') - 1 + 12 * 7) . ' days');
        for ($w = 0; $w < 13; $w++) {
            if ($w % 3 === 0) {
                $labels[$w] = \core_text::strtoupper(userdate($date->getTimestamp(), '%b %d'));
            }
            for ($d = 0; $d < 7; $d++) {
                $weekly[$w] += $byday[(int) $date->format('Ymd')] ?? 0;
                $date->modify('+1 day');
            }
        }

        // By hour of the day: the 12 hours around the busiest time.
        $hours = time_data::hours($userid, $now - 91 * DAYSECS);
        $total = array_sum($hours) ?: 1;
        $first = 6;
        $best = -1;
        for ($h = 0; $h <= 12; $h++) {
            $window = array_sum(array_slice($hours, $h, 12));
            if ($window > $best) {
                $best = $window;
                $first = $h;
            }
        }
        $cols = [];
        foreach (array_slice($hours, $first, 12, true) as $h => $seconds) {
            $cols[] = [(string) $h, (int) round($seconds / $total * 100), 'ink'];
        }
        $peak = 0;
        for ($h = 1; $h < 24; $h++) {
            if ($hours[$h - 1] + $hours[$h] > $hours[$peak] + $hours[($peak + 1) % 24]) {
                $peak = $h - 1;
            }
        }
        $visits = time_data::visits($userid);
        return [
            'usual' => \local_chronifycompliance\local\activehours::export($userid, $this->person->user->firstname, $now),
            'note' => $start ? get_string('learnerreport:time:note', self::C, time_data::day_date($start))
                : get_string('learner:time:noteestimate', self::C),
            'numbers' => $numbers,
            'row1' => [
                ['title' => get_string('learnerreport:time:activedays', self::C),
                    'sub' => get_string('learnerreport:time:activedayssub', self::C, $active), 'chart' => $calendar,
                    'note' => get_string('learnerreport:time:activedaysnote', self::C)],
                ['title' => get_string('learnerreport:time:percourse', self::C),
                    'sub' => get_string('learnerreport:time:last90', self::C), 'chart' => design::hbars($rows, 170),
                    'note' => get_string('learnerreport:time:percoursenote', self::C)],
            ],
            'row2' => [
                ['title' => get_string('learnerreport:time:perweek', self::C),
                    'sub' => get_string('learnerreport:time:last13', self::C),
                    'chart' => design::line(array_map(fn($v) => round($v / HOURSECS, 2), $weekly), $labels, 170), 'note' => ''],
                ['title' => get_string('learnerreport:time:hours', self::C),
                    'sub' => get_string('learnerreport:time:hourssub', self::C), 'chart' => design::columns($cols, 150),
                    'note' => array_sum($hours) ? get_string('learnerreport:time:peak', self::C, (object) [
                        'from' => self::hour_label($peak), 'to' => self::hour_label(($peak + 2) % 24)]) : ''],
            ],
            'visits' => ['title' => get_string('learnerreport:time:visits', self::C),
                'sub' => get_string('learnerreport:time:last30', self::C),
                'chart' => ['nums' => ['count' => 3, 'numbers' => [
                    ['label' => get_string('learnerreport:time:visitcount', self::C), 'value' => $visits->count],
                    ['label' => get_string('learnerreport:time:medianvisit', self::C),
                        'value' => base_report::active_time($visits->median)],
                    ['label' => get_string('learnerreport:time:longest', self::C),
                        'value' => base_report::active_time($visits->longest)],
                ]]],
                'note' => get_string('learnerreport:time:visitnote', self::C)],
        ];
    }

    /**
     * Course names by id, formatted.
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function course_names(array $ids): array {
        global $DB;
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids);
        $names = $DB->get_records_select_menu('course', "id {$insql}", $params, '', 'id, fullname');
        return array_map(fn($n) => format_string($n, true, ['context' => \context_system::instance()]), $names);
    }

    /**
     * A percentage as on the board.
     *
     * @param float $value
     * @return string
     */
    private static function percent(float $value): string {
        return round($value) . '%';
    }

    /**
     * Assessment: course grades, quizzes and assignments.
     *
     * @return array
     */
    private function export_assessment(): array {
        $userid = (int) $this->person->user->id;
        $learning = $this->person->learning();
        $grades = activity_data::grades($userid, array_keys($learning));
        $quizzes = $this->person->mine(activity_data::quizzes($userid));
        $assigns = activity_data::assignments($userid, array_keys($learning));
        $names = self::course_names(array_merge(array_column($quizzes, 'courseid'), array_column($assigns, 'courseid')));

        $graderows = [];
        foreach ($grades as $g) {
            $c = $learning[$g->courseid];
            $state = $c->status === person::COMPLETED ? person::COMPLETED
                : ($g->percent < $g->gradepass ? person::AT_RISK : person::IN_PROGRESS);
            $graderows[] = ['course' => $c->fullname, 'url' => (new moodle_url(
                '/local/chronifycompliance/learner.php',
                ['courseid' => $g->courseid, 'userid' => $userid]
            ))->out(false), 'grade' => self::percent($g->percent),
                'pass' => self::percent($g->gradepass), 'average' => self::percent($g->average), 'state' => self::status($state),
                'shade' => $state === person::AT_RISK ? 'warn' : '', 'sort' => [$state === person::COMPLETED, -$g->percent]];
        }
        usort($graderows, fn($a, $b) => $a['sort'] <=> $b['sort']);
        $of = fn($percent, $max) => get_string('learnerreport:as:of', self::C, (object) [
            'value' => format_float($percent / 100 * $max, $max >= 20 ? 0 : 1, true, true), 'max' => format_float($max, 0)]);
        $quizrows = [];
        $passedquizzes = 0;
        foreach ($quizzes as $q) {
            $passedquizzes += (int) $q->passed;
            $state = $q->passed ? person::COMPLETED : person::AT_RISK;
            $quizrows[] = [
                'name' => $q->name,
                'url' => (new moodle_url('/mod/quiz/view.php', ['id' => $q->cmid]))->out(false),
                'course' => $names[$q->courseid] ?? '',
                'attempts' => $q->allowed ? get_string('learnerreport:as:attemptsof', self::C, (object) ['done' => $q->attempts,
                    'allowed' => $q->allowed]) : $q->attempts,
                'best' => $q->grademax ? $of($q->best, $q->grademax) : self::percent($q->best),
                'pass' => $q->grademax && $q->gradepass ? $of($q->gradepass, $q->grademax) : '',
                'last' => designed_report::short_date($q->last),
                'state' => self::status($state),
                'shade' => $state === person::AT_RISK ? 'warn' : '',
            ];
        }
        $assignrows = [];
        $missing = 0;
        $waiting = [];
        foreach ($assigns as $a) {
            $missing += (int) ($a->state === activity_data::MISSING);
            if ($a->waiting) {
                $waiting[] = $a->name;
            }
            $assignrows[] = [
                'name' => $a->name,
                'url' => (new moodle_url('/mod/assign/index.php', ['id' => $a->courseid]))->out(false),
                'course' => $names[$a->courseid] ?? '',
                'due' => designed_report::short_date($a->due),
                'submitted' => designed_report::short_date($a->submitted),
                'grade' => $a->grade,
                'state' => self::status($a->state),
                'shade' => $a->state === activity_data::MISSING ? 'crit' : '',
            ];
        }
        $mine = count($grades) ? array_sum(array_column($grades, 'percent')) / count($grades) : null;
        $average = count($grades) ? array_sum(array_column($grades, 'average')) / count($grades) : null;
        return [
            'numbers' => [
                ['label' => get_string('learnerreport:as:average', self::C), 'value' => $mine === null ? '' : self::percent($mine),
                    'sub' => $average === null ? ''
                        : get_string('learnerreport:as:courseaverage', self::C, self::percent($average)),
                    'tone' => $mine !== null && $mine < $average ? 'warn' : 'info'],
                ['label' => get_string('learnerreport:as:attempts', self::C),
                    'value' => array_sum(array_column($quizzes, 'attempts')),
                    'sub' => get_string('learnerreport:as:passed', self::C, $passedquizzes), 'tone' => 'info'],
                ['label' => get_string('learnerreport:as:assignments', self::C), 'value' => count($assigns),
                    'sub' => get_string('learnerreport:as:missing', self::C, $missing), 'tone' => $missing ? 'crit' : 'info'],
                ['label' => get_string('learnerreport:as:waiting', self::C), 'value' => count($waiting),
                    'sub' => $waiting[0] ?? '', 'tone' => 'info'],
            ],
            'grades' => $graderows, 'hasgrades' => (bool) $graderows,
            'quizzes' => $quizrows, 'hasquizzes' => (bool) $quizrows,
            'quizcount' => get_string('learnerreport:as:quizcount', self::C, count($quizrows)),
            'assignments' => $assignrows, 'hasassignments' => (bool) $assignrows,
            'assigncount' => get_string('learnerreport:as:assigncount', self::C, count($assignrows)),
        ];
    }

    /**
     * Engagement: forum posts, badges, competencies and message counts.
     *
     * @return array
     */
    private function export_engagement(): array {
        $userid = (int) $this->person->user->id;
        $now = time();
        $teaching = $this->person->teaching();
        $forums = $this->person->mine(activity_data::forums($userid, $now - 90 * DAYSECS));
        $badges = $this->person->mine(activity_data::badges($userid));
        $comps = activity_data::competencies($userid);
        $names = self::course_names(array_merge(array_column($forums, 'courseid'), array_column($badges, 'courseid')));
        $forumrows = [];
        foreach ($forums as $f) {
            $teacher = isset($teaching[$f->courseid]);
            $forumrows[] = ['name' => $f->name, 'url' => (new moodle_url('/mod/forum/view.php', ['f' => $f->forumid]))->out(false),
                'course' => $names[$f->courseid] ?? '', 'teacher' => $teacher, 'posts' => $f->posts,
                'replies' => $teacher ? '' : $f->replies, 'last' => designed_report::last_used($f->last)];
        }
        $badgerows = [];
        foreach ($badges as $b) {
            $badgerows[] = ['name' => $b->name, 'from' => $b->courseid ? ($names[$b->courseid] ?? '')
                : get_string('learnerreport:en:sitebadge', self::C), 'issued' => designed_report::short_date($b->issued),
                'expires' => designed_report::short_date($b->expires)];
        }
        $comprows = [];
        $proficient = 0;
        $frameworks = [];
        foreach ($comps as $c) {
            $proficient += (int) ($c->state === \local_chronifycompliance\data\datasets\competencies::PROFICIENT);
            $frameworks[$c->framework] = true;
            $status = [2 => 'proficient', 1 => 'inprogress', 0 => 'notrated'][$c->state] ?? 'notrated';
            $comprows[] = ['name' => $c->name, 'state' => ['status' => $status === 'proficient' ? 'completed' : $status,
                'label' => get_string('learnerreport:en:rating:' . $status, self::C)]];
        }
        $started = array_sum(array_column($forums, 'started'));
        return [
            'numbers' => [
                ['label' => get_string('learnerreport:en:posts', self::C), 'value' => array_sum(array_column($forums, 'posts')),
                    'sub' => get_string('learnerreport:en:started', self::C, $started), 'tone' => 'info'],
                ['label' => get_string('learnerreport:en:badges', self::C), 'value' => count($badges), 'sub' => '',
                    'tone' => 'info'],
                ['label' => get_string('learnerreport:en:proficient', self::C), 'value' => get_string(
                    'learnerreport:en:of',
                    self::C,
                    (object) ['done' => $proficient, 'total' => count($comps)]
                ), 'sub' => '', 'tone' => 'info'],
                ['label' => get_string('learnerreport:en:messages', self::C),
                    'value' => activity_data::messages_sent($userid, $now - 30 * DAYSECS),
                    'sub' => get_string('learnerreport:en:countonly', self::C), 'tone' => 'info'],
            ],
            'forums' => $forumrows, 'hasforums' => (bool) $forumrows,
            'badges' => $badgerows, 'hasbadges' => (bool) $badgerows,
            'badgecount' => get_string('learnerreport:tr:issued', self::C, count($badgerows)),
            'competencies' => $comprows, 'hascompetencies' => (bool) $comprows,
            'compsub' => get_string('learnerreport:en:compsub', self::C, (object) [
                'framework' => implode(', ', array_keys($frameworks)),
                'done' => $proficient, 'total' => count($comps)]),
        ];
    }

    /**
     * Timeline: events from the plugin's data, with filters, a period and Show earlier.
     *
     * @return array
     */
    private function export_timeline(): array {
        $userid = (int) $this->person->user->id;
        $now = time();
        $period = optional_param('period', 90, PARAM_INT);
        $period = in_array($period, [7, 30, 90, 365], true) ? $period : 90;
        $chosen = optional_param_array('f', [], PARAM_ALPHA);
        $filters = $chosen ? array_values(array_intersect(timeline_data::FILTERS, $chosen)) : timeline_data::FILTERS;
        $limit = max(30, min(1000, optional_param('limit', 30, PARAM_INT)));
        $events = timeline_data::events($this->person, $now - $period * DAYSECS, $filters, $now);
        $base = ['id' => $userid, 'tab' => learner_person::TAB_TIMELINE, 'period' => $period];
        foreach ($filters as $i => $f) {
            $base["f[{$i}]"] = $f;
        }
        $today = usergetmidnight($now);
        $tones = ['graded' => 'ink', 'quiz' => 'amber', 'submitted' => 'amber', 'submittedlate' => 'amber', 'overdue' => 'crit',
            'lapsed' => 'crit', 'enrolled' => 'white', 'completed' => 'lime', 'badge' => 'lime'];
        $rows = [];
        foreach (array_slice($events, 0, $limit) as $e) {
            $a = $e->a;
            $rows[] = [
                'when' => \core_text::strtoupper($e->time >= $today
                    ? get_string('learnerreport:todayat', self::C, userdate($e->time, get_string('strftimetime24', 'langconfig')))
                    : userdate($e->time, get_string('learnerreport:tl:dateformat', self::C))),
                'kind' => get_string('learnerreport:tl:kind:' . $e->kind, self::C),
                'tone' => $tones[$e->kind],
                'text' => get_string('learnerreport:tl:' . $e->kind, self::C, $a),
                'sub' => $e->kind === 'completed' || $e->kind === 'enrolled' ? ($a->sub ?? '') : ($a->course ?? ''),
            ];
        }
        $periods = [];
        foreach ([7, 30, 90, 365] as $p) {
            $periods[] = ['label' => get_string('learnerreport:tl:period:' . $p, self::C), 'active' => $p === $period,
                'url' => (new moodle_url('/local/chronifycompliance/person.php', ['period' => $p] + $base))->out(false)];
        }
        $boxes = [];
        foreach (timeline_data::FILTERS as $f) {
            $boxes[] = ['value' => $f, 'label' => get_string('learnerreport:tl:filter:' . $f, self::C),
                'checked' => in_array($f, $filters, true)];
        }
        return [
            'actionurl' => (new moodle_url('/local/chronifycompliance/person.php'))->out(false),
            'userid' => $userid,
            'period' => $period,
            'periods' => $periods,
            'filters' => $boxes,
            'events' => $rows,
            'hasevents' => (bool) $rows,
            'earlierurl' => count($events) > $limit ? (new moodle_url(
                '/local/chronifycompliance/person.php',
                ['limit' => $limit + 30] + $base
            ))->out(false) : null,
        ];
    }

    /**
     * An hour of the day as on a clock, for example 8 AM.
     *
     * @param int $hour
     * @return string
     */
    public static function hour_label(int $hour): string {
        return userdate(make_timestamp(2026, 1, 1, $hour, 0, 0), get_string('learnerreport:hourformat', self::C));
    }

    /**
     * A renewal period in words.
     *
     * @param int $months
     * @return string
     */
    public static function every(int $months): string {
        if ($months <= 0) {
            return '';
        }
        if ($months % 12 === 0) {
            return $months === 12 ? get_string('learnerreport:every:year', self::C)
                : get_string('learnerreport:every:years', self::C, $months / 12);
        }
        return get_string('learnerreport:every:months', self::C, $months);
    }

    /**
     * How far ahead, as "in 12 days" or "in 10 months".
     *
     * @param int $days
     * @return string
     */
    public static function in_time(int $days): string {
        if ($days < 60) {
            return get_string('learnerreport:in:days', self::C, $days);
        }
        return get_string('learnerreport:in:months', self::C, (int) round($days / 30.4));
    }

    /**
     * One page of rows, and the page links.
     *
     * @param array $rows
     * @param string $param Page parameter.
     * @return array rows, pages (label, url, active), empty when one page
     */
    public static function page(array $rows, string $param): array {
        global $PAGE;
        $page = max(0, optional_param($param, 0, PARAM_INT));
        $count = (int) ceil(count($rows) / self::PER_PAGE);
        $pages = [];
        if ($count > 1) {
            for ($i = 0; $i < $count; $i++) {
                $pages[] = ['label' => $i + 1, 'active' => $i === $page,
                    'url' => (new moodle_url($PAGE->url, [$param => $i]))->out(false)];
            }
        }
        return ['rows' => array_slice($rows, $page * self::PER_PAGE, self::PER_PAGE), 'pages' => $pages];
    }
}
