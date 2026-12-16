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
 * Ask words: the site's own phrasings (residents means learners) and the pairings Ask learned from use.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_chronifycompliance\ask\learned;
use local_chronifycompliance\output\askwords_view;

require_login(null, false);
$url = askwords_view::url();
\local_chronifycompliance\local\page::setup_site(
    $url,
    get_string('ask:words:title', 'local_chronifycompliance'),
    'moodle/site:config'
);
\local_chronifycompliance\local\features::require('ask');
$component = 'local_chronifycompliance';

if (data_submitted() && confirm_sesskey() && ($word = trim(optional_param('word', '', PARAM_TEXT))) !== '') {
    learned::set_word($word, optional_param('means', '', PARAM_TEXT));
    redirect($url, get_string('ask:words:saved', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}
if (($remove = optional_param('remove', '', PARAM_TEXT)) !== '') {
    require_sesskey();
    learned::delete_word($remove);
    redirect($url, get_string('ask:words:removed', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}
if (($forget = optional_param('forget', '', PARAM_ALPHANUM)) !== '') {
    require_sesskey();
    learned::forget($forget === 'all' ? null : (int) $forget);
    redirect($url, get_string('ask:words:forgotten', $component), null, \core\output\notification::NOTIFY_SUCCESS);
}

$PAGE->navbar->add(get_string('ask:words:title', $component), $url);
echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'ask');
echo $OUTPUT->render(new askwords_view());
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
