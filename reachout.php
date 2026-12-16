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
 * Reach out: for a teacher, up to five learners per course to reach out to this week, most at risk first. Mark as
 * contacted keeps someone off the list for 14 days; Dismiss hides them until their reasons change.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');

use local_chronifycompliance\output\reachout_view;
use local_chronifycompliance\reach\reachout;

require_login(null, false);
$component = 'local_chronifycompliance';
$courseids = reachout::courses((int) $USER->id);
if (!$courseids && !is_siteadmin()) {
    throw new required_capability_exception(context_system::instance(), reachout::CAPABILITY, 'nopermissions', '');
}
$course = optional_param('course', 0, PARAM_INT);
if ($course && !in_array($course, $courseids, true)) {
    $course = 0;
}
$contacted = optional_param('contacted', 0, PARAM_BOOL);
$url = reachout_view::url(['course' => $course, 'contacted' => (int) $contacted]);
$PAGE->set_context(context_system::instance());
\local_chronifycompliance\local\page::setup_course($url, get_string('reachout:title', $component));
\local_chronifycompliance\local\features::require('reachout');

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    if ($action === 'undo') {
        reachout::unmark(required_param('contact', PARAM_INT), (int) $USER->id);
        redirect($url);
    }
    $courseid = required_param('courseid', PARAM_INT);
    $learner = required_param('learner', PARAM_INT);
    if (!in_array($courseid, $courseids, true)) {
        throw new moodle_exception('invalidparameter');
    }
    if ($action === 'contacted') {
        reachout::mark_contacted($courseid, $learner, (int) $USER->id);
        redirect($url, get_string('reachout:markeddone', $component), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'dismiss') {
        $row = \local_chronifycompliance\course\risk_explain::row($courseid, $learner);
        $reasons = $row ? array_values(array_filter(explode(',', (string) $row->reasons))) : [];
        if ($reasons) {
            \local_chronifycompliance\fix\fixer::dismiss_label(
                \local_chronifycompliance\fix\label_dismiss::KIND_RISK,
                $courseid,
                $learner,
                0,
                $reasons,
                '',
                (int) $USER->id
            );
        }
        redirect($url, get_string('reachout:dismissed', $component), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$view = new reachout_view($course ? [$course] : $courseids, $course, $contacted);
if (optional_param('csv', 0, PARAM_BOOL)) {
    $writer = new \csv_export_writer();
    $writer->set_filename(get_string('reachout:filename', $component));
    $writer->add_data([get_string('reachout:col:course', $component), get_string('reachout:col:learner', $component),
        get_string('reachout:col:band', $component), get_string('reachout:col:why', $component),
        get_string('reachout:col:lastaccess', $component), get_string('reachout:col:next', $component)]);
    foreach ($view->csv_rows() as $row) {
        $writer->add_data($row);
    }
    $writer->download_file();
    die();
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'reachout');
echo $OUTPUT->render(new reachout_view($courseids, $course, $contacted));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
