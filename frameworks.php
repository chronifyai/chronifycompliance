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
 * Security and Compliance workspace, Frameworks view: each control of a chosen framework with its Moodle status.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

require_login(null, false);
\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/frameworks.php'),
    get_string('security:view:frameworks', 'local_chronifycompliance')
);
\local_chronifycompliance\local\features::require('frameworks');
require_capability('local/chronifycompliance:viewsitereport', context_system::instance());

$fw = optional_param('fw', '', PARAM_ALPHANUM);
$sort = optional_param('sort', 'status', PARAM_ALPHA);
$url = new moodle_url('/local/chronifycompliance/frameworks.php', array_filter(['fw' => $fw]));
$PAGE->set_url($url);
$PAGE->set_title(get_string('security:view:frameworks', 'local_chronifycompliance'));

// Contact Kanonik: remember the day an email was prepared. The administrator sends it from their own mail app.
if (optional_param('action', '', PARAM_ALPHA) === 'kanonikasked') {
    require_sesskey();
    \local_chronifycompliance\output\kanonik_contact::record_asked();
    echo json_encode(['ok' => true]);
    die();
}

// Mark as reviewed: someone at the organization records that they checked how this revision applies to the site.
$reviewform = [];
if (optional_param('action', '', PARAM_ALPHA) === 'review' && ($framework = \local_chronifycompliance\framework\loader::get($fw))) {
    require_sesskey();
    $reviewform = [
        'name' => trim(optional_param('name', '', PARAM_TEXT)),
        'role' => trim(optional_param('role', '', PARAM_TEXT)),
        'note' => trim(optional_param('note', '', PARAM_TEXT)),
        'checked' => optional_param('checked', 0, PARAM_BOOL),
    ];
    if ($reviewform['name'] === '') {
        $reviewform['nameerror'] = get_string('frameworks:review:namerequired', 'local_chronifycompliance');
    }
    if (!$reviewform['checked']) {
        $reviewform['checkerror'] = get_string('frameworks:review:checkrequired', 'local_chronifycompliance');
    }
    if (empty($reviewform['nameerror']) && empty($reviewform['checkerror'])) {
        \local_chronifycompliance\framework\review_store::record(
            $framework,
            (int) $USER->id,
            $reviewform['name'],
            $reviewform['role'],
            $reviewform['note']
        );
        redirect(
            $url,
            get_string('frameworks:review:saved', 'local_chronifycompliance', $framework->revision),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
} else if (optional_param('review', 0, PARAM_BOOL)) {
    // Without JavaScript the Mark as reviewed link opens the form in the page.
    $reviewform = ['open' => true];
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('security', true, 'frameworks', 'frameworks');
echo $OUTPUT->render(new \local_chronifycompliance\output\frameworks_view(
    $fw,
    $sort,
    $reviewform,
    optional_param('contact', 0, PARAM_BOOL)
));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
