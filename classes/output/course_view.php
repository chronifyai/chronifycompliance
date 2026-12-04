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

use local_chronifycompliance\course\summary;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use moodle_url;
use renderer_base;

/**
 * The course report page: the course's header, the tabs, the course search and the open tab.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_view implements \core\output\named_templatable, \renderable {
    /** @var string Tab: summary. */
    public const TAB_SUMMARY = 'summary';
    /** @var string Tab: health, the course's problems from the checks. */
    public const TAB_HEALTH = 'health';
    /** @var string[] Tabs in order. */
    public const TABS = [self::TAB_SUMMARY, self::TAB_HEALTH];
    /** @var string Plugin component. */
    private const C = 'local_chronifycompliance';

    /** @var array|null What the summary says, read once. */
    private ?array $facts = null;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param string $tab
     */
    public function __construct(
        /** @var \stdClass The course. */
        private \stdClass $course,
        /** @var string Open tab. */
        private string $tab = self::TAB_SUMMARY
    ) {
        if (!in_array($tab, self::TABS, true)) {
            $this->tab = self::TAB_SUMMARY;
        }
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/course_view';
    }

    /**
     * URL of the report for a course.
     *
     * @param int $courseid
     * @param string $tab
     * @return moodle_url
     */
    public static function url(int $courseid, string $tab = self::TAB_SUMMARY): moodle_url {
        // Until the Health tab is rebuilt, it opens the problems of the course from the checks.
        $params = ['id' => $courseid] + ($tab === self::TAB_SUMMARY ? [] : ['tab' => $tab === self::TAB_HEALTH ? 'problems'
            : $tab]);
        return new moodle_url('/local/chronifycompliance/course.php', $params);
    }

    /**
     * What the summary reads, once per page.
     *
     * @return array
     */
    private function facts(): array {
        if ($this->facts === null) {
            $id = (int) $this->course->id;
            $learners = summary::learners($id);
            $this->facts = [
                'learners' => $learners,
                'overdue' => summary::overdue($id),
                'stuck' => summary::stuck($id),
                'grading' => summary::grading($id),
                'question' => summary::weakest_question($id),
                'criticals' => summary::criticals($id),
                'forecast' => summary::forecast($this->course, $learners['learners']),
                'compare' => summary::compare($this->course),
                'health' => summary::health($id),
                'time' => summary::time($this->course),
            ];
        }
        return $this->facts;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $id = (int) $this->course->id;
        $f = $this->facts();
        $tabs = [];
        foreach (self::TABS as $t) {
            $count = $t === self::TAB_HEALTH && $f['criticals'] ? count($f['criticals']) : null;
            $tabs[] = ['label' => get_string('coursereport:tab:' . $t, self::C), 'url' => self::url($id, $t)->out(false),
                'active' => $t === $this->tab, 'count' => $count];
        }
        $name = format_string($this->course->fullname, true, ['context' => \context_course::instance($id)]);
        return [
            'catalogurl' => (new moodle_url('/local/chronifycompliance/reports.php'))->out(false),
            'searchaction' => (new moodle_url('/local/chronifycompliance/reports.php', ['report' => 'courseprogress']))
                ->out(false),
            'course' => [
                'id' => $id,
                'name' => $name,
                'headline' => $this->headline($name),
                'status' => $this->status(),
                'who' => $this->who(),
                'facts' => $this->chips(),
                'dataage' => $output->render(new data_age('progress', null, false)),
                'tabs' => $tabs,
                'summarytext' => $this->summary_text($name),
                'exporturl' => self::url($id)->out(false),
                'courseurl' => (new moodle_url('/course/view.php', ['id' => $id]))->out(false),
                'summary' => $this->tab === self::TAB_SUMMARY ? $this->export_summary() : null,
                'health' => null,
            ],
        ];
    }

    /**
     * The headline: how complete the course is, who is overdue and where learners are stuck.
     *
     * @param string $name Course name.
     * @return string
     */
    public function headline(string $name): string {
        $f = $this->facts();
        if (!$f['learners']['learners']) {
            return get_string('coursereport:head:nolearners', self::C, $name);
        }
        $parts = [get_string('coursereport:head', self::C, (object) ['course' => $name,
            'percent' => $f['learners']['percent']])];
        $overdue = $f['overdue']['count'];
        $stuck = $f['stuck']['top'];
        if ($overdue && $stuck) {
            $parts[] = get_string(
                $overdue === 1 ? 'coursereport:head:both1' : 'coursereport:head:both',
                self::C,
                (object) ['overdue' => $overdue, 'stuck' => $stuck['count'], 'name' => $stuck['name']]
            );
        } else if ($overdue) {
            $parts[] = get_string($overdue === 1 ? 'coursereport:head:overdue1' : 'coursereport:head:overdue', self::C, $overdue);
        } else if ($stuck) {
            $parts[] = get_string('coursereport:head:stuck', self::C, (object) ['count' => $stuck['count'],
                'name' => $stuck['name']]);
        }
        return implode(' ', $parts);
    }

    /**
     * Where the course stands: hidden, not started, running or ended.
     *
     * @return array status and label.
     */
    private function status(): array {
        $now = time();
        if (!$this->course->visible) {
            $status = 'hidden';
        } else if ((int) $this->course->startdate > $now) {
            $status = 'notstarted';
        } else if ((int) $this->course->enddate && (int) $this->course->enddate < $now) {
            $status = 'ended';
        } else {
            $status = 'running';
        }
        return ['status' => $status, 'label' => get_string('coursereport:status:' . $status, self::C)];
    }

    /**
     * The people line: learners, teachers and the last change.
     *
     * @return string[]
     */
    private function who(): array {
        $f = $this->facts();
        $n = $f['learners']['learners'];
        $who = [get_string($n === 1 ? 'coursereport:learners1' : 'coursereport:learners', self::C, $n)];
        $teachers = self::teachers($this->course);
        if ($teachers) {
            $who[] = get_string(
                count($teachers) === 1 ? 'coursereport:teachers1' : 'coursereport:teachers',
                self::C,
                (object) ['count' => count($teachers), 'names' => implode(', ', array_slice($teachers, 0, 3))]
            );
        }
        $change = summary::last_change((int) $this->course->id);
        if ($change) {
            $user = $change->userid ? \core_user::get_user((int) $change->userid) : null;
            $date = designed_report::short_date((int) $change->timecreated);
            $who[] = $user && !$user->deleted ? get_string('coursereport:editedby', self::C, (object) ['date' => $date,
                'name' => fullname($user)]) : get_string('coursereport:edited', self::C, $date);
        }
        return $who;
    }

    /**
     * Teachers of the course, by the site's course contact roles.
     *
     * @param \stdClass $course
     * @return string[] Names.
     */
    public static function teachers(\stdClass $course): array {
        $names = [];
        foreach ((new \core_course_list_element($course))->get_course_contacts() as $contact) {
            $names[(int) $contact['user']->id] = $contact['username'];
        }
        return array_values($names);
    }

    /**
     * The chips: category, format, start, due and renewal.
     *
     * @return array[] label, value
     */
    private function chips(): array {
        $chips = [];
        $category = \core_course_category::get((int) $this->course->category, IGNORE_MISSING, true);
        if ($category) {
            $chips[] = ['label' => get_string('category'), 'value' => $category->get_formatted_name()];
        }
        $format = $this->course->format ?? '';
        if ($format && get_string_manager()->string_exists('pluginname', 'format_' . $format)) {
            $chips[] = ['label' => get_string('coursereport:format', self::C), 'value' => get_string(
                'pluginname',
                'format_' . $format
            )];
        }
        $date = get_string('strftimedate', 'langconfig');
        if ((int) $this->course->startdate) {
            $chips[] = ['label' => get_string('coursereport:started', self::C), 'value' => userdate(
                (int) $this->course->startdate,
                $date
            )];
        }
        if ((int) $this->course->enddate) {
            $chips[] = ['label' => get_string('coursereport:due', self::C), 'value' => userdate(
                (int) $this->course->enddate,
                $date
            )];
        }
        $months = \local_chronifycompliance\local\renewals::get()[(int) $this->course->id] ?? 0;
        if ($months) {
            $chips[] = ['label' => get_string('coursereport:renews', self::C), 'value' => $months % 12 === 0
                ? get_string($months === 12 ? 'coursereport:everyyear' : 'coursereport:everyyears', self::C, $months / 12)
                : get_string($months === 1 ? 'coursereport:everymonth' : 'coursereport:everymonths', self::C, $months)];
        }
        return $chips;
    }

    /**
     * The Summary tab.
     *
     * @return array
     */
    public function export_summary(): array {
        $f = $this->facts();
        $l = $f['learners'];
        $stuck = $f['stuck'];
        $health = $f['health'];
        $time = $f['time'];
        $numbers = [
            ['label' => get_string('coursereport:num:learners', self::C), 'value' => $l['learners'],
                'sub' => get_string('coursereport:num:active', self::C, $l['active']), 'tone' => 'info'],
            ['label' => get_string('coursereport:num:completed', self::C), 'value' => $l['completed'],
                'sub' => $l['percent'] . '%', 'tone' => 'ok'],
            ['label' => get_string('coursereport:num:overdue', self::C), 'value' => $f['overdue']['count'],
                'sub' => $f['overdue']['count'] ? get_string('coursereport:num:required', self::C) : '', 'tone' => 'crit'],
            ['label' => get_string('coursereport:num:stuck', self::C), 'value' => $stuck['count'],
                'sub' => $stuck['top'] ? get_string('coursereport:num:at', self::C, $stuck['top']['name']) : '',
                'tone' => 'crit'],
            ['label' => get_string('coursereport:num:time', self::C), 'value' => $time['median'] ? self::hours($time['median'])
                : '-', 'sub' => $time['usual'] ? get_string('coursereport:num:usual', self::C, self::hours($time['usual']))
                : '', 'tone' => 'info'],
            ['label' => get_string('coursereport:num:health', self::C), 'value' => $health['score'] ?? '-',
                'sub' => $health['monthago'] !== null ? get_string('coursereport:num:was', self::C, $health['monthago']) : '',
                'tone' => $health['monthago'] !== null && $health['score'] !== null && $health['score'] < $health['monthago']
                    ? 'warn' : 'info'],
        ];
        $steps = $this->steps();
        return [
            'numbers' => $numbers,
            'numbercount' => count($numbers),
            'steps' => $steps,
            'hassteps' => (bool) $steps,
            'forecast' => $this->forecast_card(),
            'compare' => $this->compare_card(),
        ];
    }

    /**
     * Seconds as hours with one decimal, such as "2.6 h".
     *
     * @param int $seconds
     * @return string
     */
    public static function hours(int $seconds): string {
        return get_string('coursereport:hours', self::C, format_float($seconds / HOURSECS, 1));
    }

    /**
     * What to do next, most urgent first: critical problems, stuck learners, overdue learners, the grading backlog and
     * a question most get wrong.
     *
     * @return array[] n, severity, severitylabel, text, why, url, action, primary
     */
    public function steps(): array {
        $f = $this->facts();
        $id = (int) $this->course->id;
        $reports = fn(string $report) => (new moodle_url('/local/chronifycompliance/reports.php', ['report' => $report,
            'course' => $id]))->out(false);
        $steps = [];
        if ($f['criticals']) {
            $first = $f['criticals'][0];
            $count = count($f['criticals']);
            $steps[] = ['critical', get_string(
                $count === 1 ? 'coursereport:next:critical1' : 'coursereport:next:critical',
                self::C,
                $count
            ), $first->get_message(), self::url($id, self::TAB_HEALTH)->out(false),
                get_string('dashboard:fixforme', self::C)];
        }
        if ($f['stuck']['top']) {
            $top = $f['stuck']['top'];
            $steps[] = ['critical', get_string('coursereport:next:stuck', self::C, (object) ['count' => $top['count'],
                'name' => $top['name']]), get_string('coursereport:next:stuckwhy', self::C, summary::STUCK_DAYS),
                $reports('dropoff'), get_string('coursereport:next:seewho', self::C)];
        }
        if ($f['overdue']['count']) {
            $n = $f['overdue']['count'];
            $steps[] = ['critical', get_string(
                $n === 1 ? 'coursereport:next:overdue1' : 'coursereport:next:overdue',
                self::C,
                $n
            ), get_string('coursereport:next:overduewhy', self::C, designed_report::short_date($f['overdue']['due'])),
                $reports('overduetraining'), get_string('coursereport:next:seewho', self::C)];
        }
        $g = $f['grading'];
        if ($g['waiting']) {
            $teachers = self::teachers($this->course);
            $why = $g['name'] . ($teachers ? '. ' . get_string('coursereport:next:gradingwho', self::C, implode(
                ', ',
                array_slice($teachers, 0, 2)
            )) : '');
            $steps[] = [$g['week'] ? 'warning' : 'info', get_string('coursereport:next:grading', self::C, (object) [
                'count' => $g['waiting'], 'days' => $g['oldestdays']]), $why, $reports('needsgrading'),
                get_string('coursereport:next:seework', self::C)];
        }
        $q = $f['question'];
        if ($q) {
            $steps[] = ['warning', get_string('coursereport:next:question', self::C, (object) ['name' => $q->name,
                'quiz' => (string) $q->quiz, 'percent' => $q->wrongpercent]), get_string($q->discrim !== null
                && (int) $q->discrim < 0 ? 'coursereport:next:questionstrong' : 'coursereport:next:questionwhy', self::C),
                $reports('quizzes'), get_string('coursereport:next:review', self::C)];
        }
        $out = [];
        foreach ($steps as $i => [$severity, $text, $why, $url, $action]) {
            $out[] = ['n' => $i + 1, 'severity' => $severity, 'severitylabel' => get_string('severity:' . $severity, self::C),
                'text' => $text, 'why' => $why, 'url' => $url, 'action' => $action, 'primary' => $i === 0];
        }
        return $out;
    }

    /**
     * The Forecast card: completion week by week and where this pace ends by the due date.
     *
     * @return array design_card context
     */
    private function forecast_card(): array {
        $f = $this->facts()['forecast'];
        $labels = $f['labels'];
        // Every other week has a date, the last point is today.
        foreach ($labels as $i => $label) {
            $labels[$i] = $i % 2 ? '' : \core_text::strtoupper($label);
        }
        $labels[count($labels) - 1] = get_string('coursereport:today', self::C);
        $date = get_string('strftimedate', 'langconfig');
        if ($f['projected'] !== null) {
            $note = get_string('coursereport:forecast:pace', self::C, (object) ['percent' => $f['projected'],
                'due' => designed_report::short_date($f['due']), 'target' => $f['target'], 'needed' => $f['needed']]);
        } else {
            $note = get_string('coursereport:forecast:nodue', self::C, (object) ['target' => $f['target'],
                'needed' => $f['needed']]);
        }
        return [
            'title' => get_string('coursereport:forecast', self::C),
            'sub' => $f['due'] ? get_string('coursereport:forecast:sub', self::C, userdate($f['due'], $date))
                : get_string('coursereport:forecast:subnodue', self::C),
            'chart' => design::line($f['values'], $labels, 150),
            'note' => $note,
        ];
    }

    /**
     * The Compared with similar courses card: this course next to the category and site medians.
     *
     * @return array design_card context
     */
    private function compare_card(): array {
        $c = $this->facts()['compare'];
        $behind = ($c['category'] ?? $c['site'] ?? 0) > $c['percent'];
        $rows = [[get_string('coursereport:compare:completion', self::C), $c['percent'], $c['percent'] . '%',
            $behind ? 'warn' : 'accent']];
        if ($c['category'] !== null) {
            $rows[] = [get_string('coursereport:compare:category', self::C), $c['category'], $c['category'] . '%', 'pale'];
        }
        if ($c['site'] !== null) {
            $rows[] = [get_string('coursereport:compare:site', self::C), $c['site'], $c['site'] . '%', 'pale'];
        }
        $category = \core_course_category::get((int) $this->course->category, IGNORE_MISSING, true);
        $peer = $c['category'] ?? $c['site'];
        return [
            'title' => get_string('coursereport:compare', self::C),
            'sub' => get_string('coursereport:compare:sub', self::C, (object) ['category' => $category
                ? $category->get_formatted_name() : '', 'count' => $c['peers']]),
            'chart' => design::hbars($rows, 130),
            'note' => $peer === null ? get_string('coursereport:compare:none', self::C) : get_string(
                $behind ? 'coursereport:compare:behind' : 'coursereport:compare:ahead',
                self::C,
                (object) ['percent' => $c['percent'], 'peer' => $peer]
            ),
        ];
    }

    /**
     * Plain text to paste in a message to a manager.
     *
     * @param string $name Course name.
     * @return string
     */
    private function summary_text(string $name): string {
        $lines = [$this->headline($name), ''];
        foreach ($this->steps() as $step) {
            $lines[] = $step['n'] . '. ' . $step['text'] . ': ' . $step['why'];
        }
        return trim(implode("\n", $lines));
    }
}
