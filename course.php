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

/**
 * Course report: the summary of one course, and its problems from the checks.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\links\link_scan;
use local_chronifycompliance\local\audit_store;
use local_chronifycompliance\task\check_course;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$courseid = optional_param('id', 0, PARAM_INT);
if (!$courseid) {
    // Find a course: suggestions as you type, or the matches of a search.
    require_login(null, false);
    $search = trim(optional_param('q', '', PARAM_NOTAGS));
    $findurl = new moodle_url('/local/chronifycompliance/course.php');
    \local_chronifycompliance\local\page::setup_site(
        $findurl,
        get_string('coursereport:title', 'local_chronifycompliance'),
        \local_chronifycompliance\local\page::SCOPED
    );
    \local_chronifycompliance\local\features::require('coursereports');
    if (optional_param('suggest', 0, PARAM_BOOL)) {
        require_sesskey();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(\local_chronifycompliance\output\course_view::matches($search, 8));
        die();
    }
    $matches = $search !== '' ? \local_chronifycompliance\output\course_view::matches($search) : [];
    if (count($matches) === 1) {
        redirect($matches[0]['url']);
    }
    echo $OUTPUT->header();
    echo \local_chronifycompliance\local\page::open('reports', true, 'coursereport');
    echo $OUTPUT->render_from_template('local_chronifycompliance/course_find', [
        'catalogurl' => (new moodle_url('/local/chronifycompliance/reports.php'))->out(false),
        'searchaction' => $findurl->out(false),
        'search' => $search,
        'matches' => $matches,
        'hasmatches' => (bool) $matches,
        'searched' => $search !== '',
    ]);
    echo \local_chronifycompliance\local\page::close();
    echo $OUTPUT->footer();
    die();
}
$action = optional_param('action', '', PARAM_ALPHA);
$tab = optional_param('tab', 'summary', PARAM_ALPHA);

if ($courseid === (int) SITEID) {
    // The front page is not a course; send people to the site dashboard instead of checking it.
    redirect(new moodle_url('/local/chronifycompliance/index.php'));
}
$course = get_course($courseid);
require_login(null, false);
$context = context_course::instance($course->id);
// Teachers by the course, program managers by its category.
if (!has_capability('local/chronifycompliance:viewcategoryreport', $context)) {
    require_capability('local/chronifycompliance:viewcoursereport', $context);
}

$url = \local_chronifycompliance\local\page::keep_origin(
    new moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id])
);
// The page belongs to the plugin, not the course: it keeps the plugin's frame in every theme.
$PAGE->set_context(context_system::instance());
\local_chronifycompliance\local\page::setup_course(
    $url,
    get_string('report:title', 'local_chronifycompliance') . ': ' . format_string($course->shortname)
);
\local_chronifycompliance\local\features::require('coursereports');
$PAGE->set_heading(format_string($course->fullname));

// Every action only queues work: the check runs in a background task and the page waits for it.
if ($action === 'recheck' || $action === 'analyzescorm') {
    require_sesskey();
    $cmid = 0;
    if ($action === 'analyzescorm') {
        $cm = get_fast_modinfo($course)->get_cm(required_param('cmid', PARAM_INT));
        if ($cm->modname !== 'scorm') {
            throw new moodle_exception('invalidcoursemodule');
        }
        $cmid = (int) $cm->id;
    }
    check_course::request((int) $course->id, $cmid);
    \local_chronifycompliance\event\course_check_requested::create(['context' => $context])->trigger();
    redirect(
        new moodle_url($url, ['tab' => $tab]),
        get_string('report:checkqueued', 'local_chronifycompliance'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

if ($action === 'recertreset' || $action === 'recertcsv') {
    require_sesskey();
    require_capability('local/chronifycompliance:applyfix', $context);
    $trainingurl = new moodle_url($url, ['tab' => 'training']);
    if ($action === 'recertcsv') {
        require_once($CFG->libdir . '/csvlib.class.php');
        $records = \local_chronifycompliance\recert\history::for_course((int) $course->id);
        $ids = [];
        foreach ($records as $record) {
            $ids[] = (int) $record->userid;
            $ids[] = (int) $record->resetby;
        }
        $names = \local_chronifycompliance\output\course_view::users($ids);
        $csv = new csv_export_writer();
        $csv->set_filename('past-completions-' . $course->shortname);
        $csv->add_data([get_string('coursereport:tr:col:learner', 'local_chronifycompliance'),
            get_string('renewals:col:completed', 'local_chronifycompliance'),
            get_string('coursereport:tr:col:grade', 'local_chronifycompliance'),
            get_string('coursereport:tr:col:certificate', 'local_chronifycompliance'),
            get_string('renewals:col:resetdate', 'local_chronifycompliance'),
            get_string('coursereport:tr:col:how', 'local_chronifycompliance')]);
        foreach ($records as $record) {
            $cells = \local_chronifycompliance\output\course_view::past_cells($record, $names);
            $csv->add_data([$names[(int) $record->userid] ?? '', $cells['completed'], $cells['grade'], $cells['certificate'],
                $cells['reset'], $cells['how']]);
        }
        $csv->download_file();
        die();
    }
    // The chosen learners, or everyone ready with Choose all; only people ready to take it again are reset.
    $ready = array_map(
        fn($r) => (int) $r->userid,
        \local_chronifycompliance\recert\ready::people((int) $course->id, time())
    );
    if (optional_param('all', 0, PARAM_BOOL)) {
        $userids = $ready;
    } else {
        $chosen = optional_param_array('users', [], PARAM_INT) ?: explode(',', optional_param('userids', '', PARAM_SEQUENCE));
        $userids = array_values(array_intersect($ready, array_map('intval', $chosen)));
    }
    if (!$userids) {
        redirect(
            $trainingurl,
            get_string('coursereport:tr:nonechosen', 'local_chronifycompliance'),
            null,
            \core\output\notification::NOTIFY_WARNING
        );
    }
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        // Preview: how many, what is reset and what is kept, then confirm.
        $continue = new moodle_url($url, ['action' => 'recertreset', 'confirm' => 1, 'userids' => implode(',', $userids),
            'sesskey' => sesskey()]);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string(
                count($userids) === 1 ? 'coursereport:tr:confirm:one' : 'coursereport:tr:confirm',
                'local_chronifycompliance',
                (object) ['count' => count($userids), 'course' => format_string($course->fullname),
                'activities' => count(\local_chronifycompliance\fix\completion_reset::criteria_cmids((int) $course->id))]
            ),
            new single_button(
                $continue,
                get_string(
                    count($userids) === 1 ? 'coursereport:tr:resetnow:one' : 'coursereport:tr:resetnow',
                    'local_chronifycompliance',
                    count($userids)
                ),
                'post',
                single_button::BUTTON_PRIMARY
            ),
            $trainingurl
        );
        echo $OUTPUT->footer();
        die();
    }
    $done = 0;
    foreach ($userids as $userid) {
        if (
            \local_chronifycompliance\fix\fixer::reset_completion(
                (int) $course->id,
                $userid,
                \local_chronifycompliance\recert\history::NOW,
                (int) $USER->id
            )
        ) {
            $done++;
        }
    }
    \local_chronifycompliance\data\refresher::request('certifications');
    redirect(
        $trainingurl,
        get_string('coursereport:tr:resetdone', 'local_chronifycompliance', $done),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($action === 'dismissrisk' || $action === 'undismissrisk') {
    require_sesskey();
    $learner = required_param('learner', PARAM_INT);
    if (!\local_chronifycompliance\local\scope::for_user()->allows_user($learner)) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('risk:why:dismiss', 'local_chronifycompliance'));
    }
    $whyurl = new moodle_url($url, array_filter(['tab' => 'learners', 'why' => $learner,
        'f' => optional_param('f', '', PARAM_ALPHA)]));
    if ($action === 'dismissrisk') {
        $row = \local_chronifycompliance\course\risk_explain::row((int) $course->id, $learner);
        $reasons = $row ? array_values(array_filter(explode(',', (string) $row->reasons))) : [];
        if ($reasons) {
            \local_chronifycompliance\fix\fixer::dismiss_label(
                \local_chronifycompliance\fix\label_dismiss::KIND_RISK,
                (int) $course->id,
                $learner,
                0,
                $reasons,
                optional_param('note', '', PARAM_TEXT),
                (int) $USER->id
            );
        }
        redirect(
            $whyurl,
            get_string('risk:why:dismissed', 'local_chronifycompliance'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $fixlogid = required_param('fixlogid', PARAM_INT);
    $log = \local_chronifycompliance\fix\fix_log::get($fixlogid);
    if ($log->checkid !== \local_chronifycompliance\fix\label_dismiss::CHECKID || (int) $log->courseid !== (int) $course->id) {
        throw new moodle_exception('invalidparameter');
    }
    \local_chronifycompliance\fix\fixer::undo($fixlogid, (int) $USER->id);
    redirect(
        $whyurl,
        get_string('risk:why:shownagain', 'local_chronifycompliance'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($tab === 'content' && optional_param('csv', 0, PARAM_BOOL)) {
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer();
    $csv->set_filename('content-findings-' . $course->shortname);
    foreach (\local_chronifycompliance\content\view::csv($course) as $row) {
        $csv->add_data($row);
    }
    $csv->download_file();
}

if ($action === 'dismisscontent') {
    require_sesskey();
    $key = required_param('key', PARAM_INT);
    $reasons = array_slice(explode(',', required_param('reasons', PARAM_TEXT)), 0, 2);
    \local_chronifycompliance\fix\fixer::dismiss_label(
        \local_chronifycompliance\fix\label_dismiss::KIND_CONTENT,
        (int) $course->id,
        0,
        $key,
        $reasons,
        '',
        (int) $USER->id
    );
    redirect(
        new moodle_url($url, array_filter(['tab' => 'content', 'f' => optional_param('f', '', PARAM_ALPHA)])),
        get_string('content:dismissed', 'local_chronifycompliance'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($action === 'undismisscontent') {
    require_sesskey();
    $fixlogid = required_param('fixlogid', PARAM_INT);
    $log = \local_chronifycompliance\fix\fix_log::get($fixlogid);
    if ($log->checkid !== \local_chronifycompliance\fix\label_dismiss::CHECKID || (int) $log->courseid !== (int) $course->id) {
        throw new moodle_exception('invalidparameter');
    }
    \local_chronifycompliance\fix\fixer::undo($fixlogid, (int) $USER->id);
    redirect(
        new moodle_url($url, ['tab' => 'content', 'f' => 'dismissed']),
        get_string('content:shownagain', 'local_chronifycompliance'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($action === 'checklinks') {
    require_sesskey();
    require_capability('local/chronifycompliance:checklinks', $context);
    if (!link_scan::is_enabled()) {
        throw new moodle_exception('links:disabled', 'local_chronifycompliance', $url);
    }
    $queued = link_scan::queue((int) $course->id, (int) $USER->id);
    redirect(
        new moodle_url($url, ['tab' => 'links']),
        get_string($queued ? 'links:queued' : 'links:alreadyqueued', 'local_chronifycompliance'),
        null,
        $queued ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_INFO
    );
}

// Change who gets it (from the message panel) and the choice made (from the chooser): the draft travels in the form, so
// the text keeps its changes, and the page is drawn again with the panel open.
$draft = null;
$draftkind = '';
if ($action === 'choosewho' || $action === 'chosen') {
    require_sesskey();
    require_capability('local/chronifycompliance:sendcoursemessage', $context);
    \local_chronifycompliance\local\features::require('messages');
    $draftkind = required_param('kind', PARAM_ALPHA);
    $group = optional_param('group', '', PARAM_ALPHA);
    $skip = array_filter(array_map('intval', explode(',', optional_param('skip', '', PARAM_SEQUENCE))));
    $drafttext = optional_param('text', null, PARAM_RAW);
    $draft = ['text' => $drafttext === null ? null : \local_chronifycompliance\course\message::prepare($drafttext),
        'managers' => optional_param('managers', 0, PARAM_BOOL),
        'when' => optional_param('when', '', PARAM_ALPHA), 'choose' => $action === 'choosewho', 'skip' => $skip];
    if ($group !== '' && $group !== $draftkind && in_array($group, \local_chronifycompliance\course\message::LEARNER_KINDS, true)) {
        // Another group: its own message and everyone in it.
        $draftkind = $group;
        $draft = ['text' => null, 'managers' => $draft['managers'], 'when' => '', 'choose' => true, 'skip' => []];
    } else if ($action === 'chosen' && !optional_param('back', 0, PARAM_BOOL)) {
        // Everyone in the group not ticked is left out.
        $keep = array_map('intval', optional_param_array('keep', [], PARAM_INT));
        $all = array_keys(\local_chronifycompliance\course\message::recipients($course, $draftkind));
        $draft['skip'] = array_values(array_diff($all, $keep));
    }
}

if ($action === 'sendmessage') {
    require_sesskey();
    require_capability('local/chronifycompliance:sendcoursemessage', $context);
    \local_chronifycompliance\local\features::require('messages');
    $kind = required_param('kind', PARAM_ALPHA);
    if (!in_array($kind, \local_chronifycompliance\course\message::KINDS, true)) {
        throw new moodle_exception('invalidparameter');
    }
    $result = \local_chronifycompliance\course\message::send(
        $course,
        $USER,
        $kind,
        \local_chronifycompliance\course\message::prepare(required_param('text', PARAM_RAW)),
        optional_param('managers', 0, PARAM_BOOL),
        optional_param('teacher', 0, PARAM_INT),
        optional_param('when', 'now', PARAM_ALPHA) === 'usual',
        null,
        array_filter(array_map('intval', explode(',', optional_param('skip', '', PARAM_SEQUENCE))))
    );
    $back = \local_chronifycompliance\output\course_view::url(
        (int) $course->id,
        optional_param('return', 'summary', PARAM_ALPHA),
        array_filter(['f' => optional_param('f', '', PARAM_ALPHA)])
    );
    if ($result['later']) {
        $done = get_string('coursereport:msg:sentlater', 'local_chronifycompliance', (object) ['now' => $result['now'],
            'later' => $result['later'], 'by' => userdate($result['by'], get_string('strftimedaydatetime', 'langconfig'))]);
    } else {
        $done = get_string(
            $result['queued'] ? 'coursereport:msg:queued' : 'coursereport:msg:sent',
            'local_chronifycompliance',
            $result['count']
        );
    }
    redirect($back, $done, null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'suggestreset') {
    require_sesskey();
    require_capability('local/chronifycompliance:applyfix', $context);
    $learner = required_param('learner', PARAM_INT);
    $kind = required_param('kind', PARAM_ALPHA);
    $back = new moodle_url($url, ['tab' => 'training']);
    $s = \local_chronifycompliance\course\suggest::find((int) $course->id, $learner, $kind);
    if (!$s) {
        redirect($back, get_string('suggest:gone', 'local_chronifycompliance'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $user = $DB->get_record('user', ['id' => $learner], '*', MUST_EXIST);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        $words = \local_chronifycompliance\course\suggest::words($s, $user);
        $PAGE->set_title(get_string('suggest:preview', 'local_chronifycompliance'));
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            $words['what'] . '. ' . $words['preview'],
            new moodle_url($url, ['action' => 'suggestreset', 'learner' => $learner, 'kind' => $kind, 'confirm' => 1,
                'sesskey' => sesskey()]),
            $back
        );
        echo $OUTPUT->footer();
        die();
    }
    $fixlogid = \local_chronifycompliance\course\suggest::apply($s, (int) $USER->id);
    redirect(
        $back,
        get_string($fixlogid ? 'suggest:done' : 'suggest:gone', 'local_chronifycompliance', fullname($user)),
        null,
        $fixlogid ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
    );
}

if ($action === 'seqcourse') {
    require_sesskey();
    $s = \local_chronifycompliance\notify\sequences\membership::get(required_param('key', PARAM_ALPHA));
    if (!$s || !\local_chronifycompliance\notify\sequences\course_block::can_switch($context)) {
        throw new required_capability_exception($context, 'moodle/course:update', 'nopermissions', '');
    }
    $on = !\local_chronifycompliance\notify\sequences\membership::course_on($s, (int) $course->id);
    \local_chronifycompliance\notify\sequences\membership::set_course($s, (int) $course->id, $on);
    redirect(new moodle_url($url, ['tab' => 'training']), get_string(
        $on ? 'seq:course:turnedon' : 'seq:course:turnedoff',
        'local_chronifycompliance',
        $s->get_name()
    ), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'cancelmessage') {
    require_sesskey();
    require_capability('local/chronifycompliance:sendcoursemessage', $context);
    \local_chronifycompliance\local\features::require('messages');
    $cancelled = \local_chronifycompliance\course\message::cancel(required_param('log', PARAM_INT), (int) $course->id);
    redirect(
        new moodle_url($url, ['tab' => 'timeline']),
        get_string('coursereport:msg:cancelled', 'local_chronifycompliance', $cancelled),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if (optional_param('export', 0, PARAM_BOOL) && optional_param('download', 0, PARAM_BOOL)) {
    require_sesskey();
    $format = optional_param('format', \local_chronifycompliance\course\report_export::PDF, PARAM_ALPHA);
    if (!in_array($format, \local_chronifycompliance\course\report_export::FORMATS, true)) {
        throw new moodle_exception('invalidparameter');
    }
    $tabs = array_values(array_intersect(
        \local_chronifycompliance\output\course_view::visible_tabs(),
        optional_param_array('tabs', [], PARAM_ALPHA)
    ));
    $exporter = new \local_chronifycompliance\course\report_export($course, $PAGE->get_renderer('local_chronifycompliance'));
    \local_chronifycompliance\event\course_report_exported::create([
        'context' => $context,
        'other' => ['format' => $format],
    ])->trigger();
    \core\session\manager::write_close();
    if ($format !== \local_chronifycompliance\course\report_export::PDF) {
        [$columns, $rows] = match ($format) {
            \local_chronifycompliance\course\report_export::CSV_LEARNERS => $exporter->learners_csv(),
            \local_chronifycompliance\course\report_export::CSV_ACTIVITIES => $exporter->activities_csv(),
            default => $exporter->questions_csv(),
        };
        \core\dataformat::download_data($exporter->filename($format), 'csv', $columns, new ArrayIterator($rows));
        die();
    }
    send_file(
        $exporter->pdf($tabs ?: ['summary'], optional_param('signature', 0, PARAM_BOOL)),
        $exporter->filename('report') . '.pdf',
        0,
        0,
        true,
        true,
        'application/pdf'
    );
    die();
}

// First visit: queue the first check instead of running it here.
if (!audit_store::get((int) $course->id) && !audit_store::get_requested((int) $course->id)) {
    check_course::request((int) $course->id);
}
\local_chronifycompliance\event\course_report_viewed::create(['context' => $context])->trigger();

$PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="course-report"]']);
if (audit_store::get_requested((int) $course->id)) {
    $PAGE->requires->js_call_amd('local_chronifycompliance/course_status', 'init', [(int) $course->id]);
}

$renderer = $PAGE->get_renderer('local_chronifycompliance');
echo $OUTPUT->header();
// Always inside the plugin's frame, with its side menu, even when opened from the course.
echo \local_chronifycompliance\local\features::on('completion')
    ? \local_chronifycompliance\local\page::open('completion', true, 'coursereport', 'courses')
    : \local_chronifycompliance\local\page::open('reports', true, 'coursereport');
if (in_array($tab, \local_chronifycompliance\output\course_view::TABS, true)) {
    echo $renderer->render((new \local_chronifycompliance\output\course_view(
        $course,
        $tab,
        optional_param('f', '', PARAM_ALPHA),
        optional_param('page', 0, PARAM_INT),
        optional_param('period', \local_chronifycompliance\course\timeline::DEFAULT_PERIOD, PARAM_INT),
        optional_param('timeline', 0, PARAM_BOOL) ? optional_param_array('k', [], PARAM_ALPHA) : null,
        $draft ? $draftkind : optional_param('message', '', PARAM_ALPHA),
        optional_param('teacher', 0, PARAM_INT)
    ))->with_draft($draft ?? [])->with_export(optional_param('export', 0, PARAM_BOOL))
        ->with_why(optional_param('why', 0, PARAM_INT))->with_open(optional_param('open', 0, PARAM_INT))
        ->with_nudges(optional_param('nudges', '', PARAM_ALPHA)));
} else {
    echo $renderer->course_report($course, $tab);
}
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
