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
 * Help: how every screen of the plugin works, with screenshots, and the same Help as a PDF.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_login(null, false);
$url = new moodle_url('/local/chronifycompliance/help.php');
$component = 'local_chronifycompliance';
\local_chronifycompliance\local\page::setup_site($url, get_string('nav:help', $component));
require_capability('local/chronifycompliance:viewsitereport', context_system::instance());

if (optional_param('format', '', PARAM_ALPHA) === 'pdf') {
    \core\session\manager::write_close();
    $pdf = (new \local_chronifycompliance\help\help_pdf())->get_pdf();
    send_file($pdf, \local_chronifycompliance\help\help_pdf::filename(), 0, 0, true, true, 'application/pdf');
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('nav:help', $component));
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('help');
echo $OUTPUT->render(new \local_chronifycompliance\output\help_page());
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
