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
 * My plan: tasks from Chronify's answers and fix plans, from problems, or added by hand. Tasks tied to problems close
 * when the problems are gone.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\output\plan_view;
use local_chronifycompliance\plan\tasks;

require(__DIR__ . '/../../config.php');

require_login(null, false);
$component = 'local_chronifycompliance';
$tab = optional_param('tab', 'open', PARAM_ALPHA);
$tab = in_array($tab, plan_view::TABS, true) ? $tab : 'open';
$url = plan_view::url($tab);
\local_chronifycompliance\local\page::setup_site($url, get_string('nav:plan', $component));
\local_chronifycompliance\local\scope::require_any();
$scope = \local_chronifycompliance\local\scope::for_user();

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    $back = optional_param('back', '', PARAM_LOCALURL);
    $back = $back !== '' ? new moodle_url($back) : $url;
    if ($action === 'add') {
        // Add to my plan: from an answer or fix plan of Chronify, from a problem, or by hand.
        $from = optional_param('from', '', PARAM_ALPHA);
        $id = optional_param('id', 0, PARAM_INT);
        if ($from === 'message') {
            $data = tasks::from_message($id, (int) $USER->id);
        } else if ($from === 'finding') {
            $data = tasks::from_finding($id, $scope);
        } else {
            $data = ['title' => required_param('title', PARAM_TEXT)];
            $courseid = optional_param('courseid', 0, PARAM_INT);
            if ($courseid && $scope->allows_course($courseid)) {
                $data['courseid'] = $courseid;
            }
            // Another owner: one of the people the form offers.
            $owner = optional_param('owner', 0, PARAM_INT);
            if ($owner && isset(plan_view::owners((int) $USER->id, $scope)[$owner])) {
                $data['userid'] = $owner;
            }
            $due = optional_param('due', '', PARAM_RAW);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
                [$y, $m, $d] = array_map('intval', explode('-', $due));
                $data['duedate'] = make_timestamp($y, $m, $d, 23, 59);
            }
        }
        [, $new] = tasks::add($data, (int) $USER->id);
        redirect(
            $back,
            get_string($new ? 'plan:added' : 'plan:already', $component, $url->out(false)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    if ($action === 'status') {
        tasks::set_status(required_param('task', PARAM_INT), required_param('status', PARAM_ALPHA), (int) $USER->id, $scope);
        redirect($back);
    }
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('nav:plan', $component));
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('plan', true, 'myplan');
echo $OUTPUT->render(new plan_view((int) $USER->id, $tab, $scope));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
