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
 * Development tool: load test of time tracking on a large site.
 *
 * Measures the beat endpoint's work (checking the token and keeping the beat), then simulates a busy site: every
 * minute each active person sends one beat per open tab, and the minute task adds them up. Runs on a day a year
 * ahead so it never touches real data, and removes everything it wrote at the end.
 * Not part of the plugin release.
 *
 * Usage, from the Moodle directory:
 *   php local/chronifycompliance/dev/measure-timetrack.php --users=10000 --minutes=5 --tabs=1.5
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

use local_chronifycompliance\local\timetrack;

[$options] = cli_get_params(['users' => 10000, 'minutes' => 5, 'tabs' => 1.5, 'endpoint' => 2000]);
$users = max(1, (int) $options['users']);
$minutes = max(1, (int) $options['minutes']);
$tabs = max(1.0, (float) $options['tabs']);

$userids = $DB->get_fieldset_sql("SELECT id FROM {user} WHERE deleted = 0 AND id > 2 ORDER BY id", [], 0, $users);
$courseids = $DB->get_fieldset_sql("SELECT id FROM {course} WHERE id > 1 ORDER BY id", [], 0, 300) ?: [0];
if (count($userids) < $users) {
    cli_error('The site has only ' . count($userids) . ' people.');
}
if ($DB->count_records(timetrack::TABLE_BEAT)) {
    cli_error('The beat buffer is not empty: let the minute task run first.');
}
$start = get_config('local_chronifycompliance', 'timetrackstart');
$base = usergetmidnight(time() + 400 * DAYSECS) + 10 * HOURSECS;
$day = timetrack::day($base);
$maxsession = (int) $DB->get_field_sql("SELECT MAX(id) FROM {" . timetrack::TABLE_SESSION . "}");

// 1. The endpoint's work per beat.
$n = (int) $options['endpoint'];
$tokens = [];
for ($i = 0; $i < $n; $i++) {
    $tokens[] = timetrack::token((int) $userids[$i % count($userids)], (int) $courseids[$i % count($courseids)], 0, 'course');
}
$t = microtime(true);
foreach ($tokens as $token) {
    timetrack::record_beat($token, 60, true);
}
$each = (microtime(true) - $t) / max(1, $n);
$DB->delete_records(timetrack::TABLE_BEAT);
cli_writeln(sprintf(
    'Endpoint work: %d beats, %.2f ms each, about %d beats a second on one PHP worker.',
    $n,
    $each * 1000,
    $each > 0 ? (int) (1 / $each) : 0
));

// 2. A busy site, minute by minute.
$flushes = [];
$perminute = (int) round($users * $tabs);
for ($m = 0; $m < $minutes; $m++) {
    $rows = [];
    for ($i = 0; $i < $perminute; $i++) {
        $user = $userids[$i % $users];
        $tab = intdiv($i, $users);
        $rows[] = ['userid' => $user, 'courseid' => (int) $courseids[($user + $tab) % count($courseids)], 'cmid' => 0,
            'kind' => 'course', 'seconds' => 60, 'focus' => (int) ($tab === 0), 'timecreated' => $base + $m * 60 + ($i % 50)];
    }
    $DB->insert_records(timetrack::TABLE_BEAT, $rows);
    $t = microtime(true);
    $count = 0;
    do {
        $added = timetrack::flush();
        $count += $added;
    } while ($added);
    $flushes[] = microtime(true) - $t;
    cli_writeln(sprintf('Minute %d: %d beats added up in %.1f s.', $m + 1, $count, end($flushes)));
}
$rowsday = $DB->count_records(timetrack::TABLE_DAY, ['day' => $day]);
cli_writeln(sprintf(
    '%d people, %.1f tabs each: %d beats a minute. Minute task: median %.1f s, slowest %.1f s. %d daily rows.',
    $users,
    $tabs,
    $perminute,
    (function ($a) {
        sort($a);
        return $a[intdiv(count($a), 2)];
    })($flushes),
    max($flushes),
    $rowsday
));

// Clean up.
$DB->delete_records(timetrack::TABLE_DAY, ['day' => $day]);
$DB->delete_records_select(timetrack::TABLE_SESSION, 'id > :max', ['max' => $maxsession]);
set_config('timetrackstart', $start === false ? null : $start, 'local_chronifycompliance');
cli_writeln('Removed the test rows.');
