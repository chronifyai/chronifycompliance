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
 * Development tool: add enrolments, files, SCORM tracking and task log rows to the large seed site, for the
 * data layer measurements of step E1. Run seed-large-site.php first.
 *
 * PostgreSQL only (uses generate_series). Not part of the plugin release.
 *
 * Usage, from the Moodle directory:
 *   php local/chronifycompliance/dev/seed-large-extras.php --enrolments=1000000 --files=500000 --scorms=300 \
 *       --attempts=200000 --tasks=200000
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['enrolments' => 1000000, 'files' => 500000, 'scorms' => 300, 'attempts' => 200000,
    'tasks' => 200000, 'days' => 90]);
if ($DB->get_dbfamily() !== 'postgres') {
    cli_error('This tool needs PostgreSQL.');
}
$start = microtime(true);
$elapsed = fn() => round(microtime(true) - $start) . 's';
$firstuser = (int) $DB->get_field_sql("SELECT MIN(id) FROM {user} WHERE username LIKE 'seed%'");
$users = (int) $DB->get_field_sql("SELECT MAX(id) FROM {user} WHERE username LIKE 'seed%'") - $firstuser + 1;
$courseids = $DB->get_fieldset_sql("SELECT id FROM {course} WHERE shortname LIKE 'seed%' ORDER BY id");
if (!$firstuser || !$courseids) {
    cli_error('Run seed-large-site.php first.');
}
$now = time();

// One manual enrolment instance per seed course, then enrolments of random seed users (duplicates skipped).
$DB->execute("INSERT INTO {enrol} (enrol, status, courseid, sortorder, timecreated, timemodified)
              SELECT 'manual', 0, c.id, 0, :now, :now2 FROM {course} c
               WHERE c.shortname LIKE 'seed%' AND NOT EXISTS (SELECT 1 FROM {enrol} e WHERE e.courseid = c.id
                                                               AND e.enrol = 'manual')",
    ['now' => $now, 'now2' => $now]);
$enrolids = $DB->get_fieldset_sql("SELECT e.id FROM {enrol} e JOIN {course} c ON c.id = e.courseid
                                    WHERE e.enrol = 'manual' AND c.shortname LIKE 'seed%' ORDER BY e.id");
$DB->execute("INSERT INTO {user_enrolments} (status, enrolid, userid, timestart, timeend, modifierid, timecreated,
                                             timemodified)
              SELECT DISTINCT ON (enrolid, userid) CASE WHEN random() < 0.05 THEN 1 ELSE 0 END, enrolid, userid, 0,
                     CASE WHEN random() < 0.1 THEN :ended ELSE 0 END, 2, t, t
                FROM (SELECT :firste + floor(random() * :enrols)::int AS enrolid,
                             :firstu + floor(random() * :users)::int AS userid,
                             :now - floor(random() * 400 * 86400)::int AS t
                        FROM generate_series(1, :count)) s
               WHERE NOT EXISTS (SELECT 1 FROM {user_enrolments} ue WHERE ue.enrolid = s.enrolid AND ue.userid = s.userid)",
    ['ended' => $now - 86400, 'firste' => min($enrolids), 'enrols' => count($enrolids), 'firstu' => $firstuser,
        'users' => $users, 'now' => $now, 'count' => (int) $options['enrolments']]);
cli_writeln('Enrolments: ' . $DB->count_records('user_enrolments') . " ({$elapsed()})");

// File records (no content on disk) in the course contexts of seed courses.
$contexts = $DB->get_fieldset_sql("SELECT ctx.id FROM {context} ctx JOIN {course} c ON c.id = ctx.instanceid
                                    WHERE ctx.contextlevel = 50 AND c.shortname LIKE 'seed%' ORDER BY ctx.id");
$DB->execute("INSERT INTO {files} (contenthash, pathnamehash, contextid, component, filearea, itemid, filepath, filename,
                                   filesize, timecreated, timemodified)
              SELECT md5(g::text), md5('seedfile' || g || :now), :firstctx + floor(random() * :ctxs)::int, 'course',
                     CASE WHEN random() < 0.5 THEN 'legacy' ELSE 'overviewfiles' END, 0, '/', 'seed' || g || '.pdf',
                     floor(random() * 5000000)::int, :now2, :now3
                FROM generate_series(1, :count) g",
    ['now' => $now, 'firstctx' => min($contexts), 'ctxs' => count($contexts), 'now2' => $now, 'now3' => $now,
        'count' => (int) $options['files']]);
cli_writeln('Files: ' . $DB->count_records('files') . " ({$elapsed()})");

// SCORM activities (table rows only), attempts and a status per attempt.
$DB->execute("INSERT INTO {scorm} (course, name, intro, reference, version, options, timemodified)
              SELECT :first + floor(random() * :courses)::int, 'Seed SCORM ' || g, '', 'seed.zip', 'SCORM_1.2', '', :now
                FROM generate_series(1, :count) g",
    ['first' => min($courseids), 'courses' => count($courseids), 'now' => $now, 'count' => (int) $options['scorms']]);
