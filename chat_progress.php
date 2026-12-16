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
 * What Chronify is doing while it answers, and whether the answer is there, read by the chat page every few seconds.
 * Uses no login session: the signed run token names the person and the chat.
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
if (!$token) {
    http_response_code(403);
    echo json_encode(null);
    die;
}
[$userid, $convid] = $token;
$progress = chat::progress($userid, optional_param('progress', '', PARAM_ALPHANUM));
// Done: the chat's question has its answer (the page then opens it).
$done = $DB->record_exists(chat::CONV, ['id' => $convid, 'userid' => $userid]) && !chat::waiting($convid);
echo json_encode(['text' => $progress['text'] ?? null, 'age' => $progress ? max(0, time() - (int) $progress['time']) : null,
    'done' => $done]);
