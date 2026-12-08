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
 * Development tool: the performance pass of step F3. Times a full check of the site and of every course, a full load
 * of every dataset, framework evaluation, the score, cleanup and every report, and lists queries slower than a limit.
 *
 * Usage, from the Moodle directory of the large seed site:
 *   php local/chronifycompliance/dev/measure-performance.php [--slow=0.5] [--courses=0] [--skipdatasets]
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\setup;

[$options] = cli_get_params(['slow' => 0.5, 'courses' => 0, 'skipdatasets' => false]);
\core\session\manager::set_user(get_admin());
$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/chronifycompliance/index.php'));

// Log queries slower than the limit to {log_queries}, for this run only.
$DB->delete_records('log_queries');
$property = new ReflectionProperty($DB, 'dboptions');
$property->setAccessible(true);
$property->setValue($DB, ['logslow' => (float) $options['slow']] + (array) $property->getValue($DB));

$timings = [];
$time = function (string $label, callable $work) use (&$timings) {
    $start = microtime(true);
    $result = $work();
    $timings[$label] = microtime(true) - $start;
    cli_writeln(sprintf('%-40s %8.2f s', $label, $timings[$label]));
    return $result;
};

$time('Site check (all site checks)', fn() => site_auditor::audit(true));
$sample = setup::sample_courses();
$time('Quick first pass: ' . count($sample) . ' sample courses', function () use ($sample) {
    foreach ($sample as $courseid) {
        course_auditor::audit($courseid);
    }
});
$courseids = array_map('intval', $DB->get_fieldset_select('course', 'id', 'id <> :site', ['site' => SITEID]));
if ((int) $options['courses'] > 0) {
    $courseids = array_slice($courseids, 0, (int) $options['courses']);
}
$slowest = [0, 0.0];
$time('Full scan: ' . count($courseids) . ' courses', function () use ($courseids, &$slowest) {
    foreach ($courseids as $courseid) {
        $start = microtime(true);
        course_auditor::audit($courseid);
        $took = microtime(true) - $start;
        if ($took > $slowest[1]) {
            $slowest = [$courseid, $took];
        }
    }
});
cli_writeln(sprintf('  slowest course: %d in %.2f s', $slowest[0], $slowest[1]));

if (!$options['skipdatasets']) {
    foreach (dataset_registry::get_datasets() as $id => $dataset) {
        $time("Dataset {$id}: full load", function () use ($dataset) {
            refresher::reset($dataset);
            do {
                $outcome = refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === refresher::RESULT_MORE);
            return $outcome;
        });
    }
}
$time('Framework evaluation (chosen)', fn() => \local_chronifycompliance\framework\evaluator::evaluate_chosen());
$time('Health score snapshot', fn() => \local_chronifycompliance\score\health_score::snapshot());
$time('Cleanup task', function () {
    ob_start();
    (new \local_chronifycompliance\task\cleanup())->execute();
    ob_end_clean();
});
foreach (\local_chronifycompliance\report\report_registry::get_reports() as $id => $report) {
    $time("Report {$id}", function () use ($id) {
        $view = new \local_chronifycompliance\output\report_view($id, new \local_chronifycompliance\report\filters());
        return $view->export_for_template($GLOBALS['PAGE']->get_renderer('core'));
    });
}
$time('Dashboard', fn() => (new \local_chronifycompliance\output\main_dashboard())
    ->export_for_template($PAGE->get_renderer('core')));
$time('Security view', fn() => (new \local_chronifycompliance\output\security_view())
    ->export_for_template($PAGE->get_renderer('core')));
$time('Frameworks view', fn() => (new \local_chronifycompliance\output\frameworks_view())
    ->export_for_template($PAGE->get_renderer('core')));

$property->setValue($DB, array_diff_key((array) $property->getValue($DB), ['logslow' => 1]));
$slow = $DB->get_records_select('log_queries', '', null, 'exectime DESC', 'id, exectime, sqltext', 0, 20);
cli_writeln('');
cli_writeln('Queries slower than ' . $options['slow'] . ' s: ' . $DB->count_records('log_queries'));
foreach ($slow as $query) {
    cli_writeln(sprintf('%6.2f s  %s', $query->exectime, preg_replace('/\s+/', ' ', substr($query->sqltext, 0, 220))));
}
