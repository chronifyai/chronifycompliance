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
 * Development only: a chat with Chronify on this site, with replies recorded here instead of sent to AI, so the chat,
 * its report snapshots and the report beside the chat can be seen and screenshotted without a key. The figures come
 * from the real tools. Turns AI on with a placeholder key. Run from the Moodle directory:
 *
 *     php local/chronifycompliance/dev/seed-ai-chat.php [--user=2]
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/local/chronifycompliance/tests/classes/fake_connection.php');

use local_chronifycompliance\ai\chat;
use local_chronifycompliance\ai\connection;
use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\settings;
use local_chronifycompliance\ai\toolbox;
use local_chronifycompliance\tests\fake_connection;

[$options] = cli_get_params(['user' => 2, 'help' => false], ['h' => 'help']);
if ($options['help']) {
    echo "php local/chronifycompliance/dev/seed-ai-chat.php [--user=2]\n";
    exit(0);
}
\core\cron::setup_user(\core_user::get_user((int) $options['user'], '*', MUST_EXIST));
if (!settings::get('aiapikey')) {
    settings::set(['aiapikey' => 'dev-placeholder']);
}
settings::set(['aienabled' => 1]);
$context = context::current();

$courses = toolbox::call('find_course', ['limit' => 200], $context)->rows;
usort($courses, fn($a, $b) => $b['learners'] <=> $a['learners']);
$top = array_slice($courses, 0, 6);
$first = $top[0];
$learners = array_sum(array_column($top, 'learners'));
$summary = toolbox::call('course_summary', ['course' => $first['course_id']], $context)->figures;

fake_connection::reset();
$fake = new fake_connection([
    fake_connection::calls(['find_course' => ['limit' => 200]]),
    fake_connection::text(json_encode([
        'text' => "{$first['course']} has the most learners: {$first['learners']}. Next is {$top[1]['course']} with "
            . "{$top[1]['learners']}. Altogether your courses have {$learners} learners.",
        'report' => ['title' => 'Learners in your courses', 'call' => 'c1', 'figures' => ['courses_found'],
            'columns' => ['course', 'category', 'learners', 'start', 'end'], 'chart' => 'learners'],
        'next' => ['text' => "I would start with {$first['course']}: it has the most learners.",
            'actions' => [['label' => 'Open ' . $first['course'],
                'url' => context::url('course.php', ['id' => $first['course_id']])]]],
        'followups' => ['Yes, ' . $first['course'] . ' in detail', 'Who is overdue?', 'What should I fix first?'],
    ])),
]);
connection::set_double($fake);
$out = chat::ask(null, 'how many learners are in my courses?', $context);

$fake->replies = [
    fake_connection::calls(['course_summary' => ['course' => $first['course_id']]]),
    fake_connection::calls(['course_learners' => ['course' => $first['course_id'], 'status' => 'stuck', 'limit' => 20]]),
    fake_connection::text(json_encode([
        'text' => "{$first['course']} has {$summary['learners']} learners and {$summary['completed']} have completed. "
            . "{$summary['stuck']} are stuck, most at {$summary['most_stuck_at']}. Completion is up 12 points since last term.",
        'report' => ['title' => $first['course'] . ' in detail', 'call' => 'c3',
            'columns' => ['person', 'status', 'progress_percent', 'last_access', 'stopped_at']],
        'next' => ['text' => "Look at {$summary['most_stuck_at']} with the teacher.", 'actions' => []],
        'followups' => ['Who is overdue?', 'Compare with last term'],
    ])),
];
$second = chat::ask($out['conv'], 'Yes, ' . $first['course'] . ' in detail', $context);
$url = new moodle_url('/local/chronifycompliance/chat.php', ['conv' => $out['conv']]);
echo "Chat " . $out['conv'] . ": " . $url->out(false) . "\n";
