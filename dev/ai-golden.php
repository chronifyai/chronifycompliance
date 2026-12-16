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
 * Golden questions for Ask Chronify (step X8), from dev/ai/golden-questions.json. Run from the Moodle directory:
 *
 *     php local/chronifycompliance/dev/ai-golden.php --tools [--user=2]
 *         Without AI: times every tool the questions need, the five prepared reads and a checked query on the course
 *         with most learners, and closing tasks of My plan. Nothing is sent.
 *     php local/chronifycompliance/dev/ai-golden.php --live [--user=2] [--teacher=3] [--only=1,5]
 *         Asks the connected AI each question as the administrator (or the teacher for teacher questions) and checks it
 *         called one of the expected tools, kept every figure and refused what it should. Uses the site's AI budget.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use local_chronifycompliance\ai\chat;
use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\query;
use local_chronifycompliance\ai\reads\reads;
use local_chronifycompliance\ai\toolbox;

[$options] = cli_get_params(
    ['tools' => false, 'live' => false, 'user' => 2, 'teacher' => 0, 'only' => '', 'help' => false],
    ['h' => 'help']
);
if ($options['help'] || (!$options['tools'] && !$options['live'])) {
    echo "php local/chronifycompliance/dev/ai-golden.php --tools|--live [--user=2] [--teacher=3] [--only=1,5]\n";
    exit(0);
}
$golden = json_decode(file_get_contents(__DIR__ . '/ai/golden-questions.json'), true)['questions'];
if ($options['only'] !== '') {
    $only = array_map('intval', explode(',', (string) $options['only']));
    $golden = array_filter($golden, fn($q) => in_array($q['id'], $only, true));
}

$asuser = function (int $userid): context {
    \core\cron::setup_user(\core_user::get_user($userid, '*', MUST_EXIST));
    \local_chronifycompliance\local\scope::reset();
    return context::current(null, true);
};
$context = $asuser((int) $options['user']);
$pass = \local_chronifycompliance\data\dataset::get_complete_pass('progress');
$busy = $DB->get_record_sql(
    'SELECT courseid, COUNT(1) AS n FROM {local_chronifycompliance_progress} WHERE pass = :pass
   GROUP BY courseid ORDER BY COUNT(1) DESC',
    ['pass' => $pass],
    IGNORE_MULTIPLE
);
$courseid = $busy ? (int) $busy->courseid : (int) $DB->get_field_select('course', 'MAX(id)', 'id > 1');
$course = get_course($courseid);
$personid = (int) $DB->get_field_select(
    'local_chronifycompliance_progress',
    'userid',
    'pass = :pass AND courseid = :c',
    ['pass' => $pass, 'c' => $courseid],
    IGNORE_MULTIPLE
);
$time = function (callable $fn): array {
    $start = microtime(true);
    $value = $fn();
    return [$value, microtime(true) - $start];
};
$fill = fn(string $q) => strtr($q, ['{course}' => format_string($course->fullname),
    '{person}' => fullname(\core_user::get_user($personid))]);

