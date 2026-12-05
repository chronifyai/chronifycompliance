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
 * Renewal periods: how many months a completion of each course stays valid, for the Certifications and renewals
 * report, and the profile field the report shows.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_chronifycompliance\local\renewals;
use local_chronifycompliance\report\profile_fields;

admin_externalpage_setup('local_chronifycompliance_renewals');
$component = 'local_chronifycompliance';
$search = trim(optional_param('search', '', PARAM_TEXT));
$url = new moodle_url('/local/chronifycompliance/renewals.php', $search !== '' ? ['search' => $search] : []);
$PAGE->set_url($url);
$PAGE->set_title(get_string('renewals:title', $component));

if (optional_param('save', 0, PARAM_BOOL) && confirm_sesskey()) {
    $months = optional_param_array('months', [], PARAM_INT);
    renewals::set($months);
    $field = optional_param('certfield', '', PARAM_ALPHANUMEXT);
    if ($field === '' || isset(profile_fields::get_fields()[$field])) {
        set_config('certfield', $field, $component);
    }
    \local_chronifycompliance\data\refresher::request('certifications');
    redirect($url, get_string('renewals:saved', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}

$periods = renewals::get();
$where = 'id <> :site AND enablecompletion = 1';
$params = ['site' => SITEID];
if ($search !== '') {
    $where .= ' AND (' . $DB->sql_like('fullname', ':s1', false) . ' OR ' . $DB->sql_like('shortname', ':s2', false) . ')';
    $params += ['s1' => '%' . $DB->sql_like_escape($search) . '%', 's2' => '%' . $DB->sql_like_escape($search) . '%'];
}
$courses = $DB->get_records_select('course', $where, $params, 'fullname', 'id, fullname, shortname', 0, 200);
// Without a search, courses with a period always show, so they can be changed.
if ($periods && $search === '') {
    $courses += $DB->get_records_list('course', 'id', array_keys($periods), 'fullname', 'id, fullname, shortname');
}
uasort($courses, fn($a, $b) => [!isset($periods[$a->id]), $a->fullname] <=> [!isset($periods[$b->id]), $b->fullname]);

$rows = [];
foreach ($courses as $course) {
    $rows[] = [
        'id' => $course->id,
        'name' => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
        'shortname' => format_string($course->shortname),
        'months' => $periods[$course->id] ?? '',
    ];
}
$current = (string) get_config($component, 'certfield') ?: \local_chronifycompliance\report\reports\certifications::DEFAULT_FIELD;
$fields = [];
foreach (profile_fields::get_fields() as $key => $field) {
    $fields[] = ['key' => $key, 'label' => $field['label'], 'selected' => $key === $current];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_chronifycompliance/renewals', [
    'actionurl' => $url->out(false),
    'searchurl' => (new moodle_url('/local/chronifycompliance/renewals.php'))->out(false),
    'search' => $search,
    'sesskey' => sesskey(),
    'rows' => $rows,
    'hasrows' => (bool) $rows,
    'fields' => $fields,
    'max' => renewals::MAX_MONTHS,
    'reporturl' => (new moodle_url('/local/chronifycompliance/reports.php', ['report' => 'certifications']))->out(false),
]);
echo $OUTPUT->footer();
