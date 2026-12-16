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
 * Required training: the courses people must finish and when each is due, for the Overdue training report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_chronifycompliance\local\required;

admin_externalpage_setup('local_chronifycompliance_required');
\local_chronifycompliance\local\features::require('completion');
$component = 'local_chronifycompliance';
$search = trim(optional_param('search', '', PARAM_TEXT));
$url = new moodle_url('/local/chronifycompliance/required.php', $search !== '' ? ['search' => $search] : []);
$PAGE->set_url($url);
$PAGE->set_title(get_string('required:title', $component));

if (optional_param('save', 0, PARAM_BOOL) && confirm_sesskey()) {
    $days = optional_param_array('days', [], PARAM_INT);
    $dates = optional_param_array('date', [], PARAM_RAW);
    $cohorts = optional_param_array('cohort', [], PARAM_INT);
    $rules = [];
    foreach (array_keys($days + $dates + $cohorts) as $courseid) {
        $date = clean_param($dates[$courseid] ?? '', PARAM_TEXT);
        $time = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? strtotime($date . ' 23:59:59') : 0;
        $rules[(int) $courseid] = ['days' => (int) ($days[$courseid] ?? 0), 'date' => (int) $time,
            'cohortid' => (int) ($cohorts[$courseid] ?? 0)];
    }
    required::set($rules);
    \local_chronifycompliance\data\refresher::request('overdue');
    redirect($url, get_string('required:saved', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}

$rules = required::get();
$where = 'id <> :site AND enablecompletion = 1';
$params = ['site' => SITEID];
if ($search !== '') {
    $where .= ' AND (' . $DB->sql_like('fullname', ':s1', false) . ' OR ' . $DB->sql_like('shortname', ':s2', false) . ')';
    $params += ['s1' => '%' . $DB->sql_like_escape($search) . '%', 's2' => '%' . $DB->sql_like_escape($search) . '%'];
}
$courses = $DB->get_records_select('course', $where, $params, 'fullname', 'id, fullname, shortname', 0, 200);
// Without a search, required courses always show, so they can be changed.
if ($rules && $search === '') {
    $courses += $DB->get_records_list('course', 'id', array_keys($rules), 'fullname', 'id, fullname, shortname');
}
uasort($courses, fn($a, $b) => [!isset($rules[$a->id]), $a->fullname] <=> [!isset($rules[$b->id]), $b->fullname]);

$cohortlist = $DB->get_records_menu('cohort', null, 'name', 'id, name', 0, 500);
$rows = [];
foreach ($courses as $course) {
    $rule = $rules[$course->id] ?? ['days' => 0, 'date' => 0, 'cohortid' => 0];
    $cohorts = [];
    foreach ($cohortlist as $id => $name) {
        $cohorts[] = ['id' => $id, 'name' => format_string($name), 'selected' => (int) $id === $rule['cohortid']];
    }
    $rows[] = [
        'id' => $course->id,
        'name' => format_string($course->fullname, true, ['context' => context_course::instance($course->id)]),
        'shortname' => format_string($course->shortname),
        'days' => $rule['days'] ?: '',
        'date' => $rule['date'] ? date('Y-m-d', $rule['date']) : '',
        'cohorts' => $cohorts,
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_chronifycompliance/required', [
    'actionurl' => $url->out(false),
    'searchurl' => (new moodle_url('/local/chronifycompliance/required.php'))->out(false),
    'search' => $search,
    'sesskey' => sesskey(),
    'rows' => $rows,
    'hasrows' => (bool) $rows,
    'max' => required::MAX_DAYS,
    'reporturl' => (new moodle_url('/local/chronifycompliance/reports.php', ['report' => 'overduetraining']))->out(false),
]);
echo $OUTPUT->footer();
