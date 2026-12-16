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
 * Evidence export of a framework: PDF or CSV of each control, its status and the checks behind it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\framework\evidence_export;
use local_chronifycompliance\output\frameworks_view;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

require_login();
$context = context_system::instance();
require_capability('local/chronifycompliance:viewsitereport', $context);
\local_chronifycompliance\local\features::require('frameworks');
$fw = required_param('fw', PARAM_ALPHANUM);
$format = optional_param('format', 'pdf', PARAM_ALPHA) === 'csv' ? 'csv' : 'pdf';
$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/chronifycompliance/frameworkexport.php', ['fw' => $fw, 'format' => $format]));

$framework = frameworks_view::get_chosen()[$fw] ?? null;
if (!$framework) {
    throw new moodle_exception('export:notchosen', 'local_chronifycompliance');
}
\core\session\manager::write_close();
$export = new evidence_export($framework);
if ($format === 'csv') {
    send_file($export->get_csv(), $export->get_filename() . '.csv', 0, 0, true, true, 'text/csv');
} else {
    send_file($export->get_pdf(), $export->get_filename() . '.pdf', 0, 0, true, true, 'application/pdf');
}
