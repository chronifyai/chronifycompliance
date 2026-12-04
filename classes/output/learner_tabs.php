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
use local_chronifycompliance\learner\person;
use local_chronifycompliance\learner\time_data;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\designed_report;
use moodle_url;
use renderer_base;

/**
 * Template data of each tab of the learner report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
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
     * Summary: where they stand, the numbers, the courses they learn in and teach, and problems from checks.
     *
     * @return array
     */
    private function export_summary(): array {
        $userid = (int) $this->person->user->id;
        $n = $this->person->numbers();
        $tracking = timetrack::enabled();
        $times = $tracking ? time_data::courses($userid) : [];
        $focus = $this->person->focus();

        $numbers = [
            ['label' => get_string('learnerreport:num:enrolled', self::C), 'value' => $n->learning + $n->teaching,
                'sub' => get_string('learnerreport:num:enrolledsub', self::C, $n), 'tone' => 'info'],
            ['label' => get_string('learnerreport:num:completed', self::C), 'value' => $n->completed,
                'sub' => get_string('learnerreport:num:completedsub', self::C, $n->learning), 'tone' => 'ok'],
            ['label' => get_string('learnerreport:num:overdue', self::C), 'value' => $n->overdue,
                'sub' => get_string('learnerreport:num:overduesub', self::C), 'tone' => $n->overdue ? 'crit' : 'info'],
            ['label' => get_string('learnerreport:num:highestrisk', self::C),
                'value' => $n->highest === null ? '0' : $n->highest, 'sub' => $n->highestcourse,
                'tone' => $n->highest !== null && $n->highest >= 40 ? 'warn' : 'info'],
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
            $learning[] = [
                'course' => $c->fullname,
                'url' => (new moodle_url('/local/chronifycompliance/learner.php', ['courseid' => $c->courseid,
                    'userid' => $userid]))->out(false),
                'sub' => $sub,
                'status' => self::status($c->status),
                'progress' => $c->progress . '%',
                'risk' => $c->risk === null ? '' : $c->risk,
                'time' => self::time_html($times[$c->courseid] ?? null),
                'due' => $c->due && !$c->timecompleted ? designed_report::short_date($c->due) : '',
                'completed' => designed_report::short_date($c->timecompleted),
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

        return [
            'standing' => $this->person->standing(),
            'help' => $this->person->help(),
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
