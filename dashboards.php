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
 * Dashboards: the gallery of ready made dashboards and the person's own, one dashboard, and saving from Ask.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_chronifycompliance\ask\builder;
use local_chronifycompliance\ask\pool;
use local_chronifycompliance\dash\gallery;
use local_chronifycompliance\dash\store;
use local_chronifycompliance\output\dash_gallery;
use local_chronifycompliance\output\dash_view;

require_login(null, false);
$component = 'local_chronifycompliance';
$id = optional_param('id', 0, PARAM_INT);
$ready = optional_param('ready', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$editing = optional_param('edit', 0, PARAM_BOOL);
$url = new moodle_url(dash_gallery::URL, array_filter(['id' => $id, 'ready' => $ready]));
\local_chronifycompliance\local\page::setup_site(
    $url,
    get_string('dash:gallery:heading', $component),
    \local_chronifycompliance\local\page::SCOPED
);
$userid = (int) $USER->id;

// Save an answer of Ask as a new dashboard.
if ($action === 'save') {
    require_sesskey();
    $q = required_param('q', PARAM_ALPHANUM);
    if (!pool::allowed($q)) {
        throw new required_capability_exception(
            context_system::instance(),
            'local/chronifycompliance:viewsitereport',
            'nopermissions',
            ''
        );
    }
    $details = builder::from_values(optional_param_array('d', [], PARAM_RAW));
    $name = pool::text($q);
    foreach ($details as $blank => $d) {
        $name = str_replace('{' . $blank . '}', $d['label'], $name);
    }
    $newid = store::create($userid, rtrim($name, '?'), [['q' => $q, 'd' => $details]]);
    redirect(
        new moodle_url(dash_gallery::URL, ['id' => $newid]),
        get_string('dash:savedmessage', $component),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
// Copy a ready made dashboard to make it the person's own.
if ($action === 'copy') {
    require_sesskey();
    $dash = gallery::ready()[$ready] ?? null;
    if (!$dash) {
        throw new moodle_exception('invalidparameter');
    }
    $newid = store::create($userid, get_string('dash:ready:' . $ready, $component), $dash['items'], $ready);
    redirect(
        new moodle_url(dash_gallery::URL, ['id' => $newid]),
        get_string('dash:savedmessage', $component),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
if ($id && in_array($action, ['rename', 'remove'], true)) {
    require_sesskey();
    if ($action === 'rename') {
        store::rename($id, $userid, required_param('name', PARAM_TEXT));
    } else {
        store::remove_item($id, $userid, required_param('item', PARAM_INT));
    }
    redirect(new moodle_url(dash_gallery::URL, ['id' => $id, 'edit' => 1]));
}
if ($id && $action === 'delete') {
    require_sesskey();
    $dash = store::get($id, $userid);
    if ($dash && !optional_param('confirm', 0, PARAM_BOOL)) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('dash:delete:question', $component, format_string($dash->name)),
            new moodle_url(dash_gallery::URL, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
            new moodle_url(dash_gallery::URL, ['id' => $id])
        );
        echo $OUTPUT->footer();
        die();
    }
    store::delete($id, $userid);
    redirect(
        new moodle_url(dash_gallery::URL, ['tab' => gallery::YOURS]),
        get_string('dash:deleted', $component),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->navbar->add(get_string('dash:gallery:heading', $component), new moodle_url(dash_gallery::URL));
if ($id) {
    $dash = store::get($id, $userid);
    if (!$dash) {
        throw new moodle_exception('invalidparameter');
    }
    $view = new dash_view(format_string($dash->name), $dash->items, gallery::YOURS, $id, '', $editing);
} else if ($ready !== '') {
    $dash = gallery::ready()[$ready] ?? null;
    if (!$dash) {
        throw new moodle_exception('invalidparameter');
    }
    $view = new dash_view(get_string('dash:ready:' . $ready, $component), $dash['items'], $dash['role'], 0, $ready);
} else {
    $view = new dash_gallery(optional_param('tab', '', PARAM_ALPHA));
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('reports', true, 'reports');
echo $OUTPUT->render($view);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
