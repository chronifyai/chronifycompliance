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
 * Development only (not in the release ZIP): checks the question pool of Ask (data/questions.json and its strings) and
 * lists any report, check, notification or page no question reaches. Exits with 1 when something is missing.
 *
 *     php local/chronifycompliance/dev/check-questions.php
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Run from the Moodle directory (the plugin folder may be a link).
require(getcwd() . '/config.php');

$problems = \local_chronifycompliance\ask\pool::problems();
$count = count(\local_chronifycompliance\ask\pool::questions());
if ($problems) {
    foreach ($problems as $problem) {
        echo $problem . PHP_EOL;
    }
    echo count($problems) . " problems in {$count} questions." . PHP_EOL;
    exit(1);
}
echo "The question pool is complete: {$count} questions." . PHP_EOL;
