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

use local_chronifycompliance\course\lastrun;
use local_chronifycompliance\course\summary;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use moodle_url;
use renderer_base;

/**
 * The course report page: the course's header, the tabs, the course search and the open tab.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_view implements \core\output\named_templatable, \renderable {
    /** @var string Tab: summary. */
    public const TAB_SUMMARY = 'summary';
    /** @var string Tab: learners and where each stands. */
    public const TAB_LEARNERS = 'learners';
    /** @var string Tab: activities, where learners stop. */
    public const TAB_ACTIVITIES = 'activities';
    /** @var string Tab: grades, quizzes, assignments and questions. */
    public const TAB_ASSESSMENT = 'assessment';
    /** @var string Content tab. */
    public const TAB_CONTENT = 'content';
    /** @var string Tab: active learners, forums, H5P, feedback and badges. */
    public const TAB_ENGAGEMENT = 'engagement';
    /** @var string Tab: time in the course, while time tracking is on. */
    public const TAB_TIME = 'time';
    /** @var string Tab: required training and renewals. */
    public const TAB_TRAINING = 'training';
    /** @var string Tab: teachers and recent changes. */
    public const TAB_TEACHERS = 'teachers';
    /** @var string Tab: health, the course's problems from the checks. */
    public const TAB_HEALTH = 'health';
    /** @var string Tab: what happened, newest first. */
    public const TAB_TIMELINE = 'timeline';
    /** @var string[] Tabs in order. */
    public const TABS = [self::TAB_SUMMARY, self::TAB_LEARNERS, self::TAB_ACTIVITIES, self::TAB_CONTENT, self::TAB_ASSESSMENT,
        self::TAB_ENGAGEMENT, self::TAB_TIME, self::TAB_TRAINING, self::TAB_TEACHERS, self::TAB_HEALTH, self::TAB_TIMELINE];
    /** @var int Learners on one page of the Learners tab. */
    public const PER_PAGE = 50;
    /** @var string Plugin component. */
    private const C = 'local_chronifycompliance';

    /** @var array|null What the summary says, read once. */
    private ?array $facts = null;
    /** @var bool Show the export choices instead of the tab. */
    private bool $export = false;

    /** @var int Learner whose row shows its next step, 0 for none. */
    private int $open = 0;

    /**
     * Show a learner's next step under their row on the Learners tab.
     *
     * @param int $userid
     * @return self
     */
    public function with_open(int $userid): self {
        $this->open = $userid;
        return $this;
    }

    /** @var string Sequence whose people are listed under Nudges for this course, '' for none. */
    private string $nudges = '';

    /**
     * List the people in a sequence (or who would join) under Nudges for this course.
     *
     * @param string $key
     * @return self
     */
    public function with_nudges(string $key): self {
        $this->nudges = $key;
        return $this;
    }

    /** @var array The prepared message as the person left it: text, managers, when, skip (people left out), choose. */
    private array $draft = [];

    /**
     * Draw the prepared message as the person left it, or its Change who gets it step (choose).
     *
     * @param array $draft text (null for the prepared one), managers, when, skip (user ids left out), choose.
     * @return self
     */
    public function with_draft(array $draft): self {
        $this->draft = $draft;
        return $this;
    }

    /** @var int Learner whose risk label is explained in a panel, 0 for none. */
    private int $why = 0;

    /**
     * Explain a learner's risk label in a panel over the Learners tab.
     *
     * @param int $userid
     * @return self
     */
    public function with_why(int $userid): self {
        $this->why = $userid;
        return $this;
    }

    /**
     * Show the export choices instead of the tab.
     *
     * @param bool $export
     * @return self
     */
    public function with_export(bool $export): self {
        $this->export = $export;
        return $this;
    }

    /** @var string Training tab: everyone ready to take it again. */
    public const ALL_READY = 'ready';
    /** @var string Training tab: every past completion. */
    public const ALL_PAST = 'past';
    /** @var int Rows of Ready to take it again and Past completions before Show all. */
    public const RECERT_ROWS = 10;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param string $tab
     * @param string $status Learners tab: learners with this status only, '' for everyone.
     * @param int $page Learners tab: page, from 0.
     * @param int $period Timeline tab: days.
     * @param string[]|null $kinds Timeline tab: kinds of events, null for all.
     * @param string $message A prepared message to show (one of course\\message::KINDS), '' for none.
     * @param int $teacherid The teacher of a prepared note, 0 for every teacher with work waiting.
     */
    public function __construct(
        /** @var \stdClass The course. */
        private \stdClass $course,
        /** @var string Open tab. */
        private string $tab = self::TAB_SUMMARY,
        /** @var string Learners with this status only. */
        private string $status = '',
        /** @var int Page of learners. */
        private int $page = 0,
        /** @var int Timeline period in days. */
        private int $period = \local_chronifycompliance\course\timeline::DEFAULT_PERIOD,
        /** @var string[]|null Timeline kinds, null for all. */
        private ?array $kinds = null,
        /** @var string Prepared message to show. */
        private string $message = '',
        /** @var int Teacher of a prepared note. */
        private int $teacherid = 0
    ) {
        if (!in_array($message, \local_chronifycompliance\course\message::KINDS, true) || !$this->can_message()) {
            $this->message = '';
        }
        if (!in_array($period, \local_chronifycompliance\course\timeline::PERIODS, true)) {
            $this->period = \local_chronifycompliance\course\timeline::DEFAULT_PERIOD;
        }
        $this->kinds = $kinds === null ? \local_chronifycompliance\course\timeline::KINDS
            : array_values(array_intersect(\local_chronifycompliance\course\timeline::KINDS, $kinds));
        $all = ($tab === self::TAB_TRAINING && in_array($status, [self::ALL_READY, self::ALL_PAST], true))
            || ($tab === self::TAB_CONTENT && in_array($status, array_merge(
                \local_chronifycompliance\content\view::FILTERS,
                [\local_chronifycompliance\content\view::DISMISSED]
            ), true));
        $learnerfilters = array_merge(
            \local_chronifycompliance\course\learners::STATUSES,
            [\local_chronifycompliance\course\learners::WATCH]
        );
        if (!$all && !in_array($status, $learnerfilters, true)) {
            $this->status = '';
        }
        if (!in_array($tab, self::visible_tabs(), true)) {
            $this->tab = self::TAB_SUMMARY;
        }
    }

    /**
     * Tabs shown: Time only while time tracking is on, and the tabs of Completion while it is on.
     *
     * @return string[]
     */
    public static function visible_tabs(): array {
        return array_values(array_filter(
            self::TABS,
            fn($t) => match ($t) {
                self::TAB_TIME => \local_chronifycompliance\local\timetrack::enabled(),
                // Training and Health belong to Completion, Content to the content findings.
                self::TAB_TRAINING => \local_chronifycompliance\local\features::on('completion'),
                self::TAB_HEALTH => \local_chronifycompliance\local\features::on('completionchecks'),
                self::TAB_CONTENT => \local_chronifycompliance\local\features::on('content'),
                default => true,
            }
        ));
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
     * @param array $params More parameters.
     * @return moodle_url
     */
    public static function url(int $courseid, string $tab = self::TAB_SUMMARY, array $params = []): moodle_url {
        $params = ['id' => $courseid] + ($tab === self::TAB_SUMMARY ? [] : ['tab' => $tab]) + $params;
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
        foreach (self::visible_tabs() as $t) {
            $count = match ($t) {
                self::TAB_HEALTH => count($f['criticals']) ?: null,
                self::TAB_LEARNERS => $f['overdue']['count'] ?: null,
                self::TAB_TEACHERS => $f['grading']['week'] ?: null,
                self::TAB_CONTENT => \local_chronifycompliance\content\view::count_to_fix($id) ?: null,
                default => null,
            };
            $tabs[] = ['label' => get_string('coursereport:tab:' . $t, self::C), 'url' => self::url($id, $t)->out(false),
                'active' => $t === $this->tab, 'count' => $count];
        }
        $name = format_string($this->course->fullname, true, ['context' => \context_course::instance($id)]);
        return [
            'catalogurl' => (new moodle_url('/local/chronifycompliance/reports.php'))->out(false),
            'searchaction' => (new moodle_url('/local/chronifycompliance/course.php'))->out(false),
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
                'exporturl' => self::url($id, $this->tab, ['export' => 1])->out(false),
                'export' => $this->export ? $this->export_choices($output) : null,
                'courseurl' => (new moodle_url('/course/view.php', ['id' => $id]))->out(false),
                'launch' => !$this->export && $this->starts_soon()
                    && in_array($this->tab, [self::TAB_SUMMARY, self::TAB_HEALTH], true) ? $this->export_launch() : null,
                'summary' => !$this->export && $this->tab === self::TAB_SUMMARY && !$this->starts_soon()
                    ? $this->export_summary() : null,
                'learners' => !$this->export && $this->tab === self::TAB_LEARNERS ? $this->export_learners($output) : null,
                'activities' => !$this->export && $this->tab === self::TAB_ACTIVITIES ? $this->export_activities() : null,
                'content' => !$this->export && $this->tab === self::TAB_CONTENT ? \local_chronifycompliance\content\view::export(
                    $this->course,
                    $this->status,
                    $f['learners']['learners'],
                    true
                ) + ['actionurl' => self::url($id, self::TAB_CONTENT)->out(false), 'sesskey' => sesskey()] : null,
                'assessment' => !$this->export && $this->tab === self::TAB_ASSESSMENT ? $this->export_assessment() : null,
                'engagement' => !$this->export && $this->tab === self::TAB_ENGAGEMENT ? $this->export_engagement() : null,
                'time' => !$this->export && $this->tab === self::TAB_TIME ? $this->export_time() : null,
                'training' => !$this->export && $this->tab === self::TAB_TRAINING ? $this->export_training() : null,
                'teachers' => !$this->export && $this->tab === self::TAB_TEACHERS ? $this->export_teachers() : null,
                'health' => !$this->export && $this->tab === self::TAB_HEALTH ? $this->export_health() : null,
                'timeline' => !$this->export && $this->tab === self::TAB_TIMELINE ? $this->export_timeline() : null,
                'message' => $this->message !== '' ? $this->export_message() : null,
                'why' => $this->why ? $this->export_why() : null,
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
        if ($this->starts_soon()) {
            $days = max(1, (int) ceil(((int) $this->course->startdate - time()) / DAYSECS));
            $notready = count(array_filter($this->launch_items(), fn($i) => $i['state'] === 'notready'));
            return get_string('coursereport:head:starts', self::C, (object) ['course' => $name, 'days' => $days]) . ' '
                . ($notready ? get_string($notready === 1 ? 'coursereport:head:fix1' : 'coursereport:head:fix', self::C, $notready)
                    : get_string('coursereport:head:ready', self::C));
        }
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
            return ['status' => 'notstarted', 'label' => get_string(
                'coursereport:status:starts',
                self::C,
                designed_report::short_date((int) $this->course->startdate)
            )];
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
     * The Learners tab: learners by status, most urgent first, a page at a time.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_learners(renderer_base $output): array {
        global $DB;
        $id = (int) $this->course->id;
        $data = new \local_chronifycompliance\course\learners($this->course);
        $counts = $data->counts();
        $segments = [['label' => get_string('coursereport:lr:all', self::C), 'count' => array_sum($counts),
            'url' => self::url($id, self::TAB_LEARNERS)->out(false), 'active' => $this->status === '']];
        foreach (\local_chronifycompliance\course\learners::STATUSES as $status) {
            $segments[] = ['label' => get_string('coursereport:lr:' . $status, self::C), 'count' => $counts[$status],
                'url' => self::url($id, self::TAB_LEARNERS, ['f' => $status])->out(false),
                'active' => $this->status === $status];
            if ($status === \local_chronifycompliance\course\learners::AT_RISK) {
                $watch = \local_chronifycompliance\course\learners::WATCH;
                $segments[] = ['label' => get_string('coursereport:lr:watch', self::C), 'count' => $data->watch_count(),
                    'url' => self::url($id, self::TAB_LEARNERS, ['f' => $watch])->out(false),
                    'active' => $this->status === $watch];
            }
        }
        $all = $data->with_status($this->status);
        $total = count($all);
        $page = array_slice($all, $this->page * self::PER_PAGE, self::PER_PAGE, true);
        $users = $page ? $DB->get_records_list(
            'user',
            'id',
            array_keys($page),
            '',
            'id, department, ' . implode(', ', \core_user\fields::get_name_fields())
        ) : [];
        $rows = [];
        $filter = $this->status === '' ? [] : ['f' => $this->status];
        foreach ($page as $userid => $l) {
            $user = $users[$userid] ?? null;
            if (!$user) {
                continue;
            }
            $risk = $this->risk_cells($l, $filter);
            $shade = match ($l->status) {
                'overdue', 'stuck' => 'crit',
                'atrisk' => 'warn',
                default => '',
            };
            $rows[] = [
                'name' => fullname($user),
                'url' => learner_person::url($userid)->out(false),
                'department' => (string) $user->department,
                'status' => $l->status,
                'statuslabel' => get_string('coursereport:lr:' . $l->status, self::C),
                'shade' => $shade,
                'progress' => $l->progress . '%',
                'stopped' => $l->stopped,
                'risk' => $risk['risk'],
                'finish' => $risk['finish'],
                'next' => $userid === $this->open ? $risk['next'] : null,
                'time' => \local_chronifycompliance\report\base_report::active_time($l->seconds, $l->estseconds),
                'pace' => $l->pace !== '' ? get_string('time:pace:' . $l->pace, self::C) : '',
                'lastaccess' => $l->lastaccess ? learner_person::when($l->lastaccess) : get_string('never'),
                'due' => $l->due ? designed_report::short_date($l->due) : '',
            ];
        }
        return [
            'segments' => $segments,
            'actions' => $this->learner_actions($counts),
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'shown' => get_string('coursereport:lr:shown', self::C, (object) ['count' => count($rows), 'total' => $total]),
            'paging' => $total > self::PER_PAGE ? $output->paging_bar(
                $total,
                $this->page,
                self::PER_PAGE,
                self::url($id, self::TAB_LEARNERS, $this->status === '' ? [] : ['f' => $this->status])
            ) : '',
            'note' => get_string('coursereport:lr:note', self::C, (object) ['learners' => summary::STUCK_LEARNERS,
                'days' => summary::STUCK_DAYS]),
        ];
    }

    /**
     * The risk tag with its reasons, the finish date and the next step of one learner on the Learners tab.
     *
     * @param \stdClass $l A row of course\learners::all().
     * @param array $filter The status filter in use, kept in links.
     * @return array ['risk' => array|null, 'finish' => array|null, 'next' => array|null]
     */
    private function risk_cells(\stdClass $l, array $filter): array {
        $id = (int) $this->course->id;
        $out = ['risk' => null, 'finish' => null, 'next' => null];
        if ($l->band === '') {
            return $out;
        }
        $parts = \local_chronifycompliance\report\risk_score::decode($l->parts);
        $reasons = [];
        foreach (array_slice($l->reasons, 0, 2) as $reason) {
            $reasons[] = ['text' => \local_chronifycompliance\course\risk_explain::reason(
                $reason,
                $parts[$reason]['facts'] ?? []
            )];
        }
        $low = $l->band === \local_chronifycompliance\report\risk_score::LOW;
        $out['risk'] = $low && !$l->dismissed ? null : [
            'band' => $l->band,
            'label' => \core_text::strtoupper(\local_chronifycompliance\course\risk_explain::band_label($l->band)),
            'url' => self::url($id, self::TAB_LEARNERS, $filter + ['why' => $l->userid])->out(false),
            'reasons' => $reasons,
            'openurl' => self::url($id, self::TAB_LEARNERS, $filter + ['open' => $l->userid])->out(false),
        ];
        $due = $l->due ?: (int) $this->course->enddate;
        if ($l->finishby === -1) {
            $out['finish'] = ['date' => get_string('coursereport:lr:nopace', self::C), 'late' => true, 'sub' => ''];
        } else if ($l->finishby > 0) {
            $late = $due > 0 && $l->finishby > $due;
            $out['finish'] = ['date' => designed_report::short_date($l->finishby), 'late' => $late,
                'sub' => $late ? get_string('coursereport:lr:afterdue', self::C) : ''];
        } else if ($l->status === \local_chronifycompliance\course\learners::NOT_STARTED) {
            $out['finish'] = ['date' => get_string('coursereport:lr:notstartedyet', self::C), 'late' => true, 'sub' => ''];
        }
        $cm = $l->nextcmid ? (get_fast_modinfo($this->course)->cms[$l->nextcmid] ?? null) : null;
        $out['next'] = [
            'text' => $cm ? get_string(
                $l->nextmins ? 'coursereport:lr:next' : 'coursereport:lr:nextnotime',
                self::C,
                (object) ['name' => $cm->get_formatted_name(), 'minutes' => $l->nextmins]
            )
                : get_string('coursereport:lr:nonext', self::C),
            'whyurl' => self::url($id, self::TAB_LEARNERS, $filter + ['why' => $l->userid])->out(false),
            'remindurl' => $this->can_message() ? self::url($id, self::TAB_LEARNERS, ['f' => 'atrisk',
                'message' => \local_chronifycompliance\course\message::AT_RISK])->out(false) : null,
        ];
        return $out;
    }

    /**
     * The panel that explains a learner's risk label, with Dismiss.
     *
     * @return array|null
     */
    public function export_why(): ?array {
        global $DB;
        if (!\local_chronifycompliance\local\scope::for_user()->allows_user($this->why)) {
            return null;
        }
        $user = $DB->get_record('user', ['id' => $this->why, 'deleted' => 0]);
        $data = $user ? \local_chronifycompliance\course\risk_explain::explain($this->course, $user) : null;
        if (!$data) {
            return null;
        }
        $id = (int) $this->course->id;
        $back = self::url($id, self::TAB_LEARNERS, $this->status === '' ? [] : ['f' => $this->status]);
        return $data + [
            'courseid' => $id,
            'sesskey' => sesskey(),
            'actionurl' => (new moodle_url('/local/chronifycompliance/course.php'))->out(false),
            'status' => $this->status,
            'cancelurl' => $back->out(false),
            'remindurl' => $this->can_message() ? self::url($id, self::TAB_LEARNERS, ['f' => 'atrisk',
                'message' => \local_chronifycompliance\course\message::AT_RISK])->out(false) : null,
        ];
    }

    /**
     * The Activities tab: where learners stop and each activity with its flags.
     *
     * @return array
     */
    public function export_activities(): array {
        $f = $this->facts();
        $list = \local_chronifycompliance\course\activities::all($this->course, $f['learners']['learners']);
        $drop = \local_chronifycompliance\course\activities::biggest_drop($list);
        $bars = [];
        foreach ($list as $a) {
            // Where learners are stuck in red, the activity before the biggest drop in amber.
            $tone = isset($a->flags[\local_chronifycompliance\course\activities::FLAG_STUCK]) ? 'crit'
                : ($drop && $drop['from'] === $a ? 'warn' : 'ink');
            $bars[] = [$a->position . '. ' . $a->name, $a->percent, $a->percent . '%', $tone];
        }
        $note = '';
        if ($drop) {
            $note = get_string('coursereport:act:drop', self::C, (object) ['from' => $drop['from']->name,
                'to' => $drop['to']->name, 'points' => $drop['points']]);
            if ($drop['to']->stuck) {
                $note .= ' ' . get_string('coursereport:act:dropstuck', self::C, (object) ['count' => $drop['to']->stuck,
                    'days' => summary::STUCK_DAYS]);
            }
        }
        $order = [\local_chronifycompliance\course\activities::FLAG_STUCK => 0,
            \local_chronifycompliance\course\activities::FLAG_REVIEW => 1,
            \local_chronifycompliance\course\activities::FLAG_GRADE => 2,
            \local_chronifycompliance\course\activities::FLAG_RARE => 3];
        $rank = function (\stdClass $a) use ($order): int {
            $ranks = array_intersect_key($order, $a->flags);
            return $ranks ? min($ranks) : 9;
        };
        $sorted = $list;
        usort($sorted, fn($a, $b) => [$rank($a), $a->position] <=> [$rank($b), $b->position]);
        $modinfo = get_fast_modinfo($this->course);
        $tags = \local_chronifycompliance\content\view::tags((int) $this->course->id);
        $rows = [];
        foreach ($sorted as $a) {
            $cm = $modinfo->cms[$a->cmid] ?? null;
            $flag = null;
            $text = '';
            $shade = '';
            $found = $tags[$a->cmid] ?? [];
            if (isset($a->flags['stuck'])) {
                $flag = ['status' => 'stuck', 'label' => get_string('coursereport:act:flag:stuck', self::C)];
                $shade = 'crit';
            } else if (isset($a->flags['review'])) {
                $flag = ['status' => 'review', 'label' => get_string('coursereport:act:flag:review', self::C)];
                $shade = 'warn';
            } else if (isset($a->flags['grade'])) {
                $text = get_string('coursereport:act:flag:grade', self::C, $a->waiting);
            } else if (isset($found[\local_chronifycompliance\content\finder::SKIPPED])) {
                $flag = ['status' => 'review', 'label' => get_string('coursereport:act:tag:skipped', self::C)];
            }
            $rows[] = [
                'name' => $a->name,
                'url' => $cm && $cm->url ? $cm->url->out(false) : '',
                'type' => $cm ? get_string('modulename', 'mod_' . $cm->modname) : '',
                'percent' => $a->percent . '%',
                'median' => $a->median ? self::minutes($a->median) : '',
                'expected' => $a->expected ? self::minutes($a->expected) : '',
                'flag' => $flag,
                'flagtext' => $text,
                'slow' => isset($found[\local_chronifycompliance\content\finder::SLOW]),
                'shade' => $shade,
            ];
        }
        return [
            'stops' => $bars ? [
                'title' => get_string('coursereport:act:stops', self::C),
                'sub' => get_string('coursereport:act:stopssub', self::C),
                'chart' => design::hbars($bars, 190),
                'note' => $note,
            ] : null,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'note' => get_string('coursereport:act:note', self::C, (object) ['times' => 2,
                'slow' => (int) \local_chronifycompliance\content\finder::SLOW_TIMES]),
            'contenturl' => self::url((int) $this->course->id, self::TAB_CONTENT)->out(false),
        ];
    }

    /**
     * The Assessment tab: grades, quiz attempts, assignments and question analysis.
     *
     * @return array
     */
    public function export_assessment(): array {
        $id = (int) $this->course->id;
        $f = $this->facts();
        $grades = \local_chronifycompliance\course\assessment::grades($id);
        $category = \local_chronifycompliance\course\assessment::category_median($this->course);
        $attempts = \local_chronifycompliance\course\assessment::quiz_attempts($id);
        $assignments = \local_chronifycompliance\course\assessment::assignments($id);
        $submitted = array_sum(array_column($assignments, 'submitted'));
        $late = array_sum(array_column($assignments, 'late'));
        $learners = $f['learners']['learners'];
        $g = $f['grading'];
        $numbers = [
            ['label' => get_string('coursereport:as:median', self::C), 'value' => $grades['median'] === null ? '-'
                : round($grades['median']) . '%', 'sub' => $category === null ? '' : get_string(
                    'coursereport:as:category',
                    self::C,
                    round($category)
                ), 'tone' => 'info'],
            ['label' => get_string('coursereport:as:attempts', self::C), 'value' => $attempts,
                'sub' => $learners ? get_string('coursereport:as:perlearner', self::C, format_float($attempts / $learners, 1))
                    : '', 'tone' => 'info'],
            ['label' => get_string('coursereport:as:waiting', self::C), 'value' => $g['waiting'],
                'sub' => $g['waiting'] ? get_string('coursereport:as:oldest', self::C, $g['oldestdays']) : '',
                'tone' => $g['week'] ? 'warn' : 'info'],
            ['label' => get_string('coursereport:as:late', self::C), 'value' => $late,
                'sub' => $submitted ? round($late / $submitted * 100) . '%' : '', 'tone' => 'info'],
        ];
        $pass = $grades['gradepass'];
        $cols = [];
        foreach (\local_chronifycompliance\course\assessment::bands($grades['percents']) as $band => $count) {
            $cols[] = [$band === 80 ? '80+' : (string) $band, $count, $pass > 0 && $band + 10 <= $pass ? 'crit' : 'ink'];
        }
        $gradecard = $grades['percents'] ? [
            'title' => get_string('coursereport:as:grades', self::C),
            'sub' => $pass > 0 ? get_string('coursereport:as:gradessub', self::C, (object) ['count' => count($grades['percents']),
                'pass' => round($pass)]) : get_string('coursereport:as:gradesnopass', self::C, count($grades['percents'])),
            'chart' => design::columns(
                $cols,
                150,
                $pass > 0 ? [min(100, $pass / 90 * 100), get_string('coursereport:as:passmark', self::C, round($pass))] : null
            ),
            'note' => $pass > 0 ? get_string('coursereport:as:gradesnote', self::C, (object) ['median' => round($grades['median']),
                'below' => $grades['below']]) : get_string(
                    'coursereport:as:gradesnotenopass',
                    self::C,
                    round($grades['median'])
                ),
        ] : null;
        $modinfo = get_fast_modinfo($this->course);
        $arows = [];
        foreach ($assignments as $a) {
            $cm = $modinfo->cms[$a->cmid] ?? null;
            $arows[] = ['name' => $a->name, 'url' => $cm && $cm->url ? $cm->url->out(false) : '',
                'due' => $a->due ? designed_report::short_date($a->due) : '', 'submitted' => $a->submitted, 'late' => $a->late,
                'waiting' => $a->waiting, 'oldest' => $a->waiting ? get_string('coursereport:as:days', self::C, $a->oldestdays)
                    : ''];
        }
        $q = \local_chronifycompliance\course\assessment::questions($id);
        $qrows = [];
        foreach ($q['questions'] as $question) {
            $qrows[] = ['name' => $question->name, 'quiz' => $question->quiz, 'correct' => $question->correct . '%',
                'tells' => get_string($question->tells ? 'yes' : 'no'),
                'tellstone' => match ($question->suggestion) {
                    'key', 'reversed' => 'crit',
                    'fair' => 'ok',
                    default => '',
                },
                'shade' => match ($question->suggestion) {
                    'key', 'reversed' => 'crit',
                    'easy' => 'warn',
                    default => '',
                },
                'suggestion' => $question->suggestion === '' ? '' : get_string(
                    'coursereport:as:q:' . $question->suggestion,
                    self::C
                )];
        }
        return [
            'numbers' => $numbers,
            'numbercount' => count($numbers),
            'grades' => $gradecard,
            'assignments' => $arows,
            'hasassignments' => (bool) $arows,
            'assignmentcount' => get_string(
                count($arows) === 1 ? 'coursereport:as:assignment1' : 'coursereport:as:assignmentn',
                self::C,
                count($arows)
            ),
            'questions' => $qrows,
            'hasquestions' => (bool) $qrows,
            'questionsnote' => get_string('coursereport:as:qnote', self::C, (object) [
                'attempts' => \local_chronifycompliance\report\base_report::number($q['attempts']),
                'min' => \local_chronifycompliance\data\datasets\quizzes::MIN_JUDGED]),
        ];
    }

    /**
     * The Engagement tab: active learners, forums, H5P, feedback and badges.
     *
     * @return array
     */
    public function export_engagement(): array {
        global $DB;
        $id = (int) $this->course->id;
        $f = $this->facts();
        $c = \local_chronifycompliance\course\engagement::counts($id);
        $weeks = \local_chronifycompliance\course\engagement::weekly_active($id);
        $active = end($weeks)['count'];
        $learners = $f['learners']['learners'];
        $numbers = [
            ['label' => get_string('coursereport:en:active', self::C), 'value' => $active,
                'sub' => $learners ? get_string('coursereport:en:ofenrolled', self::C, round(min(1, $active / $learners) * 100))
                    : '', 'tone' => 'info'],
            ['label' => get_string('coursereport:en:posts', self::C), 'value' => $c['posts'],
                'sub' => $c['unanswered'] ? get_string('coursereport:en:unansweredn', self::C, $c['unanswered']) : '',
                'tone' => $c['unanswered'] ? 'warn' : 'info'],
            ['label' => get_string('coursereport:en:h5p', self::C), 'value' => $c['h5p'], 'sub' => '', 'tone' => 'info'],
            ['label' => get_string('coursereport:en:responses', self::C), 'value' => $c['responses'],
                'sub' => $c['rating'] === null ? '' : get_string('coursereport:en:average', self::C, format_float($c['rating'], 1)),
                'tone' => 'info'],
            ['label' => get_string('coursereport:en:badges', self::C), 'value' => $c['badges'], 'sub' => '', 'tone' => 'info'],
        ];
        $cols = [];
        $month = '';
        foreach ($weeks as $i => $w) {
            $label = \core_text::strtoupper(userdate($w['start'], '%b'));
            $last = $i === count($weeks) - 1;
            $cols[] = [$last ? get_string('coursereport:en:now', self::C) : ($label !== $month ? $label : ''), $w['count']];
            $month = $label;
        }
        $trend = \local_chronifycompliance\course\engagement::trend(array_column($weeks, 'count'));
        if ($trend >= 2) {
            $since = $weeks[count($weeks) - 1 - $trend]['start'];
            $trendnote = get_string('coursereport:en:down', self::C, (object) ['weeks' => $trend,
                'since' => designed_report::short_date($since)]);
        } else if ($trend <= -2) {
            $trendnote = get_string('coursereport:en:up', self::C, -$trend);
        } else {
            $trendnote = get_string('coursereport:en:steady', self::C);
        }
        $legend = [[get_string('coursereport:en:fb5', self::C), 'ink'], [get_string('coursereport:en:fb4', self::C), 'accent'],
            [get_string('coursereport:en:fb3', self::C), 'pale'], [get_string('coursereport:en:fb12', self::C), 'crit']];
        $fb = \local_chronifycompliance\course\engagement::feedback($id);
        $feedback = $fb ? [
            'title' => get_string('coursereport:en:feedback', self::C),
            'sub' => get_string('coursereport:en:feedbacksub', self::C, $c['responses']),
            'chart' => design::stack(array_map(fn($q) => [$q['question'], $q['counts']], $fb), $legend),
            'note' => get_string('coursereport:en:feedbacknote', self::C),
        ] : null;
        $un = \local_chronifycompliance\course\engagement::unanswered($id);
        $rows = [];
        if ($un['list']) {
            $discussionids = array_map(fn($r) => (int) $r->discussionid, $un['list']);
            $subjects = $DB->get_records_list('forum_discussions', 'id', $discussionids, '', 'id, name');
            $users = $DB->get_records_list(
                'user',
                'id',
                array_unique(array_map(fn($r) => (int) $r->userid, $un['list'])),
                '',
                'id, ' . implode(', ', \core_user\fields::get_name_fields())
            );
            foreach ($un['list'] as $r) {
                $rows[] = [
                    'name' => isset($subjects[$r->discussionid]) ? format_string($subjects[$r->discussionid]->name) : '',
                    'url' => (new moodle_url('/mod/forum/discuss.php', ['d' => $r->discussionid]))->out(false),
                    'forum' => (string) $r->forum,
                    'by' => isset($users[$r->userid]) ? fullname($users[$r->userid]) : '',
                    'waiting' => get_string('coursereport:as:days', self::C, (int) floor((time() - (int) $r->created) / DAYSECS)),
                ];
            }
        }
        return [
            'numbers' => $numbers,
            'numbercount' => count($numbers),
            'weekly' => [
                'title' => get_string('coursereport:en:weekly', self::C),
                'sub' => get_string('coursereport:en:weeklysub', self::C, \local_chronifycompliance\course\engagement::WEEKS),
                'chart' => design::columns($cols, 150),
                'note' => $trendnote,
            ],
            'feedback' => $feedback,
            'unanswered' => $rows,
            'hasunanswered' => (bool) $rows,
            'unansweredfoot' => get_string('coursereport:en:shown', self::C, (object) ['total' => $un['total'],
                'count' => count($rows)]),
        ];
    }

    /**
     * The Time tab: total, median and spread of time, time week by week and time to complete.
     *
     * @return array
     */
    public function export_time(): array {
        $id = (int) $this->course->id;
        $f = $this->facts();
        $t = \local_chronifycompliance\course\timing::learners($id);
        $values = array_values($t['seconds']);
        $total = array_sum($values);
        $completed = array_values($t['completed']);
        $veryfast = count(array_filter($completed, fn($s) => $s < \local_chronifycompliance\course\timing::VERY_FAST));
        $start = \local_chronifycompliance\local\timetrack::start_day();
        $numbers = [
            ['label' => get_string('coursereport:ti:total', self::C), 'value' => self::hours($total),
                'sub' => get_string($t['estimated'] > 0 ? 'coursereport:ti:partly' : 'coursereport:ti:measured', self::C),
                'tone' => 'info'],
            ['label' => get_string('coursereport:ti:median', self::C), 'value' => $values
                ? self::hours((int) summary::median($values)) : '-', 'sub' => $f['time']['usual']
                ? get_string('coursereport:num:usual', self::C, self::hours($f['time']['usual'])) : '', 'tone' => 'info'],
            ['label' => get_string('coursereport:ti:fastest', self::C), 'value' => $values ? get_string(
                'coursereport:ti:under',
                self::C,
                self::hours(\local_chronifycompliance\course\timing::percentile($values, 0.1))
            ) : '-', 'sub' => $veryfast ? get_string('coursereport:ti:veryfast', self::C, $veryfast) : '', 'tone' => 'warn'],
            ['label' => get_string('coursereport:ti:slowest', self::C), 'value' => $values ? get_string(
                'coursereport:ti:over',
                self::C,
                self::hours(\local_chronifycompliance\course\timing::percentile($values, 0.9))
            ) : '-', 'sub' => '', 'tone' => 'info'],
        ];
        $weeks = \local_chronifycompliance\course\timing::weekly($id);
        $labels = [];
        $month = '';
        foreach ($weeks as $i => $w) {
            $label = \core_text::strtoupper(userdate($w['start'], '%b'));
            $labels[] = $i === count($weeks) - 1 ? get_string('coursereport:en:now', self::C) : ($label !== $month ? $label : '');
            $month = $label;
        }
        $bandlabels = ['< 0.5 h', '1', '1.5', '2', '3', '4', '4+'];
        $cols = [];
        foreach (\local_chronifycompliance\course\timing::bands($completed) as $i => $count) {
            $cols[] = [$bandlabels[$i], $count, $i === 0 && $veryfast ? 'warn' : 'ink'];
        }
        return [
            'intro' => $start ? get_string('coursereport:ti:intro', self::C, userdate(
                \DateTime::createFromFormat('Ymd', (string) $start)->setTime(12, 0)->getTimestamp(),
                get_string('strftimedate', 'langconfig')
            )) : get_string('coursereport:ti:introest', self::C),
            'numbers' => $numbers,
            'numbercount' => count($numbers),
            'weekly' => [
                'title' => get_string('coursereport:ti:weekly', self::C),
                'sub' => get_string('coursereport:ti:weeklysub', self::C),
                'chart' => design::line(array_map(fn($w) => round($w['seconds'] / HOURSECS, 1), $weeks), $labels, 150),
                'note' => '',
            ],
            'complete' => [
                'title' => get_string('coursereport:ti:complete', self::C),
                'sub' => get_string('coursereport:ti:completesub', self::C, count($completed)),
                'chart' => design::columns($cols, 150),
                'note' => $veryfast ? get_string('coursereport:ti:fastnote', self::C, $veryfast) : ($completed
                    ? get_string('coursereport:ti:mediannote', self::C, self::hours((int) summary::median($completed)))
                    : get_string('coursereport:ti:nocompletions', self::C)),
            ],
            'peractivity' => $this->time_per_activity(),
        ];
    }

    /**
     * Time per activity in course order, slow ones in red with how many times their neighbours they take.
     *
     * @return array|null rows (index, name, width, minutes, slow, times), note, contenturl
     */
    private function time_per_activity(): ?array {
        global $DB;
        $id = (int) $this->course->id;
        $times = $DB->get_records_menu(\local_chronifycompliance\data\datasets\cmtime::TABLE, ['pass' =>
            \local_chronifycompliance\data\dataset::get_complete_pass('cmtime'), 'courseid' => $id], '', 'cmid, median');
        if (!$times) {
            return null;
        }
        $slow = [];
        foreach (\local_chronifycompliance\content\view::findings($id) as $f) {
            if ($f->kind === \local_chronifycompliance\content\finder::SLOW && !$f->dismissal) {
                $slow[(int) $f->cmid] = (float) $f->value;
            }
        }
        $max = max($times) ?: 1;
        $rows = [];
        $worst = null;
        foreach (get_fast_modinfo($this->course)->get_cms() as $cm) {
            if (empty($times[$cm->id])) {
                continue;
            }
            $isslow = isset($slow[$cm->id]);
            $rows[] = ['index' => count($rows) + 1, 'name' => $cm->get_name(), 'width' => round($times[$cm->id] / $max * 100),
                'minutes' => self::minutes((int) $times[$cm->id]), 'slow' => $isslow,
                'times' => $isslow ? format_float($slow[$cm->id], 1, true, true) . "\u{00D7}" : ''];
            if ($isslow && (!$worst || $slow[$cm->id] > $worst[1])) {
                $worst = [$cm->get_name(), $slow[$cm->id]];
            }
        }
        return [
            'rows' => $rows,
            'note' => $worst ? get_string('coursereport:ti:slownote', self::C, (object) ['name' => $worst[0],
                'times' => format_float($worst[1], 1, true, true)]) : '',
            'contenturl' => $worst ? self::url($id, self::TAB_CONTENT, ['f' => 'slow'])->out(false) : null,
        ];
    }

    /**
     * The Training tab: who must take the course, who is overdue or due soon, and renewals coming up.
     *
     * @return array
     */
    public function export_training(): array {
        global $DB;
        $id = (int) $this->course->id;
        $t = \local_chronifycompliance\course\training::figures($id);
        $rule = $t['rule'];
        $who = '';
        if ($rule) {
            $cohort = $rule['cohortid'] ? $DB->get_field('cohort', 'name', ['id' => $rule['cohortid']]) : false;
            $who = $cohort !== false ? get_string('coursereport:tr:cohort', self::C, format_string($cohort))
                : get_string('coursereport:tr:everyone', self::C);
            $who .= ', ' . ($rule['date'] ? get_string('coursereport:tr:by', self::C, designed_report::short_date(
                (int) $rule['date']
            )) : get_string('coursereport:tr:within', self::C, $rule['days']));
        }
        $months = $t['months'];
        $period = !$months ? get_string('coursereport:tr:noperiod', self::C) : ($months % 12 === 0
            ? get_string($months === 12 ? 'coursereport:tr:year1' : 'coursereport:tr:years', self::C, $months / 12)
            : get_string($months === 1 ? 'coursereport:tr:month1' : 'coursereport:tr:months', self::C, $months));
        $numbers = [
            ['label' => get_string('coursereport:tr:requiredfor', self::C), 'value' => $t['people'],
                'sub' => $rule ? get_string('coursereport:tr:onerule', self::C) : get_string('coursereport:tr:norule', self::C),
                'tone' => 'info'],
            ['label' => get_string('coursereport:num:overdue', self::C), 'value' => $t['overdue'], 'sub' => '',
                'tone' => 'crit'],
            ['label' => get_string('coursereport:tr:duesoon', self::C), 'value' => $t['duesoon'], 'sub' => '', 'tone' => 'info'],
            ['label' => get_string('coursereport:tr:lapsing', self::C), 'value' => $t['lapsing'],
                'sub' => get_string('coursereport:tr:certificates', self::C), 'tone' => 'info'],
            ['label' => get_string('coursereport:tr:period', self::C), 'value' => $period, 'sub' => '', 'tone' => 'info'],
        ];
        $lapses = \local_chronifycompliance\course\training::lapses($id);
        $cols = [];
        $first = null;
        foreach ($lapses as $m) {
            $cols[] = [\core_text::strtoupper(userdate($m['start'], '%b')), $m['count']];
            if ($m['count'] && !$first) {
                $first = $m;
            }
        }
        return [
            'ready' => $months ? $this->export_ready() : null,
            'past' => $this->export_past(),
            'nudges' => \local_chronifycompliance\notify\sequences\course_block::export($this->course, $this->nudges),
            'suggested' => $this->export_suggested(),
            'numbers' => $numbers,
            'numbercount' => count($numbers),
            'rules' => $rule ? [['who' => $who, 'people' => $t['people'], 'completed' => $t['completed'],
                'overdue' => $t['overdue']]] : [],
            'hasrules' => (bool) $rule,
            'rulecount' => get_string($rule ? 'coursereport:tr:onerule' : 'coursereport:tr:norule', self::C),
            'seton' => get_string('coursereport:tr:seton', self::C, (object) [
                'required' => (new moodle_url('/local/chronifycompliance/required.php'))->out(),
                'renewals' => (new moodle_url('/local/chronifycompliance/renewals.php'))->out()]),
            'lapses' => [
                'title' => get_string('coursereport:tr:lapses', self::C),
                'sub' => get_string('coursereport:tr:lapsessub', self::C),
                'chart' => design::columns($cols, 150),
                'note' => $first ? get_string('coursereport:tr:lapsesnote', self::C, (object) ['count' => $first['count'],
                    'month' => userdate($first['start'], '%B'), 'date' => designed_report::short_date($first['start'])])
                    : get_string('coursereport:tr:nolapses', self::C, \local_chronifycompliance\course\training::MONTHS),
            ],
        ];
    }

    /**
     * Training tab: people ready to take the course again, with Reset now for those chosen.
     *
     * @return array
     */
    private function export_ready(): array {
        global $DB;
        $id = (int) $this->course->id;
        $now = time();
        $all = $this->status === self::ALL_READY;
        $total = \local_chronifycompliance\recert\ready::count($id, $now);
        $people = \local_chronifycompliance\recert\ready::people($id, $now, $all ? 0 : self::RECERT_ROWS);
        $users = self::users(array_map(fn($r) => (int) $r->userid, $people));
        $rows = [];
        foreach ($people as $row) {
            $userid = (int) $row->userid;
            $days = (int) ceil(((int) $row->expires - $now) / DAYSECS);
            $rows[] = [
                'userid' => $userid,
                'name' => $users[$userid] ?? get_string('unknownuser'),
                'url' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $userid, 'tab' => 'training']))
                    ->out(false),
                'completed' => designed_report::short_date((int) $row->timecompleted),
                'lapses' => designed_report::short_date((int) $row->expires),
                'state' => $days <= 0 ? get_string('coursereport:tr:lapsed', self::C)
                    : get_string($days === 1 ? 'coursereport:tr:lapsesin1' : 'coursereport:tr:lapsesin', self::C, $days),
                'kind' => $days <= 0 ? 'red' : 'amber',
                'checked' => false,
            ];
        }
        $mode = \local_chronifycompliance\local\renewals::resets()[$id] ?? null;
        $renewals = new moodle_url('/local/chronifycompliance/renewals.php', ['search' => $this->course->shortname]);
        $canreset = has_capability('local/chronifycompliance:applyfix', \context_course::instance($id));
        return [
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'total' => $total,
            'canreset' => $canreset && $rows,
            'resetstate' => $mode ? get_string('coursereport:tr:reseton:' . $mode, self::C, $renewals->out())
                : get_string('coursereport:tr:resetoff', self::C, $renewals->out()),
            'chosen' => get_string('coursereport:tr:chosen', self::C, ['chosen' => 0, 'total' => $total]),
            'chooseall' => $total > count($rows) || $total > 1 ? get_string('coursereport:tr:chooseall', self::C, $total) : '',
            'showall' => !$all && $total > count($rows) ? self::url($id, self::TAB_TRAINING, ['f' => self::ALL_READY])->out(false)
                : '',
            'button' => get_string('coursereport:tr:resetnow', self::C, 0),
            'actionurl' => self::url($id, self::TAB_TRAINING)->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * Training tab: past completions kept when a completion was reset.
     *
     * @return array
     */
    private function export_past(): array {
        $id = (int) $this->course->id;
        $all = $this->status === self::ALL_PAST;
        $total = \local_chronifycompliance\recert\history::count_course($id);
        $records = \local_chronifycompliance\recert\history::for_course($id, $all ? 0 : self::RECERT_ROWS);
        $userids = [];
        foreach ($records as $record) {
            $userids[] = (int) $record->userid;
            $userids[] = (int) $record->resetby;
        }
        $users = self::users($userids);
        $rows = [];
        foreach ($records as $record) {
            $rows[] = [
                'name' => $users[(int) $record->userid] ?? get_string('unknownuser'),
                'url' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $record->userid, 'tab' => 'training']))
                    ->out(false),
            ] + self::past_cells($record, $users);
        }
        return [
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'downloadurl' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $id, 'action' => 'recertcsv',
                'sesskey' => sesskey()]))->out(false),
            'foot' => $rows ? get_string('coursereport:tr:pastshown', self::C, ['shown' => count($rows), 'total' => $total]) : '',
            'showall' => !$all && $total > count($rows) ? self::url($id, self::TAB_TRAINING, ['f' => self::ALL_PAST])->out(false)
                : '',
        ];
    }

    /**
     * Completed, grade, certificate, reset and how of a past completion, as people read them.
     *
     * @param \stdClass $record A row of recert\history.
     * @param array $users user id => full name
     * @return array completed, grade, certificate, reset, how
     */
    public static function past_cells(\stdClass $record, array $users): array {
        $by = (int) $record->resetby;
        return [
            'completed' => designed_report::short_date((int) $record->timecompleted),
            'grade' => $record->grade === null ? '' : round((float) $record->grade * 100) . '%',
            'certificate' => $record->certificate === null ? '' : format_string($record->certificate),
            'reset' => designed_report::short_date((int) $record->timereset),
            'how' => $record->how === \local_chronifycompliance\recert\history::DUE
                ? get_string('coursereport:tr:how:due', self::C)
                : ($by && isset($users[$by]) ? get_string('coursereport:tr:how:nowby', self::C, $users[$by])
                    : get_string('coursereport:tr:how:now', self::C)),
        ];
    }

    /**
     * Full names of people.
     *
     * @param int[] $userids
     * @return array user id => full name
     */
    public static function users(array $userids): array {
        global $DB;
        $userids = array_values(array_unique(array_filter($userids)));
        $out = [];
        $fields = implode(',', \core_user\fields::get_name_fields()) . ', id';
        foreach (array_chunk($userids, 1000) as $chunk) {
            foreach ($DB->get_records_list('user', 'id', $chunk, '', $fields) as $user) {
                $out[(int) $user->id] = fullname($user);
            }
        }
        return $out;
    }

    /**
     * The Teachers tab: each teacher's grading, replies, edits and time, and recent changes to the course.
     *
     * @return array
     */
    public function export_teachers(): array {
        global $DB;
        $id = (int) $this->course->id;
        $context = \context_course::instance($id);
        $list = \local_chronifycompliance\course\teachers::all($id);
        $changes = \local_chronifycompliance\course\teachers::changes($id);
        $userids = array_unique(array_merge(array_map(fn($t) => $t->userid, $list), array_map(
            fn($c) => (int) $c->userid,
            $changes
        )));
        $users = $userids ? $DB->get_records_list(
            'user',
            'id',
            $userids,
            '',
            'id, ' . implode(', ', \core_user\fields::get_name_fields())
        ) : [];
        $roles = role_fix_names(get_all_roles($context), $context, ROLENAME_ALIAS, true);
        $rows = [];
        foreach ($list as $t) {
            if (!isset($users[$t->userid])) {
                continue;
            }
            $names = [];
            foreach (get_user_roles($context, $t->userid, false) as $ra) {
                $names[(int) $ra->roleid] = $roles[$ra->roleid] ?? '';
            }
            $rows[] = [
                'name' => fullname($users[$t->userid]),
                'url' => learner_person::url($t->userid)->out(false),
                'sub' => $t->everygraded ? get_string('coursereport:te:grades', self::C) : '',
                'roles' => array_values(array_filter($names)),
                'shade' => $t->waiting ? 'warn' : '',
                'graded' => $t->graded,
                'waiting' => $t->waiting ?: '',
                'gradedays' => $t->gradedays === null ? '' : get_string('coursereport:as:days', self::C, round($t->gradedays)),
                'replies' => $t->replies,
                'lastedit' => $t->lastedit ? designed_report::short_date($t->lastedit) : '',
                'time' => \local_chronifycompliance\report\base_report::active_time($t->seconds),
                'lastaccess' => $t->lastaccess ? learner_person::when($t->lastaccess) : get_string('never'),
            ];
        }
        $crows = [];
        foreach ($changes as $c) {
            $crows[] = ['when' => designed_report::short_date((int) $c->timecreated),
                'who' => isset($users[$c->userid]) ? fullname($users[$c->userid]) : '',
                'change' => \local_chronifycompliance\course\teachers::describe($c)];
        }
        $note = get_string('coursereport:te:changesnote', self::C);
        $stuck = $this->facts()['stuck']['top'];
        if ($stuck && $stuck['cmid']) {
            foreach ($changes as $c) {
                if ((int) $c->cmid === $stuck['cmid'] && $c->action === 'updated') {
                    $note .= ' ' . get_string('coursereport:te:stuckchange', self::C, (object) ['name' => $stuck['name'],
                        'date' => designed_report::short_date((int) $c->timecreated)]);
                    break;
                }
            }
        }
        return [
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'actions' => $this->teacher_actions($list, $users),
            'changes' => $crows,
            'haschanges' => (bool) $crows,
            'changesnote' => $note,
        ];
    }

    /** @var array|null Ready to launch items, read once. */
    private ?array $launch = null;

    /**
     * Whether the course starts within the next 30 days.
     *
     * @return bool
     */
    public function starts_soon(): bool {
        return \local_chronifycompliance\local\readiness::starts_soon($this->course);
    }

    /**
     * Ready to launch items, once per page.
     *
     * @return array[]
     */
    private function launch_items(): array {
        return $this->launch ??= \local_chronifycompliance\course\launch::items($this->course);
    }

    /**
     * Ready to launch: days to the start and each item, not ready first.
     *
     * @return array
     */
    public function export_launch(): array {
        $items = $this->launch_items();
        $notready = count(array_filter($items, fn($i) => $i['state'] === 'notready'));
        $rows = [];
        foreach ($items as $i) {
            $rows[] = [
                'state' => $i['state'],
                'statelabel' => get_string('coursereport:launch:' . $i['state'], self::C),
                'text' => get_string('coursereport:launch:' . $i['key'], self::C, (object) $i['a']),
                'why' => $i['message'] ?? get_string('coursereport:launch:' . $i['key'] . 'why', self::C, (object) $i['a']),
                'url' => $i['url'],
                'action' => $i['url'] ? get_string('coursereport:launch:how', self::C) : '',
            ];
        }
        return [
            'days' => max(1, (int) ceil(((int) $this->course->startdate - time()) / DAYSECS)),
            'summary' => get_string(
                $notready === 1 ? 'coursereport:launch:days1' : 'coursereport:launch:days',
                self::C,
                $notready
            ),
            'ready' => !$notready,
            'readylabel' => get_string($notready ? 'coursereport:launch:notready' : 'coursereport:launch:ready', self::C),
            'items' => $rows,
            'note' => get_string('coursereport:launch:note', self::C, \local_chronifycompliance\local\readiness::SOON_DAYS),
        ];
    }

    /**
     * The Health tab: the health trend, the latest scan and the problems found.
     *
     * @return array
     */
    public function export_health(): array {
        global $DB;
        $id = (int) $this->course->id;
        $f = $this->facts();
        $history = $f['health']['history'];
        $labels = [];
        $month = '';
        foreach ($history as $i => $row) {
            $label = \core_text::strtoupper(userdate((int) $row->timecreated, '%b'));
            $labels[] = $i === count($history) - 1 ? get_string('coursereport:en:now', self::C) : ($label !== $month ? $label : '');
            $month = $label;
        }
        $note = get_string('coursereport:he:nohistory', self::C);
        if (count($history) > 1) {
            $first = (int) $history[0]->score;
            $last = (int) end($history)->score;
            // The biggest weekly drop, and the change to the course just before it.
            $drop = null;
            for ($i = 1; $i < count($history); $i++) {
                $d = (int) $history[$i - 1]->score - (int) $history[$i]->score;
                if ($d > 0 && (!$drop || $d > $drop[0])) {
                    $drop = [$d, (int) $history[$i - 1]->timecreated, (int) $history[$i]->timecreated];
                }
            }
            if ($last < $first && $drop) {
                $note = get_string('coursereport:he:down', self::C, (object) ['points' => $first - $last,
                    'since' => designed_report::short_date($drop[1])]);
                $change = $DB->get_records_select(
                    \local_chronifycompliance\data\datasets\coursechanges::TABLE,
                    "courseid = :courseid AND target = 'module' AND timecreated > :from AND timecreated <= :to",
                    ['courseid' => $id, 'from' => $drop[1], 'to' => $drop[2]],
                    'timecreated DESC',
                    'id, name, timecreated',
                    0,
                    1
                );
                if ($change) {
                    $c = reset($change);
                    $note = get_string('coursereport:he:downchange', self::C, (object) ['points' => $first - $last,
                        'since' => designed_report::short_date((int) $c->timecreated), 'name' => $c->name]);
                }
            } else if ($last > $first) {
                $note = get_string('coursereport:he:up', self::C, $last - $first);
            } else {
                $note = get_string('coursereport:he:steady', self::C);
            }
        }
        $findings = \local_chronifycompliance\local\finding_store::get_course_findings($id);
        $bysev = array_count_values(array_map(fn($x) => $x->severity, $findings));
        $critical = $bysev[\local_chronifycompliance\check\base_check::SEVERITY_CRITICAL] ?? 0;
        $warnings = $bysev[\local_chronifycompliance\check\base_check::SEVERITY_WARNING] ?? 0;
        usort($findings, fn($a, $b) => $b->severity <=> $a->severity);
        $modinfo = get_fast_modinfo($this->course);
        $problemsurl = new moodle_url('/local/chronifycompliance/course.php', ['id' => $id, 'tab' => 'problems']);
        $rows = [];
        foreach ($findings as $x) {
            $check = \local_chronifycompliance\check\check_registry::get_check($x->checkid);
            $cm = $x->cmid ? ($modinfo->cms[$x->cmid] ?? null) : null;
            $severity = match ($x->severity) {
                \local_chronifycompliance\check\base_check::SEVERITY_CRITICAL => 'critical',
                \local_chronifycompliance\check\base_check::SEVERITY_WARNING => 'warning',
                default => 'info',
            };
            $guided = $check instanceof \local_chronifycompliance\check\guided_fix;
            $rows[] = [
                'name' => $check ? $check->get_name() : $x->checkid,
                'where' => $cm ? $cm->get_formatted_name() : $x->get_message(),
                'severity' => $severity,
                'severitylabel' => get_string('severity:' . $severity, self::C),
                'url' => $x->fixable && $guided && !empty($x->id)
                    ? (new moodle_url('/local/chronifycompliance/guided.php', ['id' => $x->id]))->out(false)
                    : (new moodle_url($problemsurl, [], 'finding-' . ($x->id ?? 0)))->out(false),
                'action' => get_string($x->fixable ? ($guided ? 'dashboard:fixforme' : 'coursereport:he:preview')
                    : 'coursereport:launch:how', self::C),
                'primary' => $x->fixable && $guided,
            ];
        }
        $broken = \local_chronifycompliance\links\link_scan::is_enabled() ? $DB->count_records(
            'local_chronifycompliance_link',
            ['courseid' => $id, 'status' => 1]
        ) : 0;
        if ($broken) {
            $rows[] = ['name' => get_string($broken === 1 ? 'coursereport:he:link1' : 'coursereport:he:links', self::C, $broken),
                'where' => get_string('coursereport:he:linkswhere', self::C), 'severity' => 'warning',
                'severitylabel' => get_string('severity:warning', self::C),
                'url' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $id, 'tab' => 'links']))->out(false),
                'action' => get_string('coursereport:he:seelinks', self::C), 'primary' => false];
        }
        $score = $f['health']['score'];
        return [
            'trend' => [
                'title' => get_string('coursereport:he:trend', self::C),
                'sub' => get_string('coursereport:he:trendsub', self::C),
                'chart' => design::line(
                    $history ? array_map(fn($r) => (int) $r->score, $history) : [0, 0],
                    $labels ?: ['', ''],
                    140
                ),
                'note' => $note,
            ],
            'now' => [
                'title' => get_string('coursereport:he:now', self::C),
                'sub' => get_string('coursereport:he:nowsub', self::C),
                'chart' => ['nums' => ['count' => 3, 'numbers' => [
                    ['label' => get_string('coursereport:num:health', self::C), 'value' => $score ?? '-',
                        'suffix' => $score === null ? '' : '/100', 'tone' => $score !== null && $score < 70 ? 'warn' : 'info'],
                    ['label' => get_string('severity:critical', self::C), 'value' => $critical],
                    ['label' => get_string('coursereport:he:warnings', self::C), 'value' => $warnings],
                ]]],
                'note' => '',
            ],
            'problems' => $rows,
            'hasproblems' => (bool) $rows,
            'problemcount' => get_string('coursereport:he:count', self::C, (object) ['critical' => $critical,
                'warnings' => $warnings]),
            'foot' => get_string('coursereport:he:foot', self::C, $problemsurl->out()),
            'note' => (int) $this->course->startdate > time() ? '' : get_string('coursereport:he:note', self::C),
        ];
    }

    /**
     * Suggested for learners on the Training tab: resets only, each previewed and confirmed before anything changes.
     *
     * @return array|null Null when there is nothing to suggest.
     */
    private function export_suggested(): ?array {
        global $DB;
        $id = (int) $this->course->id;
        $list = \local_chronifycompliance\course\suggest::for_course($id);
        if (!$list) {
            return null;
        }
        $users = $DB->get_records_list('user', 'id', array_unique(array_map(fn($s) => $s->userid, $list)));
        $can = has_capability('local/chronifycompliance:applyfix', \context_course::instance($id));
        $rows = [];
        foreach ($list as $s) {
            if (!isset($users[$s->userid])) {
                continue;
            }
            $words = \local_chronifycompliance\course\suggest::words($s, $users[$s->userid]);
            $rows[] = [
                'name' => fullname($users[$s->userid]),
                'url' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $s->userid, 'tab' => 'training']))
                    ->out(false),
                'group' => format_string((string) $users[$s->userid]->department),
                'why' => array_map(fn($w) => ['text' => $w], $words['why']),
                'done' => $s->done . '%',
                'what' => $words['what'],
                'previewurl' => $can ? self::url($id, self::TAB_TRAINING, ['action' => 'suggestreset',
                    'learner' => $s->userid, 'kind' => $s->kind, 'sesskey' => sesskey()])->out(false) : '',
            ];
        }
        return ['rows' => $rows, 'hasrows' => (bool) $rows];
    }

    /**
     * The Timeline tab: what happened in the course, newest first, with the period and kinds chosen.
     *
     * @return array
     */
    public function export_timeline(): array {
        global $DB;
        $id = (int) $this->course->id;
        $events = \local_chronifycompliance\course\timeline::events($this->course, $this->period, $this->kinds);
        $userids = array_filter(array_unique(array_map(fn($e) => (int) ($e['userid'] ?? 0), $events)));
        $users = $userids ? $DB->get_records_list('user', 'id', $userids, '', 'id, '
            . implode(', ', \core_user\fields::get_name_fields())) : [];
        $discussionids = array_filter(array_map(fn($e) => (int) ($e['discussionid'] ?? 0), $events));
        $subjects = $discussionids ? $DB->get_records_list('forum_discussions', 'id', $discussionids, '', 'id, name') : [];
        $name = fn(int $userid) => isset($users[$userid]) ? fullname($users[$userid]) : get_string(
            'coursereport:tl:someone',
            self::C
        );
        $rows = [];
        foreach ($events as $e) {
            $text = '';
            $sub = '';
            switch ($e['type']) {
                case 'completed':
                    $text = $e['count'] === 1 ? get_string('coursereport:tl:completed1', self::C, $name($e['userid']))
                        : get_string('coursereport:tl:completed', self::C, $e['count']);
                    break;
                case 'enrolled':
                    $text = get_string(
                        $e['count'] === 1 ? 'coursereport:tl:enrolled1' : 'coursereport:tl:enrolled',
                        self::C,
                        $e['count']
                    );
                    break;
                case 'overdue':
                    $text = get_string(
                        $e['count'] === 1 ? 'coursereport:tl:overdue1' : 'coursereport:tl:overdue',
                        self::C,
                        $e['count']
                    );
                    $sub = get_string('coursereport:num:required', self::C);
                    break;
                case 'due':
                    $text = get_string('coursereport:tl:due', self::C, $e['name']);
                    $sub = get_string('coursereport:tl:duesub', self::C, (object) $e['extra']);
                    break;
                case 'edit':
                    $text = $name($e['userid']) . ': ' . \local_chronifycompliance\course\teachers::describe($e['change']);
                    break;
                case 'forum':
                    $subject = isset($subjects[$e['discussionid']]) ? format_string($subjects[$e['discussionid']]->name) : '';
                    $text = get_string('coursereport:tl:forum', self::C, (object) ['name' => $name($e['userid']),
                        'subject' => $subject]);
                    $sub = $e['unanswered'] ? get_string('coursereport:tl:unanswered', self::C, $e['unanswered']) : '';
                    break;
                case 'message':
                    $x = $e['extra'];
                    $what = get_string('coursereport:tl:what:' . $x['kind'], self::C);
                    $kind = $x['pending'] ? get_string('coursereport:tl:kind:sending', self::C, $what) : $what;
                    if ($x['pending']) {
                        $text = get_string('coursereport:tl:messagepending', self::C, (object) ['what' => $what,
                            'count' => $x['count'] + $x['pending'], 'pending' => $x['pending'],
                            'by' => userdate($x['lastsend'], get_string('strftimedaydatetime', 'langconfig'))]);
                        $cancel = $this->can_message() ? ['logid' => $x['logid'], 'sesskey' => sesskey(),
                            'url' => self::url($id, self::TAB_TIMELINE)->out(false)] : null;
                    } else {
                        $text = get_string('coursereport:tl:message', self::C, (object) ['what' => $what,
                            'count' => $x['count']]);
                    }
                    $sub = $x['managers'] ? get_string('coursereport:tl:messagemanagers', self::C, $x['managers']) : '';
                    if ($x['cancelled']) {
                        $sub = trim($sub . ' ' . get_string('coursereport:tl:messagecancelled', self::C, $x['cancelled']));
                    }
                    break;
                case 'content':
                    $row = \local_chronifycompliance\content\view::row($this->course, $e['finding'], 0, true, false);
                    $text = $row['title'];
                    $sub = $row['detail'];
                    $link = ['text' => get_string('coursereport:tl:seecontent', self::C),
                        'url' => self::url($id, self::TAB_CONTENT)->out(false)];
                    break;
                case 'task':
                    $text = get_string('coursereport:tl:task', self::C, format_string($e['extra']['title']));
                    $sub = get_string('plan:closedhow:' . $e['extra']['closedhow'], self::C);
                    $link = ['text' => get_string('nav:plan', self::C),
                        'url' => (new \moodle_url('/local/chronifycompliance/plan.php'))->out(false)];
                    break;
                case 'nudge':
                    $seq = \local_chronifycompliance\notify\sequences\membership::get($e['extra']['key']);
                    $text = get_string('coursereport:tl:nudge', self::C, (object) ['name' => $seq ? $seq->get_name() : '',
                        'count' => $e['extra']['count']]);
                    $sub = get_string('coursereport:tl:nudgemoved', self::C, $e['extra']['moved']);
                    break;
                case 'health':
                    $text = get_string($e['extra']['to'] < $e['extra']['from'] ? 'coursereport:tl:healthdown'
                        : 'coursereport:tl:healthup', self::C, (object) $e['extra']);
                    break;
            }
            $today = $e['time'] >= usergetmidnight(time());
            $rows[] = [
                'when' => \core_text::strtoupper($today ? get_string('coursereport:tl:today', self::C, userdate(
                    $e['time'],
                    get_string('strftimetime', 'langconfig')
                )) : userdate($e['time'], get_string(
                    'learnerreport:tl:dateformat',
                    self::C
                ))),
                'kind' => \core_text::strtoupper($kind ?? get_string('coursereport:tl:kind:' . $e['type'], self::C)),
                'tone' => $e['tone'],
                'text' => $text,
                'sub' => $sub,
                'cancel' => $cancel ?? null,
                'link' => $link ?? null,
            ];
            $cancel = null;
            $link = null;
            $kind = null;
        }
        $periods = [];
        foreach (\local_chronifycompliance\course\timeline::PERIODS as $days) {
            $periods[] = ['label' => get_string('learnerreport:tl:period:' . $days, self::C), 'active' => $days === $this->period,
                'url' => self::url($id, self::TAB_TIMELINE, ['period' => $days] + $this->kind_params())->out(false)];
        }
        $filters = [];
        foreach (\local_chronifycompliance\course\timeline::KINDS as $kind) {
            $filters[] = ['value' => $kind, 'label' => get_string('coursereport:tl:filter:' . $kind, self::C),
                'checked' => in_array($kind, $this->kinds, true)];
        }
        return [
            'actionurl' => (new moodle_url('/local/chronifycompliance/course.php'))->out(false),
            'courseid' => $id,
            'period' => $this->period,
            'periods' => $periods,
            'filters' => $filters,
            'events' => $rows,
            'hasevents' => (bool) $rows,
        ];
    }

    /**
     * URL parameters for the chosen kinds, none when every kind is chosen.
     *
     * @return array
     */
    private function kind_params(): array {
        if (count($this->kinds) === count(\local_chronifycompliance\course\timeline::KINDS)) {
            return [];
        }
        $params = [];
        foreach ($this->kinds as $i => $kind) {
            $params['k[' . $i . ']'] = $kind;
        }
        return $params;
    }

    /**
     * Whether the person may send prepared messages from this course.
     *
     * @return bool
     */
    public function can_message(): bool {
        return \local_chronifycompliance\local\features::on('messages')
            && has_capability('local/chronifycompliance:sendcoursemessage', \context_course::instance($this->course->id));
    }

    /**
     * Prepare a reminder buttons of the Learners tab: for the chosen status, or overdue learners when all are shown.
     *
     * @param int[] $counts Status => learners.
     * @return array[] label, url, primary
     */
    private function learner_actions(array $counts): array {
        if (!$this->can_message()) {
            return [];
        }
        $kind = $this->status === '' ? \local_chronifycompliance\course\message::OVERDUE : $this->status;
        if (
            !in_array($kind, [\local_chronifycompliance\course\message::OVERDUE, \local_chronifycompliance\course\message::STUCK,
                \local_chronifycompliance\course\message::AT_RISK], true) || empty($counts[$kind])
        ) {
            return [];
        }
        $params = ['message' => $kind] + ($this->status === '' ? [] : ['f' => $this->status]);
        return [['label' => get_string('coursereport:msg:prepare:' . $kind, self::C, $counts[$kind]),
            'url' => self::url((int) $this->course->id, self::TAB_LEARNERS, $params)->out(false), 'primary' => true]];
    }

    /**
     * Prepare a note buttons of the Teachers tab: one per teacher with work waiting, and one to all of them.
     *
     * @param \stdClass[] $list From course\\teachers::all().
     * @param \stdClass[] $users Users by id.
     * @return array[] label, url
     */
    private function teacher_actions(array $list, array $users): array {
        if (!$this->can_message()) {
            return [];
        }
        $id = (int) $this->course->id;
        $out = [];
        foreach ($list as $t) {
            if ($t->waiting && isset($users[$t->userid])) {
                $out[] = ['label' => get_string('coursereport:msg:prepare:teacher', self::C, fullname($users[$t->userid])),
                    'url' => self::url($id, self::TAB_TEACHERS, ['message' => 'teacher', 'teacher' => $t->userid])->out(false)];
            }
        }
        if (count($out) > 1) {
            $out[] = ['label' => get_string('coursereport:msg:prepare:teachers', self::C),
                'url' => self::url($id, self::TAB_TEACHERS, ['message' => 'teacher'])->out(false)];
        }
        return $out;
    }

    /**
     * Change who gets it: the groups learners can get a prepared message in, and everyone in this one, ticked unless
     * left out.
     *
     * @param \stdClass[] $all Everyone in the group, from message::recipients().
     * @param int[] $skip Left out.
     * @return array
     */
    private function export_choose(array $all, array $skip): array {
        $groups = [];
        foreach (\local_chronifycompliance\course\message::LEARNER_KINDS as $kind) {
            $count = $kind === $this->message ? count($all)
                : count(\local_chronifycompliance\course\message::recipients($this->course, $kind));
            $groups[] = ['kind' => $kind, 'label' => get_string('coursereport:msg:group:' . $kind, self::C),
                'count' => $count, 'current' => $kind === $this->message];
        }
        $date = get_string('strftimedateshort', 'langconfig');
        $people = [];
        foreach ($all as $userid => $r) {
            $a = (object) ['progress' => (int) $r->progress, 'due' => $r->due ? userdate((int) $r->due, $date) : '',
                'stopped' => (string) ($r->stopped ?? '')];
            if ($this->message === \local_chronifycompliance\course\message::OVERDUE && $a->due !== '') {
                $line = get_string('coursereport:msg:who:due', self::C, $a);
            } else if ($this->message === \local_chronifycompliance\course\message::STUCK && $a->stopped !== '') {
                $line = get_string('coursereport:msg:who:stopped', self::C, $a);
            } else {
                $line = get_string('coursereport:msg:who:done', self::C, $a);
            }
            $people[] = ['id' => (int) $userid, 'name' => fullname($r->user), 'line' => $line,
                'search' => \core_text::strtolower(fullname($r->user) . ' ' . $r->user->email),
                'checked' => !in_array((int) $userid, $skip, true)];
        }
        \core_collator::asort_array_of_arrays_by_key($people, 'name');
        $chosen = count($all) - count($skip);
        return [
            'groups' => $groups,
            'people' => array_values($people),
            'total' => count($all),
            'chosen' => get_string('coursereport:msg:chosen', self::C, (object) ['chosen' => $chosen, 'total' => count($all)]),
            'use' => get_string('coursereport:msg:use', self::C, $chosen),
        ];
    }

    /**
     * The prepared message panel: who gets it, the text to edit, the copy to managers and how it is sent.
     *
     * @return array
     */
    public function export_message(): array {
        global $USER;
        $kind = $this->message;
        $all = \local_chronifycompliance\course\message::recipients($this->course, $kind, $this->teacherid);
        $skip = array_values(array_intersect(array_map('intval', $this->draft['skip'] ?? []), array_keys($all)));
        $recipients = array_diff_key($all, array_flip($skip));
        $count = count($recipients);
        $names = array_map(fn($r) => fullname($r->user), array_slice($recipients, 0, 2, true));
        $back = self::url((int) $this->course->id, $this->tab, array_filter(['f' => $this->status,
            'page' => $this->page ?: null]));
        $field = $kind === \local_chronifycompliance\course\message::TEACHER ? null
            : \local_chronifycompliance\course\message::manager_field();
        $waiting = array_sum(array_map(fn($r) => $r->waiting, $recipients));
        $learnerkind = $kind !== \local_chronifycompliance\course\message::TEACHER;
        if (!($learnerkind && !empty($this->draft['choose']))) {
            // The site's rich text editor on the message, without files.
            editors_get_preferred_editor(FORMAT_HTML)->use_editor('lcc-cr-msgtext', ['context' => \context_course::instance(
                $this->course->id
            ), 'maxfiles' => 0, 'noclean' => false, 'trusttext' => false, 'enable_filemanagement' => false,
                'autosave' => false]);
        }
        $when = null;
        $how = get_string('coursereport:msg:howtext', self::C, get_string('coursereport:tl:message', self::C, (object) [
            'what' => get_string('coursereport:tl:what:' . $kind, self::C), 'count' => $count]));
        if ($learnerkind && $count) {
            $hours = \local_chronifycompliance\local\activehours::usual_hours(array_keys($recipients));
            $known = count($hours);
            $now = time();
            $by = $hours ? max(array_map(fn($h) => \local_chronifycompliance\local\activehours::next_at($h, $now), $hours)) : 0;
            $when = [
                'known' => $known ? get_string('coursereport:msg:known', self::C, (object) ['known' => $known, 'count' => $count,
                    'rest' => $count - $known]) : get_string('coursereport:msg:knownnone', self::C),
                'usual' => $known > 0,
            ];
            if ($known) {
                $how = get_string('coursereport:msg:howusual', self::C, (object) ['now' => $count - $known, 'count' => $count,
                    'later' => $known, 'what' => get_string('coursereport:tl:what:' . $kind, self::C),
                    'by' => userdate($by, get_string('strftimedaydatetime', 'langconfig'))]);
            }
        }
        return [
            'when' => $when ? array_merge($when, ['usual' => $when['usual'] && ($this->draft['when'] ?? '') !== 'now']) : null,
            'placeholders' => $learnerkind ? get_string('coursereport:msg:placeholders', self::C) : '',
            'tokens' => array_map(fn($t) => ['token' => '{' . $t . '}',
                'label' => \local_chronifycompliance\notify\notification::token_label($t)], $learnerkind
                ? ['firstname', 'progress', 'due', 'stoppedat', 'timeleft', 'reasons', 'coursename', 'courselink']
                : ['firstname', 'waiting', 'coursename', 'gradinglink']),
            'sendusual' => get_string('coursereport:msg:sendusual', self::C, $count),
            'kind' => $kind,
            'toteachers' => $kind === \local_chronifycompliance\course\message::TEACHER,
            'courseid' => (int) $this->course->id,
            'tab' => $this->tab,
            'status' => $this->status,
            'teacherid' => $this->teacherid,
            'sesskey' => sesskey(),
            'actionurl' => (new moodle_url('/local/chronifycompliance/course.php'))->out(false),
            'title' => get_string('coursereport:msg:title:' . $kind, self::C, $kind === 'teacher' ? $waiting : $count),
            'intro' => get_string('coursereport:msg:intro:' . $kind, self::C, $count),
            'to' => $count > 2 ? get_string('coursereport:msg:tolistmore', self::C, (object) ['count' => $count,
                'names' => implode(', ', $names), 'more' => $count - 2]) : get_string(
                    'coursereport:msg:tolist',
                    self::C,
                    (object) ['count' => $count, 'names' => implode(', ', $names)]
                ),
            'changeurl' => $kind === 'teacher' ? self::url((int) $this->course->id, self::TAB_TEACHERS)->out(false) : null,
            'skip' => implode(',', $skip),
            'left' => $skip ? get_string('coursereport:msg:left', self::C, count($skip)) : '',
            'choose' => $learnerkind && !empty($this->draft['choose']) ? $this->export_choose($all, $skip) : null,
            'text' => $this->draft['text'] ?? \local_chronifycompliance\course\message::prepare(
                \local_chronifycompliance\course\message::default_text($this->course, $kind, $USER)
            ),
            'managerson' => !empty($this->draft['managers']),
            'managers' => $field ? get_string('coursereport:msg:managers', self::C, format_string($field->name)) : '',
            'hasrecipients' => $count > 0,
            'how' => $how,
            'send' => get_string($count === 1 ? 'coursereport:msg:send1' : 'coursereport:msg:send', self::C, $count),
            'cancelurl' => $back->out(false),
        ];
    }

    /**
     * The export choices: format, tabs for the PDF, signature block, and a preview of the first page.
     *
     * @param renderer_base $output
     * @return array
     */
    private function export_choices(renderer_base $output): array {
        $formats = [];
        foreach (\local_chronifycompliance\course\report_export::FORMATS as $i => $format) {
            $formats[] = ['value' => $format, 'checked' => $i === 0,
                'label' => get_string('coursereport:export:' . $format, self::C),
                'desc' => get_string('coursereport:export:' . $format . 'desc', self::C)];
        }
        $tabs = [];
        $default = \local_chronifycompliance\course\report_export::DEFAULT_TABS;
        foreach (self::visible_tabs() as $t) {
            $tabs[] = ['value' => $t, 'checked' => in_array($t, $default, true),
                'label' => get_string('coursereport:tab:' . $t, self::C)];
        }
        $exporter = new \local_chronifycompliance\course\report_export($this->course, $output);
        return [
            'actionurl' => (new moodle_url('/local/chronifycompliance/course.php'))->out(false),
            'sesskey' => sesskey(),
            'courseid' => (int) $this->course->id,
            'heading' => get_string('coursereport:export:heading', self::C, format_string($this->course->fullname)),
            'formats' => $formats,
            'tabs' => $tabs,
            'cancelurl' => self::url((int) $this->course->id, $this->tab)->out(false),
            'preview' => $exporter->html(array_values(array_intersect(self::visible_tabs(), $default)), false, true),
            'footer' => get_string('learnerreport:pdf:footer', self::C),
        ];
    }

    /** @var int Most courses listed by the course search. */
    public const MAX_MATCHES = 20;

    /**
     * Courses whose name, short name or ID number matches, with their category and learners.
     *
     * @param string $search
     * @param int $limit
     * @return array[] name, detail (category and learners), url
     */
    public static function matches(string $search, int $limit = self::MAX_MATCHES): array {
        global $DB;
        if ($search === '') {
            return [];
        }
        $like = '%' . $DB->sql_like_escape($search) . '%';
        $scope = \local_chronifycompliance\local\scope::for_user();
        if (!$scope->covers_courses()) {
            return [];
        }
        [$scopesql, $scopeparams] = $scope->course_sql('c.id');
        $courses = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.category, cc.name AS categoryname
               FROM {course} c
          LEFT JOIN {course_categories} cc ON cc.id = c.category
              WHERE c.id <> :site AND (" . $DB->sql_like('c.fullname', ':name', false) . " OR "
                . $DB->sql_like('c.shortname', ':short', false) . " OR c.idnumber = :idnumber) AND {$scopesql}
           ORDER BY c.fullname",
            ['site' => SITEID, 'name' => $like, 'short' => $like, 'idnumber' => $search] + $scopeparams,
            0,
            $limit
        );
        if (!$courses) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED);
        $learners = $DB->get_records_sql_menu(
            "SELECT courseid, COUNT(1) FROM {local_chronifycompliance_progress}
              WHERE pass = :pass AND courseid {$insql} GROUP BY courseid",
            $params + ['pass' => \local_chronifycompliance\data\dataset::get_complete_pass('progress')]
        );
        $out = [];
        foreach ($courses as $c) {
            $context = \context_course::instance($c->id);
            $out[] = [
                'name' => format_string($c->fullname, true, ['context' => $context]),
                'detail' => get_string('coursereport:find:detail', self::C, (object) [
                    'category' => $c->categoryname === null ? '' : format_string(
                        $c->categoryname,
                        true,
                        ['context' => \context_system::instance()]
                    ),
                    'learners' => (int) ($learners[$c->id] ?? 0)]),
                'url' => self::url((int) $c->id)->out(false),
            ];
        }
        return $out;
    }

    /**
     * Seconds as whole minutes, such as "38 min", or hours past an hour.
     *
     * @param int $seconds
     * @return string
     */
    public static function minutes(int $seconds): string {
        return \local_chronifycompliance\report\base_report::active_time($seconds);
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
                self::url($id, self::TAB_LEARNERS, ['f' => 'stuck'])->out(false), get_string('coursereport:next:seewho', self::C)];
        }
        if ($f['overdue']['count']) {
            $n = $f['overdue']['count'];
            $steps[] = ['critical', get_string(
                $n === 1 ? 'coursereport:next:overdue1' : 'coursereport:next:overdue',
                self::C,
                $n
            ), get_string('coursereport:next:overduewhy', self::C, designed_report::short_date($f['overdue']['due'])),
                $this->can_message() ? self::url($id, self::TAB_LEARNERS, ['f' => 'overdue', 'message' => 'overdue'])->out(false)
                    : self::url($id, self::TAB_LEARNERS, ['f' => 'overdue'])->out(false),
                get_string($this->can_message() ? 'coursereport:msg:prepare:reminder' : 'coursereport:next:seewho', self::C)];
        }
        $g = $f['grading'];
        if ($g['waiting']) {
            $teachers = self::teachers($this->course);
            $why = $g['name'] . ($teachers ? '. ' . get_string('coursereport:next:gradingwho', self::C, implode(
                ', ',
                array_slice($teachers, 0, 2)
            )) : '');
            $steps[] = [$g['week'] ? 'warning' : 'info', get_string('coursereport:next:grading', self::C, (object) [
                'count' => $g['waiting'], 'days' => $g['oldestdays']]), $why, self::url(
                    $id,
                    self::TAB_TEACHERS,
                    $this->can_message() ? ['message' => 'teacher'] : []
                )->out(false),
                get_string($this->can_message() ? 'coursereport:msg:prepare:noteteacher' : 'coursereport:next:seework', self::C)];
        }
        $q = $f['question'];
        if ($q) {
            // Opens the question analysis.
            $steps[] = ['warning', get_string('coursereport:next:question', self::C, (object) ['name' => $q->name,
                'quiz' => (string) $q->quiz, 'percent' => $q->wrongpercent]), get_string($q->discrim !== null
                && (int) $q->discrim < 0 ? 'coursereport:next:questionstrong' : 'coursereport:next:questionwhy', self::C),
                self::url($id, self::TAB_ASSESSMENT)->out(false) . '#lcc-cr-questions', get_string(
                    'coursereport:next:review',
                    self::C
                )];
        }
        $atrisk = $this->at_risk();
        if ($atrisk['count']) {
            $steps[] = ['warning', get_string(
                $atrisk['count'] === 1 ? 'coursereport:next:atrisk1' : 'coursereport:next:atrisk',
                self::C,
                $atrisk['count']
            ), $atrisk['why'], self::url($id, self::TAB_LEARNERS, ['f' => 'atrisk'])->out(false),
                get_string('coursereport:next:seewho', self::C)];
        }
        $hint = \local_chronifycompliance\report\whatworks::hint($id);
        if ($hint) {
            $steps[] = ['idea', get_string('report:whatworks:p:' . $hint['pattern'] . ':hint', self::C, $hint['diff']),
                get_string('coursereport:next:hintwhy', self::C, $hint['courses']),
                (new moodle_url('/local/chronifycompliance/reports.php', ['report' => 'whatworks']))->out(false),
                get_string('coursereport:next:seewhatworks', self::C)];
        }
        $out = [];
        foreach ($steps as $i => [$severity, $text, $why, $url, $action]) {
            $out[] = ['n' => $i + 1, 'severity' => $severity, 'severitylabel' => $severity === 'idea'
                ? get_string('coursereport:next:idea', self::C) : get_string('severity:' . $severity, self::C),
                'text' => $text, 'why' => $why, 'url' => $url, 'action' => $action, 'primary' => $i === 0];
        }
        return $out;
    }

    /**
     * Learners at risk in the course, with their most common reasons.
     *
     * @return array ['count' => int, 'why' => string]
     */
    public function at_risk(): array {
        $high = array_filter(
            (new \local_chronifycompliance\course\learners($this->course))->all(),
            fn($l) => $l->band === \local_chronifycompliance\report\risk_score::HIGH
        );
        $tally = [];
        foreach ($high as $l) {
            foreach ($l->reasons as $reason) {
                $tally[$reason] = ($tally[$reason] ?? 0) + 1;
            }
        }
        arsort($tally);
        $parts = [];
        foreach (array_slice($tally, 0, 3, true) as $reason => $n) {
            $parts[] = get_string('coursereport:next:atriskreason', self::C, (object) [
                'reason' => get_string('risk:short:' . $reason, self::C), 'count' => $n]);
        }
        return ['count' => count($high), 'why' => $parts ? get_string(
            'coursereport:next:atriskwhy',
            self::C,
            implode(', ', $parts)
        ) : ''];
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
        $run = $f['lastrun'];
        $compare = null;
        if ($run) {
            $diff = (int) round($run['then'] - end($f['values']));
            $a = (object) ['run' => self::run_name($run, true), 'end' => $run['end'],
                'diff' => $diff === 0 ? get_string('coursereport:forecast:level', self::C) : get_string(
                    abs($diff) === 1 ? ($diff > 0 ? 'coursereport:forecast:ahead1' : 'coursereport:forecast:behind1')
                        : ($diff > 0 ? 'coursereport:forecast:ahead' : 'coursereport:forecast:behind'),
                    self::C,
                    abs($diff)
                )];
            $note .= ' ' . get_string(
                $run['end'] === null ? 'coursereport:forecast:then' : 'coursereport:forecast:thenended',
                self::C,
                $a
            );
            $compare = [$run['values'], get_string('coursereport:forecast:thisrun', self::C),
                $run['kind'] === lastrun::TERM ? get_string('coursereport:forecast:sameweeks', self::C, $run['name'])
                    : get_string('coursereport:forecast:sameweeksyear', self::C)];
        }
        return [
            'title' => get_string('coursereport:forecast', self::C),
            'sub' => $f['due'] ? get_string('coursereport:forecast:sub', self::C, userdate($f['due'], $date))
                : get_string('coursereport:forecast:subnodue', self::C),
            'chart' => design::line($f['values'], $labels, 150, $compare),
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
        $run = $this->facts()['forecast']['lastrun'];
        $behind = ($c['category'] ?? $c['site'] ?? 0) > $c['percent'];
        $rows = [[get_string('coursereport:compare:completion', self::C), $c['percent'], $c['percent'] . '%',
            $behind ? 'warn' : 'accent']];
        if ($c['category'] !== null) {
            $rows[] = [get_string('coursereport:compare:category', self::C), $c['category'], $c['category'] . '%', 'pale'];
        }
        if ($run && $run['end'] !== null) {
            // The last run takes the site's place: the course against itself says more.
            $rows[] = [get_string('coursereport:compare:lastrun', self::C, self::run_name($run, false)), $run['end'],
                $run['end'] . '%', 'pale'];
        } else if ($c['site'] !== null) {
            $rows[] = [get_string('coursereport:compare:site', self::C), $c['site'], $c['site'] . '%', 'pale'];
        }
        $category = \core_course_category::get((int) $this->course->category, IGNORE_MISSING, true);
        $peer = $c['category'] ?? $c['site'];
        if ($run) {
            $then = (int) round($run['then']);
            $percent = (int) $c['percent'];
            $note = get_string(
                $percent < $then ? 'coursereport:compare:slower' : ($percent > $then
                ? 'coursereport:compare:faster' : 'coursereport:compare:same'),
                self::C,
                (object) ['percent' => $percent, 'then' => $then]
            );
        } else {
            $note = $peer === null ? get_string('coursereport:compare:none', self::C) : get_string(
                $behind ? 'coursereport:compare:behind' : 'coursereport:compare:ahead',
                self::C,
                (object) ['percent' => $c['percent'], 'peer' => $peer]
            );
        }
        return [
            'title' => get_string('coursereport:compare', self::C),
            'sub' => get_string('coursereport:compare:sub', self::C, (object) ['category' => $category
                ? $category->get_formatted_name() : '', 'count' => $c['peers']]),
            'chart' => design::hbars($rows, 130),
            'note' => $note,
        ];
    }

    /**
     * The name of the last run: Last year's run, or the term's name.
     *
     * @param array $run From lastrun::for_course().
     * @param bool $sentence Whether it starts a sentence (Last year's run) or labels a row (the year).
     * @return string
     */
    private static function run_name(array $run, bool $sentence): string {
        if ($run['kind'] === lastrun::TERM) {
            return $run['name'];
        }
        return $sentence ? get_string('coursereport:forecast:lastyear', self::C) : $run['name'];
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
