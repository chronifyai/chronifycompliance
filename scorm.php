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
 * SCORM analysis panel of one SCORM activity.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\scorm\inspector;

require(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'scorm');
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/chronifycompliance:viewcoursereport', $context);

$url = new moodle_url('/local/chronifycompliance/scorm.php', ['cmid' => $cm->id]);
$PAGE->set_context(context_module::instance($cm->id));
$PAGE->set_cm($cm, $course);
\local_chronifycompliance\local\page::setup_course(
    $url,
    get_string('panel:title', 'local_chronifycompliance') . ': ' . $cm->get_formatted_name()
);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

// The page only reads: analyzing a package, or analyzing it again, runs in a background task.
if ($action === 'refresh' || $action === 'analyze') {
    require_sesskey();
    \local_chronifycompliance\task\check_course::request((int) $course->id, (int) $cm->id, $action === 'refresh');
    \local_chronifycompliance\event\course_check_requested::create(['context' => $context])->trigger();
    redirect($url, get_string('panel:analysisqueued', 'local_chronifycompliance'), null, \core\output\notification::NOTIFY_INFO);
}
$inspection = inspector::inspect($cm, inspector::MODE_READ);
\local_chronifycompliance\event\scorm_analysis_viewed::create(['context' => context_module::instance($cm->id)])->trigger();

$PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="scorm-panel"]']);
if (\local_chronifycompliance\local\audit_store::get_requested((int) $course->id)) {
    $PAGE->requires->js_call_amd('local_chronifycompliance/course_status', 'init', [(int) $course->id]);
}

$renderer = $PAGE->get_renderer('local_chronifycompliance');
echo $OUTPUT->header();
// SCORM analysis is about one package: no side menu, the breadcrumb leads back.
echo \local_chronifycompliance\local\page::open('completion', false);
echo \local_chronifycompliance\local\page::head(
    get_string('nav:completion', 'local_chronifycompliance') . ' › ' . format_string($course->shortname)
        . ' › ' . get_string('panel:title', 'local_chronifycompliance'),
    $cm->get_formatted_name()
);
echo \local_chronifycompliance\local\page::body_start();
echo $renderer->scorm_panel($cm, $inspection);
echo \local_chronifycompliance\local\page::body_end();
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
