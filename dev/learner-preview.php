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
 * Development only (not in the release ZIP): a learner report board's tab drawn by the plugin with the board's sample
 * values (dev/design/fixtures/LR*.json, the template context), for dev/design-check.py.
 *
 * Open /local/chronifycompliance/dev/learner-preview.php?board=LRSummaryV as an administrator.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

require_login(null, false);
require_capability('moodle/site:config', context_system::instance());
$board = required_param('board', PARAM_ALPHANUM);
$file = __DIR__ . '/design/fixtures/' . $board . '.json';
if (!is_readable($file)) {
    throw new moodle_exception('invalidparameter');
}
$context = json_decode(file_get_contents($file), true);

\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/dev/learner-preview.php', ['board' => $board]),
    get_string('learnerreport:title', 'local_chronifycompliance')
);
// Boards drawn before Ask have no Ask strip; Ask boards set ask and what was typed.
\local_chronifycompliance\local\page::$ask = !empty($context['ask']);
$_GET['q'] = $context['typed'] ?? '';
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open(
    $context['active'] ?? 'reports',
    $context['sidemenu'] ?? true,
    $context['help'] ?? null
);
echo $OUTPUT->render_from_template($context['template'] ?? 'local_chronifycompliance/learner_person', $context);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
