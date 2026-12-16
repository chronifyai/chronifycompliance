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
 * Learner completion diagnostic.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\learner\explainer;

require(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
$search = trim(optional_param('search', '', PARAM_NOTAGS));

if ($courseid === (int) SITEID) {
    // The front page is not a course; send people to the site dashboard instead of checking it.
    redirect(new moodle_url('/local/chronifycompliance/index.php'));
}
$course = get_course($courseid);
require_login(null, false);
$context = context_course::instance($course->id);
require_capability('local/chronifycompliance:viewlearnerdiagnostic', $context);

$url = \local_chronifycompliance\local\page::keep_origin(
    new moodle_url('/local/chronifycompliance/learner.php', ['courseid' => $course->id])
);
// The page belongs to the plugin, not the course: it keeps the plugin's frame in every theme.
$PAGE->set_context(context_system::instance());
\local_chronifycompliance\local\page::setup_course(
    $url,
    get_string('learner:title', 'local_chronifycompliance') . ': ' . format_string($course->shortname)
);
\local_chronifycompliance\local\features::require('completionchecks');
$PAGE->set_heading(format_string($course->fullname));

// Only users enrolled in the course (active or not) can be diagnosed, in separate groups only those
// of the viewer's groups.
$matches = $search !== '' ? explainer::search_learners($course, $search) : [];

$user = null;
$explanation = null;
if ($userid) {
    explainer::require_can_diagnose($course, $userid);
    $user = core_user::get_user($userid, '*', MUST_EXIST);
    $explanation = explainer::explain((int) $course->id, $userid);
    \local_chronifycompliance\event\learner_diagnostic_viewed::create(['context' => $context, 'relateduserid' => $userid])
        ->trigger();
}

$PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="learner-diagnostic"]']);
$renderer = $PAGE->get_renderer('local_chronifycompliance');
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('completion', true, 'whynot', 'courses');
echo \local_chronifycompliance\local\page::head(
    get_string('nav:completion', 'local_chronifycompliance') . ' › '
        . format_string($course->shortname, true, ['context' => $context])
        . ' › ' . get_string('learner:title', 'local_chronifycompliance'),
    $user ? fullname($user) : get_string('learner:heading', 'local_chronifycompliance'),
    $user ? get_string('learner:heading', 'local_chronifycompliance') : ''
);
echo \local_chronifycompliance\local\page::body_start();
echo $renderer->learner_report($course, $user, $explanation, array_values($matches), $search);
echo \local_chronifycompliance\local\page::body_end();
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
