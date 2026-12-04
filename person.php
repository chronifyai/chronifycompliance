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
 * Learner report: one person across every course, in tabs.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\output\learner_person;

require(__DIR__ . '/../../config.php');

require_login(null, false);
$userid = optional_param('id', 0, PARAM_INT);
$tab = optional_param('tab', learner_person::TAB_SUMMARY, PARAM_ALPHA);
$search = trim(optional_param('q', '', PARAM_NOTAGS));

$url = new moodle_url('/local/chronifycompliance/person.php', array_filter(['id' => $userid, 'tab' => $tab]));
\local_chronifycompliance\local\page::setup_site($url, get_string('learnerreport:title', 'local_chronifycompliance'));
require_capability('local/chronifycompliance:viewsitereport', context_system::instance());

$view = new learner_person($userid, $tab, $search);
if ($userid) {
    \local_chronifycompliance\event\learner_report_viewed::create([
        'context' => context_system::instance(),
        'relateduserid' => $userid,
        'other' => ['tab' => $view->get_tab()],
    ])->trigger();
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'reports');
echo $OUTPUT->render($view);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
