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
 * Features, under Data processing: turn whole sections of the menu, and the features inside them, on or off.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\local\features;
use local_chronifycompliance\output\features_view;

require(__DIR__ . '/../../config.php');

require_login(null, false);
$component = 'local_chronifycompliance';
$url = features_view::url();
\local_chronifycompliance\local\page::setup_site($url, get_string('features:title', $component), features::CAPABILITY);

$action = optional_param('action', '', PARAM_ALPHA);
$confirm = null;
if ($action !== '') {
    require_sesskey();
    $ticked = optional_param_array('on', [], PARAM_ALPHANUMEXT);
    if ($action === 'allon') {
        $changes = features_view::posted(array_merge(features::SECTIONS, ...array_values(features::FEATURES)));
    } else if ($action === 'turnon') {
        // From a page that is off: the feature, its section and what it needs.
        $key = required_param('key', PARAM_ALPHANUMEXT);
        $group = features::group_of($key);
        $changes = [$key => true];
        if ($group && $group !== features::EVERYWHERE) {
            $changes[$group] = true;
        }
        foreach (features::NEEDS[$key] ?? [] as $need) {
            $changes[$need] = true;
        }
    } else {
        $changes = features_view::posted($ticked);
    }
    // Turning a section off asks first, unless this is the answer.
    if ($action === 'save' && features_view::sections_turned_off($changes)) {
        $confirm = $changes;
    } else {
        $changed = features::set($changes);
        $back = $action === 'turnon' && features::is_section($key) ? new moodle_url(features::PAGES[$key]) : $url;
        redirect(
            $back,
            get_string($changed ? 'features:saved' : 'features:nochange', $component),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

echo $OUTPUT->header();
echo \local_chronifycompliance\local\page::open('data', true, 'features', 'features');
echo $OUTPUT->render(new features_view($confirm));
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
