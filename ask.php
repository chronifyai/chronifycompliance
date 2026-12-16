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
 * Ask: suggestions as you type, the answer to a question, or the closest questions when nothing fits. No AI: what was
 * typed is matched against the question pool and answered from the plugin's own data.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_chronifycompliance\ask\learned;
use local_chronifycompliance\ask\suggest;

require_login(null, false);
$typed = \core_text::substr(trim(optional_param('q', '', PARAM_TEXT)), 0, 200);
$id = optional_param('id', '', PARAM_ALPHANUM);
// Asked from This course this week: the question is about that course.
$courseid = optional_param('c', 0, PARAM_INT);
if ($courseid && $typed !== '' && \local_chronifycompliance\teacher\block::can_see_course($courseid)) {
    $coursename = format_string(
        (string) $DB->get_field('course', 'fullname', ['id' => $courseid]),
        true,
        ['context' => context_course::instance($courseid)]
    );
    if ($coursename !== '' && !str_contains(core_text::strtolower($typed), core_text::strtolower($coursename))) {
        $typed = core_text::substr($typed . ' ' . get_string('ask:incourse', 'local_chronifycompliance', $coursename), 0, 200);
    }
}
// Details given with a question by the question builder or a dashboard: d[blank] = value, checked against the view.
$given = $id !== '' ? \local_chronifycompliance\ask\builder::from_values(optional_param_array('d', [], PARAM_RAW)) : [];
if ($typed === '' && $id !== '' && isset(\local_chronifycompliance\ask\pool::questions()[$id])) {
    $typed = \local_chronifycompliance\ask\pool::text($id);
}

// Suggestions as you type.
if (optional_param('suggest', 0, PARAM_BOOL)) {
    require_sesskey();
    \local_chronifycompliance\local\scope::require_any();
    \core\session\manager::write_close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(suggest::for($typed));
    die();
}

$url = new moodle_url('/local/chronifycompliance/ask.php', array_filter(['q' => $typed, 'id' => $id])
    + \local_chronifycompliance\output\ask_view::detail_params($given));
\local_chronifycompliance\local\page::setup_site(
    $url,
    get_string('ask:title', 'local_chronifycompliance'),
    \local_chronifycompliance\local\page::SCOPED
);
\local_chronifycompliance\local\features::require('ask');
if ($typed === '') {
    redirect(new moodle_url('/local/chronifycompliance/index.php'));
}
// A suggestion chosen for what was typed: Ask learns the pairing (the words, the question and a count, no names).
if ($id !== '' && optional_param('pick', 0, PARAM_BOOL)) {
    learned::learn($typed, $id);
    \local_chronifycompliance\ask\recent::add($typed, $id);
    redirect($url);
}
if ($id !== '') {
    \local_chronifycompliance\ask\recent::add($typed, $id);
}
$PAGE->navbar->add(get_string('ask:title', 'local_chronifycompliance'), $url);

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'ask');
echo $OUTPUT->render(new \local_chronifycompliance\output\ask_view($typed, $id, $given));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
