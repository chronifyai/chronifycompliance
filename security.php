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
 * Security and Compliance section: its dashboard, and the Security checks tab with every security finding, grouped by
 * area, with one action each.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/security.php'),
    get_string('nav:security', 'local_chronifycompliance')
);
\local_chronifycompliance\local\features::require('security');
if (in_array(optional_param('tab', '', PARAM_ALPHA), ['upgrade', 'plugins'], true)) {
    \local_chronifycompliance\local\features::require('upgrades');
}
$context = context_system::instance();
require_capability('local/chronifycompliance:viewsitereport', $context);
$url = new moodle_url('/local/chronifycompliance/security.php');

if (optional_param('action', '', PARAM_ALPHA) === 'check') {
    require_sesskey();
    require_capability('local/chronifycompliance:runscan', $context);
    // The site checks are quick (under a second on large sites), so they run now.
    \local_chronifycompliance\check\site_auditor::audit(true);
    redirect(
        new moodle_url($url, ['tab' => 'checks']),
        get_string('security:checked', 'local_chronifycompliance'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$filter = optional_param('filter', '', PARAM_ALPHA);
$group = optional_param('group', '', PARAM_ALPHA);
// A guided fix was just applied: offer Undo.
if (!empty($SESSION->local_chronifycompliance_lastfix)) {
    $lastfix = $SESSION->local_chronifycompliance_lastfix;
    unset($SESSION->local_chronifycompliance_lastfix);
    $PAGE->requires->js_call_amd(
        'local_chronifycompliance/undo_toast',
        'showFixed',
        [(int) $lastfix['fixlogid'], (string) $lastfix['message']]
    );
}

// Upgrade readiness: the plan for a later Moodle version, or its CSV or PDF.
if (optional_param('tab', '', PARAM_ALPHA) === 'upgrade') {
    $target = optional_param('target', 0, PARAM_INT);
    $upgradefilter = optional_param('filter', 'look', PARAM_ALPHA);
    $view = new \local_chronifycompliance\output\upgrade_view($target, $upgradefilter === 'all' ? '' : $upgradefilter);
    $download = optional_param('download', '', PARAM_ALPHA);
    if ($download === 'csv') {
        require_once($CFG->libdir . '/csvlib.class.php');
        $writer = new csv_export_writer();
        $writer->set_filename('upgrade-plan-' . date('Y-m-d'));
        foreach ($view->csv() as $line) {
            $writer->add_data($line);
        }
        $writer->download_file();
        die();
    }
    if ($download === 'pdf') {
        send_file($view->pdf(), 'upgrade-plan-' . date('Y-m-d') . '.pdf', 0, 0, true, true, 'application/pdf');
        die();
    }
    $PAGE->set_url(\local_chronifycompliance\output\upgrade_view::url(array_filter(['target' => $target])));
    echo $OUTPUT->header();
    echo \local_chronifycompliance\local\page::open('security', true, 'upgrade', 'upgrade');
    echo $OUTPUT->render($view);
    echo \local_chronifycompliance\local\page::close();
    echo $OUTPUT->footer();
    die();
}

// Plugins: every add-on plugin with its risk, or its CSV.
if (optional_param('tab', '', PARAM_ALPHA) === 'plugins') {
    if (optional_param('download', '', PARAM_ALPHA) === 'csv') {
        require_once($CFG->libdir . '/csvlib.class.php');
        $writer = new csv_export_writer();
        $writer->set_filename('plugins-' . date('Y-m-d'));
        foreach (\local_chronifycompliance\output\plugins_view::csv() as $line) {
            $writer->add_data($line);
        }
        $writer->download_file();
        die();
    }
    $pluginfilter = optional_param('filter', '', PARAM_ALPHA);
    $PAGE->set_url(\local_chronifycompliance\output\plugins_view::url(array_filter(['filter' => $pluginfilter])));
    echo $OUTPUT->header();
    echo \local_chronifycompliance\local\page::open('security', true, 'plugins', 'plugins');
    echo $OUTPUT->render(new \local_chronifycompliance\output\plugins_view($pluginfilter));
    echo \local_chronifycompliance\local\page::close();
    echo $OUTPUT->footer();
    die();
}

// The section opens on its dashboard; a filter or a group opens the checks.
$checks = optional_param('tab', '', PARAM_ALPHA) === 'checks' || $filter !== '' || $group !== '';
if (!$checks) {
    $PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="main-dashboard"]']);
    echo $OUTPUT->header();
    echo \local_chronifycompliance\local\page::open('security', true, 'securitydashboard', 'dashboard');
    echo $OUTPUT->render(new \local_chronifycompliance\output\main_dashboard(\local_chronifycompliance\local\sections::SECURITY));
    echo \local_chronifycompliance\local\page::close();
    echo $OUTPUT->footer();
    die();
}
$PAGE->set_url(new moodle_url($url, array_filter(['tab' => 'checks', 'filter' => $filter])));
$PAGE->set_title(get_string('nav:security', 'local_chronifycompliance'));
$PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="security-view"]']);

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('security', true, null, 'checks');
echo $OUTPUT->render(new \local_chronifycompliance\output\security_view($filter, $group));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
