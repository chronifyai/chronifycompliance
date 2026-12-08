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

use local_chronifycompliance\check\scorm_check;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\data\datasets\usertime;
use local_chronifycompliance\learner\time_data;
use local_chronifycompliance\learner\verdict;
use local_chronifycompliance\local\page;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\report\base_report;
use moodle_url;
use renderer_base;

/**
 * Learner completion diagnostic.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_report implements \core\output\named_templatable, \renderable {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass|null Selected learner. */
    private ?\stdClass $user;
    /** @var array|null See explainer::explain(). */
    private ?array $explanation;
    /** @var \stdClass[] Users matching the search. */
    private array $matches;
    /** @var string Search text. */
    private string $search;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param \stdClass|null $user Selected learner, or null.
     * @param array|null $explanation See explainer::explain().
     * @param array $matches Users matching the search.
     * @param string $search
     */
    public function __construct(\stdClass $course, ?\stdClass $user, ?array $explanation, array $matches, string $search) {
        $this->course = $course;
        $this->user = $user;
        $this->explanation = $explanation;
        $this->matches = $matches;
        $this->search = $search;
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/learner_report';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_chronifycompliance';
        $criteria = [];
        foreach ($this->explanation['criteria'] ?? [] as $criterion) {
            $activity = $criterion['activity'];
            if ($activity) {
                $activity['statelabel'] = get_string('learner:state:' . (int) $activity['state'], $component);
                $activity['hasrules'] = (bool) $activity['rules'];
                if ($activity['scorm']) {
                    $values = [];
                    foreach ($activity['scorm']['values'] as $element => $value) {
                        $values[] = ['element' => $element, 'value' => $value];
                    }
                    $activity['scorm']['values'] = $values;
                    $activity['scorm']['hasvalues'] = (bool) $values;
                    $activity['scorm']['required'] = scorm_check::format_value(
                        'completionstatusrequired',
                        $activity['scorm']['requiredstatus']
                    );
                }
            }
            $state = $criterion['met'] ? 'met' : ($criterion['blocking'] ? 'blocks' : 'notmet');
            $criteria[] = ['activity' => $activity, 'timemet' => $criterion['timemet'] ? userdate($criterion['timemet']) : null,
                'state' => $state, 'statelabel' => get_string('learner:' . $state, $component),
                'ismet' => $state === 'met', 'isblocking' => $state === 'blocks'] + $criterion;
        }
        $data = [
            'courseid' => (int) $this->course->id,
            'fromcourse' => page::from_course(),
            'actionurl' => (new moodle_url('/local/chronifycompliance/learner.php'))->out(false),
            'search' => $this->search,
            'matches' => array_map(fn($u) => ['id' => (int) $u->id, 'fullname' => fullname($u),
                'identity' => $u->identity ?? '',
                'url' => page::keep_origin(new moodle_url(
                    '/local/chronifycompliance/learner.php',
                    ['courseid' => $this->course->id, 'userid' => $u->id]
                ))->out(false)], $this->matches),
            'hasmatches' => (bool) $this->matches,
            'searched' => $this->search !== '',
            'user' => $this->user ? ['id' => (int) $this->user->id, 'fullname' => fullname($this->user)] : null,
            'fullreporturl' => $this->user && \local_chronifycompliance\local\scope::for_user()->allows_user((int) $this->user->id)
                ? learner_person::url((int) $this->user->id)->out(false) : null,
            'explanation' => $this->explanation ? [
                'enabled' => $this->explanation['enabled'],
                'enrolled' => $this->explanation['enrolled'],
                'completed' => $this->explanation['completed'],
                'timecompleted' => $this->explanation['timecompleted'] ? userdate($this->explanation['timecompleted']) : null,
                'pendingaggregation' => $this->explanation['pendingaggregation'],
                'blocking' => $this->explanation['blocking'],
                'aggregation' => get_string($this->explanation['overallaggregation'] === COMPLETION_AGGREGATION_ANY
                    ? 'learner:aggregation:any' : 'learner:aggregation:all', $component),
                'criteria' => $criteria,
                'hascriteria' => (bool) $criteria,
            ] : null,
        ];
        if ($this->explanation && $this->user) {
            $data['explanation']['status'] = verdict::status_text($this->explanation);
            $data['verdict'] = $this->export_verdict();
            $data['time'] = timetrack::enabled() ? $this->export_time($data['explanation']['criteria']) : null;
        }
        return $data;
    }

    /**
     * Time: the numbers, the time in each activity condition, time per activity and the person's courses.
     *
     * @param array $criteria Exported criteria; each activity condition gets its time.
     * @return array
     */
    private function export_time(array &$criteria): array {
        $component = 'local_chronifycompliance';
        $userid = (int) $this->user->id;
        $courseid = (int) $this->course->id;
        $course = time_data::course($userid, $courseid);
        $days = time_data::active_days($userid, $courseid);
        $visits = time_data::visits($userid);
        $site = time_data::site($userid);
        $modinfo = get_fast_modinfo($this->course);
        $activities = time_data::activities($userid, $courseid);
        $bycm = [];
        foreach ($activities as $a) {
            $bycm[$a->cmid] = $a;
        }
        foreach ($criteria as $i => $criterion) {
            $cmid = (int) ($criterion['cmid'] ?? 0);
            $criteria[$i]['timetext'] = $cmid && isset($bycm[$cmid]) ? base_report::active_time($bycm[$cmid]->seconds) : '';
        }
        $rows = [];
        foreach ($activities as $a) {
            $cm = $a->cmid ? ($modinfo->get_cms()[$a->cmid] ?? null) : null;
            if ($a->cmid && !$cm) {
                continue;
            }
            $rows[] = [
                'name' => $cm ? $cm->get_formatted_name() : get_string('learner:time:coursepages', $component),
                'url' => $cm && $cm->url ? $cm->url->out(false) : null,
                'type' => $cm ? get_string('modulename', $cm->modname) : '',
                'time' => base_report::active_time($a->seconds),
                'usual' => $a->usual === null ? '' : base_report::active_time($a->usual),
                'days' => $a->days,
                'last' => time_data::day_date($a->last),
            ];
        }
        $start = timetrack::start_day();
        return [
            'note' => $start ? get_string('learner:time:note', $component, time_data::day_date($start))
                : get_string('learner:time:noteestimate', $component),
            'numbers' => [
                ['label' => get_string('learner:time:incourse', $component),
                    'value' => base_report::active_time($course->seconds ?? 0, $course->est),
                    'pacetag' => time_data::pace_tag($course->pace),
                    'sub' => $course->completers >= usertime::MIN_COMPLETERS && $course->usual
                        ? get_string('learner:time:usual', $component, (object) ['time' => base_report::active_time($course->usual),
                            'count' => $course->completers]) : get_string('learner:time:nousual', $component)],
                ['label' => get_string('learner:time:activedays', $component), 'value' => $days->days, 'pacetag' => '',
                    'sub' => $days->last ? get_string('learner:time:lastday', $component, time_data::day_date($days->last)) : ''],
                ['label' => get_string('learner:time:medianvisit', $component),
                    'value' => base_report::active_time($visits->median), 'pacetag' => '',
                    'sub' => get_string('learner:time:visits', $component, $visits->count)],
                ['label' => get_string('learner:time:site', $component),
                    'value' => base_report::active_time($site->seconds ?? 0, $site->est), 'pacetag' => '',
                    'sub' => get_string('learner:time:courses', $component, $site->courses)],
            ],
            'activities' => $rows,
            'hasactivities' => (bool) $rows,
            'courses' => $this->export_courses(),
        ];
    }

    /**
     * The person's courses with progress, time and state; this course first.
     *
     * @return array
     */
    private function export_courses(): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $userid = (int) $this->user->id;
        $times = time_data::courses($userid);
        $rows = $DB->get_records_sql(
            "SELECT p.courseid, p.progress, p.timecompleted, c.fullname
               FROM {" . progress::TABLE . "} p
               JOIN {course} c ON c.id = p.courseid
              WHERE p.pass = :pass AND p.userid = :userid
           ORDER BY c.fullname",
            ['pass' => dataset::get_complete_pass('progress'), 'userid' => $userid]
        );
        $out = [];
        foreach ($rows as $row) {
            $courseid = (int) $row->courseid;
            $time = $times[$courseid] ?? null;
            $current = $courseid === (int) $this->course->id;
            $out[] = [
                'name' => format_string($row->fullname, true, ['context' => \context_course::instance($courseid, IGNORE_MISSING)
                    ?: \context_system::instance()]),
                'url' => $current ? null : page::keep_origin(new moodle_url(
                    '/local/chronifycompliance/learner.php',
                    ['courseid' => $courseid, 'userid' => $userid]
                ))->out(false),
                'current' => $current,
                'progress' => (int) round((float) $row->progress) . '%',
                'time' => $time && $time->seconds !== null ? base_report::active_time($time->seconds, $time->est) : '',
                'pacetag' => $time ? time_data::pace_tag($time->pace) : '',
                'state' => $current ? get_string('learner:time:thiscourse', $component)
                    : ((int) $row->timecompleted ? get_string(
                        'learner:time:completedon',
                        $component,
                        userdate((int) $row->timecompleted, get_string('strftimedateshort', 'langconfig'))
                    )
                        : get_string('learner:time:inprogress', $component)),
            ];
        }
        usort($out, fn($a, $b) => (int) $b['current'] <=> (int) $a['current']);
        return $out;
    }

    /**
     * Verdict line, its action and the summary to copy.
     *
     * @return array
     */
    private function export_verdict(): array {
        $context = \context_course::instance($this->course->id);
        $verdict = verdict::decide((int) $this->course->id, $this->explanation);
        $data = [
            'kind' => $verdict['kind'],
            'issetup' => $verdict['kind'] === verdict::SETUP,
            'islearner' => $verdict['kind'] === verdict::LEARNER,
            'text' => verdict::verdict_text($verdict),
            'fixid' => null,
            'reporturl' => null,
            'summary' => verdict::summary($this->course, $this->user, $this->explanation, $verdict),
        ];
        if ($verdict['finding']) {
            $card = finding_exporter::export($verdict['finding'], get_fast_modinfo($this->course), [
                'canfix' => has_capability('local/chronifycompliance:applyfix', $context),
                'canignore' => false,
            ]);
            $data['fixid'] = $card['mainfix'] ? $card['id'] : null;
        }
        if ($data['issetup'] && !$data['fixid'] && has_capability('local/chronifycompliance:viewcoursereport', $context)) {
            $data['reporturl'] = page::keep_origin(
                new moodle_url('/local/chronifycompliance/course.php', ['id' => $this->course->id])
            )->out(false);
        }
        return $data;
    }
}
