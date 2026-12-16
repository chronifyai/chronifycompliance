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
 * Completion section: its dashboard, and every checked course with its health, filtered by group or problem (Courses
 * and SCORM packages tabs).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use local_chronifycompliance\local\scan_controls;
use local_chronifycompliance\reportbuilder\local\systemreports\dashboard;

require(__DIR__ . '/../../config.php');

$action = optional_param('action', '', PARAM_ALPHA);

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/completion.php'),
    get_string('nav:completion', 'local_chronifycompliance')
);
\local_chronifycompliance\local\features::require('completion');
$context = context_system::instance();
require_capability('local/chronifycompliance:viewsitereport', $context);
$url = new moodle_url('/local/chronifycompliance/completion.php');

$view = optional_param('view', '', PARAM_ALPHA);
$checkid = optional_param('checkid', '', PARAM_ALPHANUMEXT);
if (!in_array($view, ['', 'critical', 'warning', 'info', 'completionoff', 'waiting', 'healthy', 'scorm'], true)) {
    $view = '';
}
if ($view === 'scorm') {
    \local_chronifycompliance\local\features::require('scormchecks');
}
// The section opens on its dashboard; a filter or a problem opens the course list.
$courses = optional_param('tab', '', PARAM_ALPHA) === 'courses' || $view !== '' || $checkid !== '';
scan_controls::handle($action, $courses ? new moodle_url($url, ['tab' => 'courses']) : $url);

\local_chronifycompliance\event\dashboard_viewed::create(['context' => $context])->trigger();
if (!$courses) {
    $PAGE->requires->js_call_amd('local_chronifycompliance/scan_progress', 'init', ['[data-region="scan-progress"]']);
    $PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="main-dashboard"]']);
    echo $OUTPUT->header();
    echo \local_chronifycompliance\local\page::open('completion', true, 'completiondashboard', 'dashboard');
    echo $OUTPUT->render(new \local_chronifycompliance\output\main_dashboard(\local_chronifycompliance\local\sections::COMPLETION));
    echo \local_chronifycompliance\local\page::close();
    echo $OUTPUT->footer();
    die();
}
$PAGE->set_url(new moodle_url($url, array_filter(['tab' => 'courses', 'view' => $view, 'checkid' => $checkid])));
$renderer = $PAGE->get_renderer('local_chronifycompliance');
$PAGE->requires->js_call_amd('local_chronifycompliance/scan_progress', 'init', ['[data-region="scan-progress"]']);
$PAGE->requires->js_call_amd('local_chronifycompliance/bulk_fix', 'init');

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('completion', true, null, $view === 'scorm' ? 'scorm' : 'courses');
echo $renderer->dashboard_header($view, $checkid);

$report = system_report_factory::create(dashboard::class, $context, '', '', 0, ['view' => $view, 'checkid' => $checkid]);
echo html_writer::start_div('lcc-body lcc-body-table');
echo $report->output();
echo $OUTPUT->render(new \local_chronifycompliance\output\dashboard_header($view, $checkid, true));
echo html_writer::end_div();
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
