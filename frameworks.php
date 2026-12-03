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
 * Security and Compliance workspace, Frameworks view: each control of a chosen framework with its Moodle status.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/frameworks.php'),
    get_string('security:view:frameworks', 'local_chronifycompliance')
);
require_capability('local/chronifycompliance:viewsitereport', context_system::instance());

$fw = optional_param('fw', '', PARAM_ALPHANUM);
$sort = optional_param('sort', 'status', PARAM_ALPHA);
$PAGE->set_url(new moodle_url('/local/chronifycompliance/frameworks.php', array_filter(['fw' => $fw])));
$PAGE->set_title(get_string('security:view:frameworks', 'local_chronifycompliance'));

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('security', true, 'frameworks', 'frameworks');
echo $OUTPUT->render(new \local_chronifycompliance\output\frameworks_view($fw, $sort));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
