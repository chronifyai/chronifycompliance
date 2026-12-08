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
 * Measure Ask on a large site: suggestions as you type for many questions (the target is under 0.3 s each), the
 * answers, the question builder, dashboards, briefings and the teacher block. Run from the Moodle directory:
 *
 *     php local/chronifycompliance/dev/measure-ask.php [--user=2] [--teacher=0]
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['user' => 2, 'teacher' => 0, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "php local/chronifycompliance/dev/measure-ask.php [--user=2] [--teacher=0]\n";
    exit(0);
}

use local_chronifycompliance\ask\pool;

$typed = [];
foreach (array_keys(pool::questions()) as $id) {
    $phrasings = pool::phrasings($id);
    $typed[] = preg_replace('/\{[a-z]+\}/', 'fire safety', pool::text($id));
    if ($phrasings) {
        $typed[] = $phrasings[0];
    }
}
$typed = array_merge($typed, ['who is overdue', 'nursing kids not logged in since monday', 'fire saftey', 'is cron running',
    'are we ready for 5.3', 'scorm broken', 'who hasnt started this term']);

/**
 * Time a call in seconds.
 *
 * @param callable $fn
 * @return float
 */
function lcc_time(callable $fn): float {
    $start = microtime(true);
    $fn();
    return microtime(true) - $start;
}

/**
 * Median and slowest of times.
 *
 * @param float[] $times
 * @return string
 */
function lcc_stats(array $times): string {
    sort($times);
    $n = count($times);
    $p95 = $times[(int) floor(0.95 * ($n - 1))];
    return sprintf('%d runs, median %.3f s, 95%% %.3f s, slowest %.3f s', $n, $times[intdiv($n, 2)], $p95, end($times));
}

foreach (array_filter([(int) $options['user'], (int) $options['teacher']]) as $userid) {
    \core\cron::setup_user(core_user::get_user($userid, '*', MUST_EXIST));
    \local_chronifycompliance\local\scope::reset();
    $who = \local_chronifycompliance\local\scope::for_user($userid)->site ? 'leader' : 'limited';
    mtrace("User {$userid} ({$who})");
    \local_chronifycompliance\ask\details::reset();
    mtrace(sprintf(
        '  Catalogue of names built in %.2f s (then kept 30 minutes)',
        lcc_time(fn() => \local_chronifycompliance\ask\details::catalogue())
    ));
    $times = [];
    foreach ($typed as $text) {
        // As you type: the words so far, then the whole question.
        $words = explode(' ', $text);
        foreach ([max(1, (int) ceil(count($words) / 2)), count($words)] as $n) {
            $times[] = lcc_time(fn() => \local_chronifycompliance\ask\suggest::for(implode(' ', array_slice($words, 0, $n))));
        }
    }
    mtrace('  Suggestions as you type: ' . lcc_stats($times));
    $times = [];
    foreach (array_keys(pool::questions()) as $id) {
        if (!pool::allowed($id, $userid) || pool::questions()[$id]['blanks']) {
            continue;
        }
        $times[] = lcc_time(fn() => \local_chronifycompliance\ask\answerer::answer($id));
    }
    mtrace('  Answers without details: ' . lcc_stats($times));
    foreach (\local_chronifycompliance\dash\gallery::ready() as $key => $dash) {
        $b = new \local_chronifycompliance\dash\briefing($key, $dash['items'], $dash['measures']);
        mtrace(sprintf('  Dashboard %s briefing %.2f s', $key, lcc_time(fn() => $b->export())));
    }
    $t = lcc_time(fn() => \local_chronifycompliance\teacher\block::for_dashboard());
    mtrace(sprintf('  My courses this week %.2f s', $t));
}
\core\cron::setup_user();
