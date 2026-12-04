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
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\links\link_scan;
use local_chronifycompliance\local\audit_store;
use local_chronifycompliance\task\check_course;

require(__DIR__ . '/../../config.php');

$courseid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$tab = optional_param('tab', 'summary', PARAM_ALPHA);

if ($courseid === (int) SITEID) {
    // The front page is not a course; send people to the site dashboard instead of checking it.
    redirect(new moodle_url('/local/chronifycompliance/index.php'));
}
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/chronifycompliance:viewcoursereport', $context);

$url = \local_chronifycompliance\local\page::keep_origin(
    new moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id])
);
$PAGE->set_context($context);
\local_chronifycompliance\local\page::setup_course(
    $url,
    get_string('report:title', 'local_chronifycompliance') . ': ' . format_string($course->shortname)
);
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

if ($action === 'sendmessage') {
    require_sesskey();
    require_capability('local/chronifycompliance:sendcoursemessage', $context);
    $kind = required_param('kind', PARAM_ALPHA);
    if (!in_array($kind, \local_chronifycompliance\course\message::KINDS, true)) {
        throw new moodle_exception('invalidparameter');
    }
    $result = \local_chronifycompliance\course\message::send(
        $course,
        $USER,
        $kind,
        required_param('text', PARAM_TEXT),
        optional_param('managers', 0, PARAM_BOOL),
        optional_param('teacher', 0, PARAM_INT)
    );
    $back = \local_chronifycompliance\output\course_view::url(
        (int) $course->id,
        optional_param('return', 'summary', PARAM_ALPHA),
        array_filter(['f' => optional_param('f', '', PARAM_ALPHA)])
    );
    redirect(
        $back,
        get_string(
            $result['queued'] ? 'coursereport:msg:queued' : 'coursereport:msg:sent',
            'local_chronifycompliance',
            $result['count']
        ),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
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
// Opened from the course (More menu or banner): no side menu, the page stays about this course.
echo \local_chronifycompliance\local\page::open(
    'completion',
    !\local_chronifycompliance\local\page::from_course(),
    'coursereport'
);
if (in_array($tab, \local_chronifycompliance\output\course_view::TABS, true)) {
    echo $renderer->render(new \local_chronifycompliance\output\course_view(
        $course,
        $tab,
        optional_param('f', '', PARAM_ALPHA),
        optional_param('page', 0, PARAM_INT),
        optional_param('period', \local_chronifycompliance\course\timeline::DEFAULT_PERIOD, PARAM_INT),
        optional_param('timeline', 0, PARAM_BOOL) ? optional_param_array('k', [], PARAM_ALPHA) : null,
        optional_param('message', '', PARAM_ALPHA),
        optional_param('teacher', 0, PARAM_INT)
    ));
} else {
    echo $renderer->course_report($course, $tab);
}
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
