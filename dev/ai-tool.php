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
 * Call one of Chronify's tools as a person and print what the model would receive, with the time it took. With no
 * tool, list the tools the person gets. Run from the Moodle directory:
 *
 *     php local/chronifycompliance/dev/ai-tool.php --user=2 [--tool=course_summary] [--args='{"course":5}'] [--nonames]
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(
    ['user' => 2, 'tool' => '', 'args' => '{}', 'nonames' => false, 'help' => false],
    ['h' => 'help']
);
if ($options['help']) {
    echo "php local/chronifycompliance/dev/ai-tool.php --user=2 [--tool=name] [--args='{\"course\":5}'] [--nonames]\n";
    exit(0);
}

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\toolbox;

\core\cron::setup_user(\core_user::get_user((int) $options['user'], '*', MUST_EXIST));
$context = context::current(null, $options['nonames'] ? false : null);
if ($options['tool'] === '') {
    foreach (toolbox::for_context($context) as $name => $tool) {
        echo str_pad($name, 24) . $tool->area() . "\n";
    }
    exit(0);
}
$args = json_decode((string) $options['args'], true);
if (!is_array($args)) {
    cli_error('--args must be a JSON object.');
}
$start = microtime(true);
$result = toolbox::call((string) $options['tool'], $args, $context);
$seconds = microtime(true) - $start;
echo json_encode($result->to_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
$json = json_encode($result->to_array());
printf("%.3f s, %d characters (about %d tokens)\n", $seconds, strlen($json), (int) ceil(strlen($json) / 4));