if ($options['tools']) {
    mtrace("Course with most learners: {$course->fullname} ({$courseid}), " . ($busy ? $busy->n : 0) . " learners.\n");
    $findings = toolbox::call('list_findings', ['limit' => 1], $context);
    $args = [
        'find_course' => ['words' => mb_substr($course->fullname, 0, 6)],
        'find_person' => ['words' => \core_user::get_user($personid)->lastname],
        'person_summary' => ['person' => $personid],
        'finding_detail' => ['finding' => $findings->rows[0]['finding_id'] ?? 1],
        'run_report' => ['report' => (string) (toolbox::call('list_reports', [], $context)->rows[0]['report'] ?? '')],
        'search_help' => ['words' => 'undo a fix'],
        'ask_pool' => ['question' => 'is cron running'],
    ];
    $needed = array_unique(array_merge(...array_map(fn($q) => $q['expect'], $golden)));
    mtrace(str_pad('Tool', 26) . str_pad('Seconds', 10) . str_pad('Rows', 8) . 'About tokens');
    foreach ($needed as $name) {
        if (in_array($name, chat::ASKS, true)) {
            continue;
        }
        $call = $args[$name] ?? [];
        if (isset(toolbox::all()[$name]->parameters()['course'])) {
            $call += ['course' => $courseid];
        }
        [$result, $seconds] = $time(fn() => toolbox::call($name, $call, $context));
        mtrace(str_pad($name, 26) . str_pad(sprintf('%.3f', $seconds), 10) . str_pad((string) count($result->rows), 8)
            . (int) (strlen(json_encode($result->to_array())) / 4) . ($result->status !== 'ok' ? '  ' . $result->message : ''));
    }
    mtrace("\n" . str_pad('Prepared read', 26) . str_pad('Estimate', 10) . str_pad('Seconds', 10) . 'Rows read');
    foreach (reads::all() as $id => $read) {
        $checked = $read->check(['course' => $courseid, 'from' => date('Y-m-d', time() - 30 * DAYSECS)], $context);
        [$estimate, $est] = $time(fn() => $read->estimate($checked, $context));
        [$result, $seconds] = $time(fn() => $read->run($checked, $context));
        mtrace(str_pad($id, 26) . str_pad((string) $estimate, 10) . str_pad(sprintf('%.3f', $seconds + $est), 10)
            . $result->figures['rows_read']);
    }
    $sql = 'SELECT qa.id, qa.userid, qa.sumgrades, qa.timefinish FROM {quiz_attempts} qa JOIN {quiz} q ON q.id = qa.quiz
             WHERE q.course = :courseid AND qa.timefinish >= :from';
    [$result, $seconds] = $time(fn() => query::run($sql, ['courseid' => $courseid, 'from' => 0], $context));
    mtrace("\nA checked query (quiz attempts of the course): " . sprintf('%.3f', $seconds) . ' s, '
        . $result->figures['rows_read'] . ' rows read.');
    [$checks, $seconds] = $time(function () use ($golden) {
        $n = 0;
        for ($i = 0; $i < 1000; $i++) {
            $n += (int) query::check('SELECT e.id FROM {enrol} e WHERE e.courseid = :courseid')[0];
        }
        return $n;
    });
    mtrace('The query check, 1,000 times: ' . sprintf('%.3f', $seconds) . ' s.');
    [$closed, $seconds] = $time(fn() => \local_chronifycompliance\plan\tasks::close_gone('scan'));
    mtrace('Closing tasks of My plan whose problems are gone (' . $DB->count_records('local_chronifycompliance_aitask')
        . ' tasks): ' . sprintf('%.3f', $seconds) . " s, {$closed} closed.");
}

if ($options['live']) {
    if (!\local_chronifycompliance\ai\settings::enabled()) {
        cli_error('AI is not connected: connect it on Connect AI first.');
    }
    $passed = 0;
    foreach ($golden as $q) {
        $userid = $q['role'] === 'teacher' && $options['teacher'] ? (int) $options['teacher'] : (int) $options['user'];
        $ctx = $asuser($userid);
        $question = $fill($q['question']);
        [$out, $seconds] = $time(fn() => chat::ask(null, $question, $ctx));
        $messages = chat::messages($out['conv']);
        $answer = end($messages);
        $called = array_filter(explode(',', (string) $answer->toolnames));
        $hit = $q['refuse'] ? !array_intersect($called, ['propose_query']) && empty($answer->blocks['report'])
            : (bool) array_intersect($called, $q['expect']);
        $passed += $hit ? 1 : 0;
        $log = $DB->get_record_sql('SELECT * FROM {local_chronifycompliance_ailog} ORDER BY id DESC', [], IGNORE_MULTIPLE);
        mtrace(sprintf(
            '%2d %-5s %5.1fs %6d tokens, dropped %d, %s: %s',
            $q['id'],
            $hit ? 'pass' : 'FAIL',
            $seconds,
            $log ? (int) $log->tokensin + (int) $log->tokensout : 0,
            (int) ($answer->blocks['dropped'] ?? 0),
            $out['status'],
            $question
        ));
        if (!$hit) {
            mtrace('   called: ' . implode(', ', $called) . '; expected one of: ' . implode(', ', $q['expect']));
        }
    }
    mtrace("\n{$passed} of " . count($golden) . ' golden questions passed.');
}
\core\cron::setup_user();
