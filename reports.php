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
 * Reports workspace: ten ready reports, all read from the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\output\report_view;
use local_chronifycompliance\report\filters;

require(__DIR__ . '/../../config.php');

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/reports.php'),
    get_string('nav:reports', 'local_chronifycompliance')
);
require_capability('local/chronifycompliance:viewsitereport', context_system::instance());

$reportid = optional_param('report', '', PARAM_ALPHA);
$filters = filters::from_array([
    'period' => optional_param('period', filters::DEFAULT_PERIOD, PARAM_INT),
    'category' => optional_param('category', 0, PARAM_INT),
    'course' => optional_param('course', 0, PARAM_INT),
]);
$view = new report_view($reportid, $filters);
$PAGE->set_url(new moodle_url(
    '/local/chronifycompliance/reports.php',
    ['report' => $view->get_report()->get_id()] + $filters->to_array()
));
$PAGE->set_title($view->get_report()->get_name());

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports');
echo $OUTPUT->render($view);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
