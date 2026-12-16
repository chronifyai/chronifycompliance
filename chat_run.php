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
 * Answer the question waiting at the end of a chat, asked for by the chat page in a request of its own. Uses no login
 * session: the signed run token names the person and the chat, so a slow answer never holds the person's session.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing -- The signed run token identifies the person; no session is used.
define('AJAX_SCRIPT', true);
define('NO_MOODLE_COOKIES', true);

require(__DIR__ . '/../../config.php');

use local_chronifycompliance\ai\chat;

$token = chat::read_run_token(required_param('token', PARAM_RAW_TRIMMED));
$user = $token ? core_user::get_user($token[0]) : null;
if (!$user || $user->deleted || $user->suspended || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    echo json_encode(['status' => 'denied']);
    die;
}
\core\session\manager::set_user($user);
chat::$progress = optional_param('progress', '', PARAM_ALPHANUM);
$context = \local_chronifycompliance\ai\context::current();
core_php_time_limit::raise(chat::DEADLINE + 60);
// The answer is kept even if the page stops waiting; it shows when the chat opens again.
ignore_user_abort(true);
try {
    $out = chat::answer($token[1], $context);
} catch (\Throwable $e) {
    // A failure is written into the chat, so the question never waits for ever.
    $out = chat::failed($token[1], $context, $e->getMessage());
}
echo json_encode(['status' => $out['status']]);
