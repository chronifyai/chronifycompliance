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
 * Data processing: what each dataset holds, how fresh it is, and refresh, cancel or pause.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;

require(__DIR__ . '/../../config.php');

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/data.php'),
    get_string('nav:data', 'local_chronifycompliance')
);
$context = context_system::instance();
require_capability('local/chronifycompliance:viewsitereport', $context);
$url = new moodle_url('/local/chronifycompliance/data.php');
$component = 'local_chronifycompliance';

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    require_capability('local/chronifycompliance:runscan', $context);
    $datasetid = optional_param('dataset', '', PARAM_ALPHANUM);
    $dataset = dataset_registry::get_dataset($datasetid);
    $message = '';
    if ($action === 'refresh' && $dataset) {
        refresher::request($datasetid);
        $message = get_string('data:queued', $component, $dataset->get_name());
    } else if ($action === 'cancel' && $dataset) {
        refresher::cancel($datasetid);
        $message = get_string('data:cancelled', $component, $dataset->get_name());
    } else if ($action === 'refreshall') {
        foreach (dataset_registry::get_datasets() as $id => $item) {
            if (!refresher::is_requested($id)) {
                refresher::request($id);
            }
        }
        $message = get_string('data:queuedall', $component);
    } else if ($action === 'pause') {
        set_config('paused', 1, $component);
        $message = get_string('data:pausedmessage', $component);
    } else if ($action === 'resume') {
        set_config('paused', 0, $component);
        $message = get_string('data:resumed', $component);
    }
    redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('nav:data', $component));
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('data');
echo $OUTPUT->render(new \local_chronifycompliance\output\data_view());
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
