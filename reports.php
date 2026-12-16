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
 * Reports workspace: twelve ready reports, all read from the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\output\report_view;
use local_chronifycompliance\output\reports_catalog;
use local_chronifycompliance\report\catalog_prefs;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;
use local_chronifycompliance\report\template_store;

require(__DIR__ . '/../../config.php');

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/reports.php'),
    get_string('nav:reports', 'local_chronifycompliance'),
    \local_chronifycompliance\local\page::SCOPED
);
\local_chronifycompliance\local\features::require('reports');

$reportid = optional_param('report', '', PARAM_ALPHANUM);
// A report outside the person's view (a report about the whole site, for a teacher) is not shown.
if ($reportid !== '' && ($asked = report_registry::get_report($reportid)) && !$asked->allowed()) {
    throw new required_capability_exception(
        context_system::instance(),
        'local/chronifycompliance:viewsitereport',
        'nopermissions',
        ''
    );
}
$action = optional_param('action', '', PARAM_ALPHA);

// Pin or unpin a report from its tile or its page, then go back where the star was.
if ($action === 'pin') {
    require_sesskey();
    $pinreport = report_registry::get_report(required_param('report', PARAM_ALPHANUM));
    if ($pinreport) {
        catalog_prefs::toggle_pin($pinreport->get_id());
    }
    $return = optional_param('returnto', '', PARAM_ALPHA) === 'report' && $pinreport
        ? new moodle_url('/local/chronifycompliance/reports.php', ['report' => $pinreport->get_id()])
        : new moodle_url('/local/chronifycompliance/reports.php');
    redirect($return);
}

// Without a report: the catalog of every report.
if ($reportid === '') {
    $sort = optional_param('sort', '', PARAM_ALPHA);
    if ($sort !== '') {
        catalog_prefs::set_sort($sort);
    }
    $PAGE->set_url(new moodle_url('/local/chronifycompliance/reports.php'));
    $PAGE->set_title(get_string('nav:reports', 'local_chronifycompliance'));
    echo $OUTPUT->header();
    echo \local_chronifycompliance\local\page::open('reports', true, 'reports');
    echo $OUTPUT->render(new reports_catalog($sort ?: null));
    echo \local_chronifycompliance\local\page::close();
    echo $OUTPUT->footer();
    die();
}

$filters = filters::from_request();
$view = new report_view($reportid, $filters);
$report = $view->get_report();
$back = new moodle_url('/local/chronifycompliance/reports.php', ['report' => $report->get_id()]);

// Filter templates: save and delete, for the administrator's own templates only.
if ($action === 'savetemplate') {
    require_sesskey();
    // With JavaScript the save form carries the filter bar as it is now (current=1), run or not; without it, the
    // filters of the report on screen.
    $saved = optional_param('current', 0, PARAM_BOOL) ? filters::from_request()
        : filters::from_array((array) json_decode(required_param('filtersjson', PARAM_RAW), true)
            + ['period' => $filters->period]);
    try {
        template_store::save((int) $USER->id, $report->get_id(), required_param('name', PARAM_TEXT), $saved);
        redirect(
            new moodle_url($back, $saved->to_params()),
            get_string('templates:savedmessage', 'local_chronifycompliance'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (moodle_exception $e) {
        redirect(new moodle_url($back, $saved->to_params()), $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}
if ($action === 'deletetemplate') {
    require_sesskey();
    $template = template_store::get_template(required_param('template', PARAM_INT), (int) $USER->id);
    if ($template && !optional_param('confirm', 0, PARAM_BOOL)) {
        $PAGE->set_url($back);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('templates:delete:question', 'local_chronifycompliance', s($template->name)),
            new moodle_url($back, ['action' => 'deletetemplate', 'template' => $template->id, 'confirm' => 1,
                'sesskey' => sesskey()]),
            $back
        );
        echo $OUTPUT->footer();
        die();
    }
    if ($template) {
        template_store::delete((int) $template->id, (int) $USER->id);
    }
    redirect(
        $back,
        get_string('templates:deletedmessage', 'local_chronifycompliance'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
$PAGE->set_url(new moodle_url(
    '/local/chronifycompliance/reports.php',
    ['report' => $report->get_id()] + $filters->to_params()
));
$PAGE->set_title($view->get_report()->get_name());

// Recently opened and Most used in the catalog, with the template the report was opened with.
$opened = 0;
foreach (template_store::get_templates((int) $USER->id, $report->get_id()) as $template) {
    if (template_store::matches($template, $filters)) {
        $opened = (int) $template->id;
        break;
    }
}
catalog_prefs::record_open($report->get_id(), $opened);

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'report-' . $report->get_id());
echo $OUTPUT->render($view);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
