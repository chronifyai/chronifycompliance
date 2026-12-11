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
 * Ask Chronify: chats that answer questions with AI from the plugin's data, within what the person may see.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\ai\chat;
use local_chronifycompliance\ai\settings;
use local_chronifycompliance\output\chat_view;

require(__DIR__ . '/../../config.php');

require_login(null, false);
$convid = optional_param('conv', 0, PARAM_INT);
$reportid = optional_param('report', 0, PARAM_INT);
$url = chat_view::url($convid, $reportid);
\local_chronifycompliance\local\page::setup_site($url, get_string('nav:chat', 'local_chronifycompliance'));
\local_chronifycompliance\local\scope::require_any();
$component = 'local_chronifycompliance';

$explain = optional_param('explain', 0, PARAM_INT);
$section = optional_param('section', '', PARAM_ALPHA);
if (($explain || $section !== '') && settings::can_ask()) {
    // Explain and fix: from a problem, Do these first, or Explain all criticals on a section's dashboard.
    require_sesskey();
    core_php_time_limit::raise(chat::MAX_ROUNDS * \local_chronifycompliance\ai\connection::TIMEOUT);
    // The answer is kept even if the browser or the web server stops waiting; it shows when the chat opens again.
    ignore_user_abort(true);
    // Other pages, and the progress line of this one, keep working while Chronify answers.
    chat::$progress = optional_param('progress', '', PARAM_ALPHANUM);
    \core\session\manager::write_close();
    $out = chat::explain($explain, $section, \local_chronifycompliance\ai\context::current());
    $plan = 0;
    foreach (array_reverse(chat::messages($out['conv'])) as $m) {
        if (!empty($m->blocks['plan'])) {
            $plan = (int) $m->id;
            break;
        }
    }
    // The plan opens beside the chat.
    redirect(chat_view::url($out['conv'], $plan));
}

$read = optional_param('read', '', PARAM_ALPHA);
if (($read === 'allow' || $read === 'notnow') && settings::can_ask()) {
    // The person's choice on a prepared read card.
    require_sesskey();
    core_php_time_limit::raise(chat::MAX_ROUNDS * \local_chronifycompliance\ai\connection::TIMEOUT);
    // The answer is kept even if the browser or the web server stops waiting; it shows when the chat opens again.
    ignore_user_abort(true);
    // Other pages, and the progress line of this one, keep working while Chronify answers.
    chat::$progress = optional_param('progress', '', PARAM_ALPHANUM);
    \core\session\manager::write_close();
    $out = chat::resume(required_param('msg', PARAM_INT), $read === 'allow', \local_chronifycompliance\ai\context::current());
    redirect(new moodle_url(chat_view::url($out['conv']), null, 'lcc-chat-end'));
}

$question = optional_param('q', '', PARAM_TEXT);
if ($question !== '' && settings::can_ask()) {
    // From the reply box (a post) or from Ask Chronify in the Ask box (a link carrying the session key).
    require_sesskey();
    core_php_time_limit::raise(chat::MAX_ROUNDS * \local_chronifycompliance\ai\connection::TIMEOUT);
    // The answer is kept even if the browser or the web server stops waiting; it shows when the chat opens again.
    ignore_user_abort(true);
    // Other pages, and the progress line of this one, keep working while Chronify answers.
    chat::$progress = optional_param('progress', '', PARAM_ALPHANUM);
    \core\session\manager::write_close();
    $out = chat::ask($convid ?: null, $question, \local_chronifycompliance\ai\context::current());
    redirect(new moodle_url(chat_view::url($out['conv']), null, 'lcc-chat-end'));
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('nav:chat', $component));
\local_chronifycompliance\local\page::$ask = false;
echo $OUTPUT->header();
if (!settings::can_ask()) {
    echo \local_chronifycompliance\local\page::open('chat', true, 'askchronify');
    echo $OUTPUT->render_from_template('local_chronifycompliance/ai_chat_off', [
        'connecturl' => has_capability('local/chronifycompliance:manageai', context_system::instance())
            ? (new moodle_url('/local/chronifycompliance/ai.php'))->out(false) : null,
        'askurl' => (new moodle_url('/local/chronifycompliance/index.php'))->out(false),
    ]);
} else {
    $view = new chat_view((int) $USER->id, $convid, $reportid);
    echo \local_chronifycompliance\local\page::open('chat', !$view->split(), 'askchronify');
    echo $OUTPUT->render($view);
    $PAGE->requires->js_call_amd('local_chronifycompliance/chat', 'init', ['[data-region="ai-chat"]']);
    // A fix plan's single problem previews its fix as on its own card.
    $PAGE->requires->js_call_amd('local_chronifycompliance/course_report', 'init', ['[data-region="ai-chat"]']);
}
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
