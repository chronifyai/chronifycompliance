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
 * Your free compliance review: make the review file, download it, see what is inside, and open the request form.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\review\offer;
use local_chronifycompliance\review\review_file;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_login(null, false);
$component = 'local_chronifycompliance';
$url = offer::page();
\local_chronifycompliance\local\page::setup_site($url, get_string('review:title', $component), 'moodle/site:config');
\local_chronifycompliance\local\features::require('offer');

$action = optional_param('action', '', PARAM_ALPHA);
$choice = offer::file_choice();
$file = fn() => new review_file($choice['parts'], $choice['coursenames']);

if ($action === 'make') {
    require_sesskey();
    $parts = optional_param_array('parts', [], PARAM_ALPHA);
    $names = (bool) optional_param('coursenames', 0, PARAM_BOOL);
    $made = time();
    $json = (new review_file($parts, $names, $made))->json();
    offer::keep_file_choice($parts, $names, $made, strlen($json));
    redirect($url);
}
if ($action === 'download') {
    require_sesskey();
    $json = $file()->json();
    offer::keep_file_choice($choice['parts'], $choice['coursenames'], time(), strlen($json));
    offer::put_away('downloaded');
    \core\session\manager::write_close();
    send_file($json, review_file::filename(), 0, 0, true, true, 'application/json');
}
if ($action === 'notnow' || $action === 'never') {
    require_sesskey();
    offer::put_away($action);
    redirect(new moodle_url('/local/chronifycompliance/index.php'));
}
if ($action === 'view') {
    // The file as pages to read or print, outside the plugin's frame.
    $PAGE->set_pagelayout('popup');
    echo $OUTPUT->header();
    echo $OUTPUT->render(new \local_chronifycompliance\output\review_pages($file()->build()));
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('help', true, 'freereview');
echo $OUTPUT->render(new \local_chronifycompliance\output\review_view());
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
