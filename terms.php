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
 * Term dates: the start and end of each term per course category, for the early warnings from the first week of a term.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_chronifycompliance\warn\terms;

admin_externalpage_setup('local_chronifycompliance_terms');
\local_chronifycompliance\local\features::require('dashboards');
$component = 'local_chronifycompliance';
$url = new moodle_url('/local/chronifycompliance/terms.php');
$PAGE->set_url($url);
$PAGE->set_title(get_string('terms:title', $component));

$date = function (string $value, bool $end): int {
    $value = clean_param($value, PARAM_TEXT);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? (int) strtotime($value . ($end ? ' 23:59:59' : ' 00:00:00')) : 0;
};
if (optional_param('save', 0, PARAM_BOOL) && confirm_sesskey()) {
    $start = $date(required_param('start', PARAM_RAW), false);
    $end = $date(required_param('end', PARAM_RAW), true);
    if (!$start || $end <= $start) {
        redirect($url, get_string('terms:baddates', $component), null, \core\output\notification::NOTIFY_ERROR);
    }
    terms::save(
        optional_param('id', 0, PARAM_INT),
        required_param('category', PARAM_INT),
        required_param('name', PARAM_TEXT),
        $start,
        $end,
        (int) $USER->id
    );
    redirect($url, get_string('terms:saved', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}
if (($delete = optional_param('delete', 0, PARAM_INT)) && confirm_sesskey()) {
    terms::delete($delete);
    redirect($url, get_string('terms:deleted', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}

$categories = core_course_category::make_categories_list();
$editid = optional_param('edit', 0, PARAM_INT);
$editing = null;
$rows = [];
$now = time();
foreach (terms::all() as $term) {
    if ((int) $term->id === $editid) {
        $editing = $term;
    }
    $rows[] = [
        'category' => $categories[$term->categoryid] ?? '',
        'name' => format_string($term->name),
        'start' => userdate($term->timestart, get_string('strftimedatefullshort', 'langconfig')),
        'end' => userdate($term->timeend, get_string('strftimedatefullshort', 'langconfig')),
        'current' => $term->timestart <= $now && $term->timeend >= $now,
        'editurl' => (new moodle_url($url, ['edit' => $term->id]))->out(false),
        'deleteurl' => (new moodle_url($url, ['delete' => $term->id, 'sesskey' => sesskey()]))->out(false),
    ];
}
$options = [];
foreach ($categories as $id => $name) {
    $options[] = ['id' => $id, 'name' => $name, 'selected' => $editing && (int) $editing->categoryid === (int) $id];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_chronifycompliance/terms', [
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'rows' => $rows,
    'hasrows' => (bool) $rows,
    'categories' => $options,
    'id' => $editing ? $editing->id : 0,
    'name' => $editing ? $editing->name : '',
    'start' => $editing ? date('Y-m-d', $editing->timestart) : '',
    'end' => $editing ? date('Y-m-d', $editing->timeend) : '',
]);
echo $OUTPUT->footer();
