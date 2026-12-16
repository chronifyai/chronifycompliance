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
 * Renewal periods: how many months a completion of each course stays valid, the profile field the Certifications and
 * renewals report shows, and Reset when due per course (asked to confirm the first time it is turned on).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_chronifycompliance\local\renewals;
use local_chronifycompliance\output\renewals_view;
use local_chronifycompliance\report\profile_fields;

require_login(null, false);
$component = 'local_chronifycompliance';
$search = trim(optional_param('search', '', PARAM_TEXT));
$confirm = renewals_view::parse_confirm(optional_param('confirm', '', PARAM_RAW_TRIMMED));
$url = renewals_view::url(['search' => $search]);
\local_chronifycompliance\local\page::setup_site($url, get_string('renewals:title', $component), 'moodle/site:config');
\local_chronifycompliance\local\features::require('recert');

if (optional_param('save', 0, PARAM_BOOL) && confirm_sesskey()) {
    $months = optional_param_array('months', [], PARAM_INT);
    $checked = optional_param_array('reset', [], PARAM_BOOL);
    $when = optional_param_array('when', [], PARAM_ALPHA);
    renewals::set($months);
    $periods = renewals::get();
    $resets = renewals::resets();
    $changes = [];
    $pending = [];
    foreach (array_keys($months) as $courseid) {
        $courseid = (int) $courseid;
        $posted = $when[$courseid] ?? '';
        $mode = in_array($posted, [renewals::BEFORE, renewals::ONDAY], true) ? $posted : ($resets[$courseid] ?? renewals::BEFORE);
        if (!empty($checked[$courseid]) && isset($periods[$courseid])) {
            if (isset($resets[$courseid])) {
                $changes[$courseid] = $mode;
            } else {
                // The first time: show who would be reset and ask first.
                $pending[$courseid] = $mode;
            }
        } else {
            $changes[$courseid] = '';
        }
    }
    renewals::set_resets($changes);
    $field = optional_param('certfield', '', PARAM_ALPHANUMEXT);
    if ($field === '' || isset(profile_fields::get_fields()[$field])) {
        set_config('certfield', $field, $component);
    }
    \local_chronifycompliance\data\refresher::request('certifications');
    if ($pending) {
        redirect(renewals_view::url(['search' => $search, 'confirm' => renewals_view::confirm_param($pending)]));
    }
    redirect($url, get_string('renewals:saved', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}

if (($turnon = optional_param('turnon', 0, PARAM_INT)) && confirm_sesskey()) {
    $mode = optional_param('mode', renewals::BEFORE, PARAM_ALPHA) === renewals::ONDAY ? renewals::ONDAY : renewals::BEFORE;
    if (isset(renewals::get()[$turnon])) {
        renewals::set_resets([$turnon => $mode]);
    }
    $rest = optional_param('rest', '', PARAM_RAW_TRIMMED);
    redirect(
        renewals_view::url(['search' => $search, 'confirm' => renewals_view::confirm_param(renewals_view::parse_confirm($rest))]),
        get_string('renewals:turnedon', $component, format_string((string) $DB->get_field(
            'course',
            'fullname',
            ['id' => $turnon]
        ))),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$view = new renewals_view($search, $confirm);
if ($confirm && optional_param('download', '', PARAM_ALPHA) === 'csv') {
    require_once($CFG->libdir . '/csvlib.class.php');
    [$filename, $header, $rows] = $view->confirm_csv();
    $csv = new csv_export_writer();
    $csv->set_filename($filename);
    $csv->add_data($header);
    foreach ($rows as $row) {
        $csv->add_data($row);
    }
    $csv->download_file();
    die();
}

$PAGE->navbar->add(get_string('renewals:title', $component), $url);
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'renewals');
echo $OUTPUT->render_from_template('local_chronifycompliance/renewals', $view->export_for_template($OUTPUT));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
