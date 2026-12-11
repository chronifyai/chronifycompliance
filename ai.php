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
 * Connect AI and What was sent, under Data processing: how Chronify reaches the connected AI, and every request.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\ai\connection;
use local_chronifycompliance\ai\settings;
use local_chronifycompliance\ai\usage;
use local_chronifycompliance\output\ai_view;

require(__DIR__ . '/../../config.php');

require_login(null, false);
$tab = optional_param('tab', ai_view::CONNECT, PARAM_ALPHA);
$url = ai_view::url($tab);
\local_chronifycompliance\local\page::setup_site($url, get_string(
    'ai:tab:' . ($tab === ai_view::LOG ? 'log' : 'connect'),
    'local_chronifycompliance'
));
$context = context_system::instance();
require_capability('local/chronifycompliance:manageai', $context);
$component = 'local_chronifycompliance';

$test = null;
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && $tab === ai_view::CONNECT) {
    require_sesskey();
    $number = fn(string $name) => (int) str_replace([',', '.', ' '], '', optional_param($name, '', PARAM_RAW_TRIMMED));
    $values = [
        'aiprovider' => optional_param('aiprovider', (string) settings::get('aiprovider'), PARAM_ALPHA),
        'aiapikey' => optional_param('aiapikey', '', PARAM_RAW_TRIMMED),
        'aimodel' => optional_param('aimodel', '', PARAM_TEXT),
        \local_chronifycompliance\ai\context::SENDNAMES => optional_param('aisendnames', 0, PARAM_BOOL),
        'aiperday' => $number('aiperday'),
        'aimonthtokens' => $number('aimonthtokens'),
        'aikeepdays' => $number('aikeepdays'),
        'aipreparedreads' => optional_param('aipreparedreads', 0, PARAM_BOOL),
        'aiqueries' => optional_param('aiqueries', 0, PARAM_BOOL),
        'aibriefing' => optional_param('aibriefing', 0, PARAM_BOOL),
    ];
    if (!in_array($values['aiprovider'], connection::ALL, true)) {
        $values['aiprovider'] = connection::ANTHROPIC;
    }
    if ($values['aiprovider'] === connection::OPENAI && $values['aimodel'] === '') {
        // OpenAI has no model to fall back on: take the newest general one the key can use.
        $key = $values['aiapikey'] !== '' ? $values['aiapikey'] : (string) settings::get('aiapikey');
        $values['aimodel'] = $key !== '' ? (string) \local_chronifycompliance\ai\providers\openai::default_model($key) : '';
    }
    settings::set($values);
    // The Model list shows what this key can use.
    connection::remember_models();
    if ($action === 'test') {
        $connection = connection::for_site();
        if (!$connection) {
            $openai = settings::get('aiprovider') === connection::OPENAI && (string) settings::get('aiapikey') !== '';
            $why = get_string($openai ? 'ai:needmodel' : 'ai:needkey', $component);
            $test = ['ok' => false, 'text' => get_string('ai:test:fail', $component, $why)];
        } else {
            $start = microtime(true);
            $reply = $connection->test();
            $seconds = round(microtime(true) - $start, 1);
            usage::record(['userid' => $USER->id, 'kind' => usage::TEST, 'provider' => $connection->id(),
                'model' => $connection->model(), 'tokensin' => $reply->tokensin, 'tokensout' => $reply->tokensout,
                'status' => $reply->stop === \local_chronifycompliance\ai\reply::ERROR ? 'error' : 'ok', 'error' => $reply->error]);
            $test = $reply->stop === \local_chronifycompliance\ai\reply::ERROR
                ? ['ok' => false, 'text' => get_string('ai:test:fail', $component, $reply->error)]
                : ['ok' => true, 'text' => get_string('ai:test:ok', $component, format_float($seconds, 1))];
        }
    } else {
        $message = get_string('ai:saved', $component);
        $type = \core\output\notification::NOTIFY_SUCCESS;
        if ($action === 'on') {
            if (connection::for_site()) {
                set_config('aienabled', 1, $component);
                $message = get_string('ai:turnedon', $component);
            } else {
                $message = get_string('ai:needkey', $component);
                $type = \core\output\notification::NOTIFY_WARNING;
            }
        } else if ($action === 'off') {
            set_config('aienabled', 0, $component);
            $message = get_string('ai:turnedoff', $component);
        }
        redirect($url, $message, null, $type);
    }
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('ai:tab:' . ($tab === ai_view::LOG ? 'log' : 'connect'), $component));
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('data', true, 'connectai', $tab === ai_view::LOG ? 'ailog' : 'connectai');
echo $OUTPUT->render(new ai_view($tab, $test, optional_param('page', 0, PARAM_INT)));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
