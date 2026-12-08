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
 * Development tool: add data for the Stage M reports AI usage, Accessibility and Overdue training to the large test
 * site made by seed-large-site.php and seed-large-extras.php, to measure their datasets and pages: AI actions with
 * their text action rows (no real prompts), Accessibility toolkit results for every course, and three required
 * courses on the Required training page. PostgreSQL only. Not part of the plugin release.
 *
 * Usage, from the Moodle directory (under a minute for the defaults):
 *   php local/chronifycompliance/dev/seed-large-stagem.php [--aiactions=200000]
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['aiactions' => 200000]);
if ($DB->get_dbfamily() !== 'postgres') {
    cli_error('This tool needs PostgreSQL.');
}
$start = microtime(true);
$say = fn(string $text) => mtrace(sprintf('%5ds  %s', round(microtime(true) - $start), $text));
$p = $CFG->prefix;
$now = time();
$count = (int) $options['aiactions'];

if ($DB->get_manager()->table_exists('ai_action_register')) {
    // Text actions with token counts, then the register: 90 days, people and courses at random, 4% failed.
    $DB->execute("INSERT INTO {$p}ai_action_generate_text (prompt, responseid, fingerprint, generatedcontent, finishreason,
                         prompttokens, completiontoken)
                  SELECT 'seed', 'seed' || g, '', 'seed', 'stop', 50 + (g % 400), 100 + (g % 900)
                    FROM generate_series(1, {$count}) g");
    $first = (int) $DB->get_field_sql("SELECT MAX(id) FROM {ai_action_generate_text}") - $count + 1;
    $DB->execute("INSERT INTO {$p}ai_action_register (actionname, actionid, success, userid, contextid, provider, errorcode,
                         errormessage, timecreated, timecompleted)
                  SELECT CASE WHEN g % 4 = 0 THEN 'summarise_text' ELSE 'generate_text' END, {$first} + g - 1,
                         CASE WHEN g % 25 = 0 THEN 0 ELSE 1 END,
                         u.id, ctx.id, CASE WHEN g % 3 = 0 THEN 'aiprovider_azureai' ELSE 'aiprovider_openai' END,
                         CASE WHEN g % 25 = 0 THEN 429 ELSE 0 END,
                         CASE WHEN g % 25 = 0 THEN 'Rate limit reached' ELSE NULL END,
                         {$now} - (g % 90) * 86400 - (g % 86400), {$now} - (g % 90) * 86400 - (g % 86400)
                    FROM generate_series(1, {$count}) g
                    JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY id) AS n FROM {$p}user WHERE deleted = 0) u
                         ON u.n = 1 + (g::bigint * 7919) % (SELECT COUNT(1) FROM {$p}user WHERE deleted = 0)
                    JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY id) AS n FROM {$p}context WHERE contextlevel = 50) ctx
                         ON ctx.n = 1 + (g::bigint * 104729) % (SELECT COUNT(1) FROM {$p}context WHERE contextlevel = 50)");
    $say("{$count} AI actions");
}

if ($DB->get_manager()->table_exists('tool_brickfield_summary')) {
    $DB->execute("DELETE FROM {$p}tool_brickfield_summary");
    $DB->execute("DELETE FROM {$p}tool_brickfield_cache_acts");
    $kinds = implode(', ', array_map(fn($i) => "errorschecktype{$i}, failedchecktype{$i}, percentchecktype{$i}", range(1, 7)));
    $values = implode(', ', array_map(fn($i) => "(c.id * {$i} * 7) % 40, (c.id * {$i}) % 5, 0", range(1, 7)));
    $DB->execute("INSERT INTO {$p}tool_brickfield_summary (courseid, status, activities, activitiespassed, activitiesfailed,
                         {$kinds})
                  SELECT c.id, 1, 10 + c.id % 50, 0, c.id % 9, {$values} FROM {$p}course c WHERE c.id <> " . SITEID);
    foreach (['mod_page', 'mod_book', 'mod_label', 'mod_forum', 'mod_assign'] as $i => $component) {
        $DB->execute("INSERT INTO {$p}tool_brickfield_cache_acts (courseid, status, component, totalactivities,
                             failedactivities, passedactivities, errorcount)
                      SELECT c.id, 1, '{$component}', 5 + c.id % 10, (c.id + {$i}) % 4, 0, 0
                        FROM {$p}course c WHERE c.id <> " . SITEID);
    }
    set_config('enableaccessibilitytools', 1);
    $say('Accessibility results for every course');
}

// Required training: the three largest courses, due 30 days after enrolment.
$largest = $DB->get_fieldset_sql("SELECT e.courseid FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                GROUP BY e.courseid ORDER BY COUNT(1) DESC", [], 0, 3);
\local_chronifycompliance\local\required::set(array_fill_keys(array_map('intval', array_slice($largest, 0, 3)), ['days' => 30]));
$say('Three required courses');
