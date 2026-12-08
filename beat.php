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
 * Beat endpoint of time tracking: takes the active seconds a page counted and its signed page token, and keeps them in
 * the buffer. Needs no login session, so idle tabs never keep a session alive: the token, signed with a site secret,
 * names the person and the page. Answers 204 with no content.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing -- The signed page token identifies the person; no session is used.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = optional_param('token', '', PARAM_RAW_TRIMMED);
    $seconds = optional_param('seconds', 0, PARAM_INT);
    $focus = optional_param('focus', 0, PARAM_BOOL);
    if (strlen($token) <= 200) {
        \local_chronifycompliance\local\timetrack::record_beat($token, $seconds, (bool) $focus);
    }
}
http_response_code(204);