$scormids = $DB->get_fieldset_sql("SELECT id FROM {scorm} WHERE name LIKE 'Seed SCORM%' ORDER BY id");
$element = $DB->get_field('scorm_element', 'id', ['element' => 'cmi.core.lesson_status'])
    ?: $DB->insert_record('scorm_element', ['element' => 'cmi.core.lesson_status']);
$DB->execute("INSERT INTO {scorm_attempt} (userid, scormid, attempt)
              SELECT :firstu + floor(random() * :users)::int, :firsts + floor(random() * :scorms)::int, 1
                FROM generate_series(1, :count)",
    ['firstu' => $firstuser, 'users' => $users, 'firsts' => min($scormids), 'scorms' => count($scormids),
        'count' => (int) $options['attempts']]);
$DB->execute("INSERT INTO {scorm_scoes_value} (scoid, attemptid, elementid, value, timemodified)
              SELECT 0, a.id, :element, (ARRAY['completed', 'passed', 'failed', 'incomplete'])[1 + floor(random() * 4)::int],
                     :now
                FROM {scorm_attempt} a JOIN {scorm} s ON s.id = a.scormid
               WHERE s.name LIKE 'Seed SCORM%'
                 AND NOT EXISTS (SELECT 1 FROM {scorm_scoes_value} v WHERE v.attemptid = a.id)",
    ['element' => $element, 'now' => $now]);
cli_writeln('SCORM attempts: ' . $DB->count_records('scorm_attempt') . " ({$elapsed()})");

// Task log rows over the last days, oldest first.
$DB->execute("INSERT INTO {task_log} (type, component, classname, userid, timestart, timeend, dbreads, dbwrites, result,
                                      output, hostname, pid)
              SELECT 0, 'core', '\\core\\task\\seed_task_' || (g % 40), 0, t, t + floor(random() * 30)::int, 0, 0,
                     CASE WHEN random() < 0.02 THEN 1 ELSE 0 END, '', 'seed', 1
                FROM (SELECT g, :now - (:count - g) * :step AS t FROM generate_series(1, :count2) g) s",
    ['now' => $now, 'count' => (int) $options['tasks'], 'count2' => (int) $options['tasks'],
        'step' => max(1, intdiv((int) $options['days'] * DAYSECS, max(1, (int) $options['tasks'])))]);
cli_writeln('Task log rows: ' . $DB->count_records('task_log') . " ({$elapsed()})");
// Profile fields for the report filters: city and country, and three custom fields (two menus, one text).
$DB->execute("UPDATE {user} SET city = (ARRAY['Berlin','Munich','Hamburg','Paris','Lyon','Madrid'])[1 + floor(random() * 6)::int],
                               country = (ARRAY['DE','DE','DE','FR','FR','ES'])[1 + floor(random() * 6)::int]
               WHERE username LIKE 'seed%'");
$categoryid = $DB->get_field('user_info_category', 'id', [], IGNORE_MULTIPLE) ?: $DB->insert_record('user_info_category',
    ['name' => 'Membership', 'sortorder' => 1]);
$custom = [
    'chapter' => ['menu', "Germany Chapter\nBerlin Chapter 2\nParis Chapter\nMadrid Chapter"],
    'region' => ['menu', "Central\nWest\nSouth"],
    'membershiptype' => ['text', ''],
];
foreach ($custom as $shortname => [$type, $choices]) {
    if (!$DB->record_exists('user_info_field', ['shortname' => $shortname])) {
        $DB->insert_record('user_info_field', ['shortname' => $shortname, 'name' => ucfirst($shortname), 'datatype' => $type,
            'categoryid' => $categoryid, 'param1' => $choices, 'visible' => 2, 'sortorder' => 1, 'description' => '']);
    }
    $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => $shortname]);
    $values = $type === 'menu' ? explode("\n", $choices) : ['Full', 'Associate', 'Trial'];
    $DB->execute("INSERT INTO {user_info_data} (userid, fieldid, data, dataformat)
                  SELECT u.id, :fieldid, (:values::text[])[1 + floor(random() * :n)::int], 0
                    FROM {user} u
                   WHERE u.username LIKE 'seed%' AND random() < 0.9
                         AND NOT EXISTS (SELECT 1 FROM {user_info_data} d WHERE d.userid = u.id AND d.fieldid = :fieldid2)",
        ['fieldid' => $fieldid, 'fieldid2' => $fieldid, 'values' => '{"' . implode('","', $values) . '"}',
            'n' => count($values)]);
}
cli_writeln('Profile field values: ' . $DB->count_records('user_info_data') . " ({$elapsed()})");

// Course access for most enrolments, so progress and risk scores vary.
$DB->execute("INSERT INTO {user_lastaccess} (userid, courseid, timeaccess)
              SELECT DISTINCT ON (ue.userid, e.courseid) ue.userid, e.courseid, :now - floor(random() * 90 * 86400)::int
                FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
               WHERE e.enrol = 'manual' AND random() < 0.7
                     AND NOT EXISTS (SELECT 1 FROM {user_lastaccess} la WHERE la.userid = ue.userid AND la.courseid = e.courseid)",
    ['now' => $now]);
cli_writeln('Course access rows: ' . $DB->count_records('user_lastaccess') . " ({$elapsed()})");
cli_writeln("Done in {$elapsed()}.");
