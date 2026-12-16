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
 * The question builder: pick who, what, where, when and group by, and get the answer Ask gives for it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_chronifycompliance\ask\builder;
use local_chronifycompliance\output\builder_view;

require_login(null, false);
$choice = builder::clean([
    'who' => optional_param('who', '', PARAM_ALPHA),
    'what' => optional_param('what', '', PARAM_ALPHA),
    'where' => optional_param('where', '', PARAM_RAW_TRIMMED),
    'where2' => optional_param('where2', '', PARAM_RAW_TRIMMED),
    'when' => optional_param('when', '', PARAM_ALPHA),
    'by' => optional_param('by', '', PARAM_ALPHA),
]);
$url = new moodle_url('/local/chronifycompliance/builder.php', array_filter($choice));
\local_chronifycompliance\local\page::setup_site(
    $url,
    get_string('ask:build:heading', 'local_chronifycompliance'),
    \local_chronifycompliance\local\page::SCOPED
);
\local_chronifycompliance\local\features::require('ask');
if (optional_param('go', 0, PARAM_BOOL) && ($answer = builder_view::answer_url($choice))) {
    redirect($answer);
}
$PAGE->navbar->add(get_string('ask:build:heading', 'local_chronifycompliance'), $url);

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'ask');
echo $OUTPUT->render(new builder_view($choice, optional_param('morefilter', 0, PARAM_BOOL)));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
