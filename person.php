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
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\output\learner_person;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_login(null, false);
$userid = optional_param('id', 0, PARAM_INT);
$tab = optional_param('tab', learner_person::TAB_SUMMARY, PARAM_ALPHA);
$search = trim(optional_param('q', '', PARAM_NOTAGS));

$url = new moodle_url('/local/chronifycompliance/person.php', array_filter(['id' => $userid, 'tab' => $tab]));
\local_chronifycompliance\local\page::setup_site(
    $url,
    get_string('learnerreport:title', 'local_chronifycompliance'),
    \local_chronifycompliance\local\page::SCOPED
);
\local_chronifycompliance\local\features::require('coursereports');
// A program manager or teacher sees the people of their courses, an advisor their own people.
if ($userid && !\local_chronifycompliance\local\scope::for_user()->allows_user($userid)) {
    throw new required_capability_exception(
        context_system::instance(),
        'local/chronifycompliance:viewsitereport',
        'nopermissions',
        ''
    );
}

// Suggestions for Find a learner on the Reports page: name, email and where each person stands.
if (optional_param('suggest', 0, PARAM_BOOL)) {
    require_sesskey();
    $out = [];
    foreach (learner_person::matches($search, 8) as $match) {
        $out[] = $match;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($out);
    die();
}

$export = optional_param('export', 0, PARAM_BOOL);
if ($userid && $export && optional_param('download', 0, PARAM_BOOL)) {
    require_sesskey();
    $format = optional_param('format', \local_chronifycompliance\learner\report_export::PDF, PARAM_ALPHA);
    $tabs = array_values(array_intersect(learner_person::visible_tabs(), optional_param_array('tabs', [], PARAM_ALPHA)));
    $exporter = new \local_chronifycompliance\learner\report_export(
        new \local_chronifycompliance\learner\person($userid),
        $PAGE->get_renderer('local_chronifycompliance')
    );
    \local_chronifycompliance\event\learner_report_exported::create([
        'context' => context_system::instance(),
        'relateduserid' => $userid,
        'other' => ['format' => $format],
    ])->trigger();
    \core\session\manager::write_close();
    if (
        $format === \local_chronifycompliance\learner\report_export::CSV_COURSES
            || $format === \local_chronifycompliance\learner\report_export::CSV_TIMELINE
    ) {
        [$columns, $rows] = $format === \local_chronifycompliance\learner\report_export::CSV_COURSES
            ? $exporter->courses_rows() : $exporter->timeline_rows();
        \core\dataformat::download_data($exporter->filename($format), 'csv', $columns, new ArrayIterator($rows));
        die();
    }
    send_file(
        $exporter->pdf($tabs ?: [learner_person::TAB_SUMMARY], optional_param('signature', 0, PARAM_BOOL)),
        $exporter->filename('report') . '.pdf',
        0,
        0,
        true,
        true,
        'application/pdf'
    );
    die();
}

$view = new learner_person($userid, $tab, $search, $export);
if ($userid) {
    \local_chronifycompliance\event\learner_report_viewed::create([
        'context' => context_system::instance(),
        'relateduserid' => $userid,
        'other' => ['tab' => $view->get_tab()],
    ])->trigger();
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'learnerreport');
echo $OUTPUT->render($view);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
