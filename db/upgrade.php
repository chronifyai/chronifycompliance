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
 * Upgrade steps for Chronify.Compliance.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion Version being upgraded from.
 * @return bool
 */
function xmldb_local_chronifycompliance_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112701) {
        // Data layer: one row per dataset with its read position and the outcome of its last refresh.
        $table = new xmldb_table('local_chronifycompliance_refresh');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('dataset', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'idle');
        $table->add_field('highwater', XMLDB_TYPE_INTEGER, '20', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('rowsread', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('batches', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('runtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('failures', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lasterror', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timestarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timefinished', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('dataset', XMLDB_INDEX_UNIQUE, ['dataset']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112701, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112702) {
        // Data layer: activity per user, course and day; site totals per day; course completions.
        $table = new xmldb_table('local_chronifycompliance_actday');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('day', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('events', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('dayusercourse', XMLDB_INDEX_UNIQUE, ['day', 'userid', 'courseid']);
        $table->add_index('courseday', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'day']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_siteday');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('day', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, null);
        $table->add_field('activeusers', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('events', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('logins', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('failedlogins', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('completions', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('day', XMLDB_INDEX_UNIQUE, ['day']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_compl');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecompleted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('courseuser', XMLDB_INDEX_UNIQUE, ['courseid', 'userid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112702, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112703) {
        // SCORM evidence is kept in a table so page views never collect it from learner tracking.
        $table = new xmldb_table('local_chronifycompliance_scormev');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('scormid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('packagetime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('evidence', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecollected', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('scormid', XMLDB_INDEX_UNIQUE, ['scormid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112703, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112704) {
        // Weekly snapshots of the health score.
        $table = new xmldb_table('local_chronifycompliance_score');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('pack', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('score', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, null);
        $table->add_field('critical', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('warning', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('info', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('packtime', XMLDB_INDEX_NOTUNIQUE, ['pack', 'timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112704, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112705) {
        // Reserved for later releases: Connect consent and signed fix plans. Nothing writes to them yet.
        $table = new xmldb_table('local_chronifycompliance_connect');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'off');
        $table->add_field('sitetoken', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('consentversion', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeconsented', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lastsync', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_fixplan');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('planid', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('plan', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('signature', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, 'received');
        $table->add_field('appliedby', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timeapplied', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('planid', XMLDB_INDEX_UNIQUE, ['planid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112705, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112900) {
        $table = new xmldb_table('local_chronifycompliance_fwresult');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('framework', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('revision', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('controlid', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('evidence', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timeevaluated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('frameworkcontrol', XMLDB_INDEX_UNIQUE, ['framework', 'controlid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112900, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112902) {
        $table = new xmldb_table('local_chronifycompliance_enrolfact');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('pass', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('method', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('total', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('active', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('suspended', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('ended', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('recent', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('passcourse', XMLDB_INDEX_UNIQUE, ['pass', 'courseid', 'method']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_filefact');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('pass', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('component', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('filearea', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
        $table->add_field('files', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('bytes', XMLDB_TYPE_INTEGER, '20', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('passcourse', XMLDB_INDEX_UNIQUE, ['pass', 'courseid', 'component', 'filearea']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_pluginfact');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('pass', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('plugintype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('plugin', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('instances', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('hidden', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('passplugin', XMLDB_INDEX_UNIQUE, ['pass', 'plugintype', 'plugin', 'courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_scormfact');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('pass', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('scormid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('learners', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('attempts', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('completed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('passed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('failed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lastactivity', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('passscorm', XMLDB_INDEX_UNIQUE, ['pass', 'scormid']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_taskday');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('day', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('classname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('type', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('runs', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('failures', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('seconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('maxseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('dayclass', XMLDB_INDEX_UNIQUE, ['day', 'classname']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_datasum');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('dataset', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('day', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('metric', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('value', XMLDB_TYPE_INTEGER, '20', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('datasetday', XMLDB_INDEX_UNIQUE, ['dataset', 'day', 'metric']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026112902, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112903) {
        $table = new xmldb_table('local_chronifycompliance_pluginfact');
        $field = new xmldb_field('courses', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'hidden');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026112903, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112906) {
        // Recent completions on the Active users report read the latest completions first.
        $table = new xmldb_table('local_chronifycompliance_compl');
        $index = new xmldb_index('timecompleted', XMLDB_INDEX_NOTUNIQUE, ['timecompleted']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026112906, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112910) {
        // The Completion note was removed; its dismissal dates are no longer used.
        $DB->delete_records('user_preferences', ['name' => 'local_chronifycompliance_invite_completion']);
        upgrade_plugin_savepoint(true, 2026112910, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112911) {
        // Data for the Course progress and User access reports.
        $dbman = $DB->get_manager();
        foreach (['progress', 'people', 'userfield'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026112911, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026112913) {
        // Filter templates of the reports about people.
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_chronifycompliance_template')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_template');
        }
        upgrade_plugin_savepoint(true, 2026112913, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026120100) {
        // Ask an expert: requests the administrator sent from their own mail app.
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_chronifycompliance_expert')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_expert');
        }
        upgrade_plugin_savepoint(true, 2026120100, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026120300) {
        // Ask an expert has two teams: ChronifyAI Experts and Kanonik Experts (security, site checks, frameworks).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chronifycompliance_expert');
        $field = new xmldb_field('team', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'chronify', 'checkid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $kanonik = \local_chronifycompliance\fixhelp\expert::checkids(\local_chronifycompliance\fixhelp\expert::TEAM_KANONIK);
        if ($kanonik) {
            [$insql, $params] = $DB->get_in_or_equal($kanonik, SQL_PARAMS_NAMED);
            $DB->set_field_select('local_chronifycompliance_expert', 'team', 'kanonik', "checkid {$insql}", $params);
        }
        upgrade_plugin_savepoint(true, 2026120300, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026120600) {
        // Stage K1: datasets of the Assignments, Grades, Quizzes and Question bank reports.
        $dbman = $DB->get_manager();
        foreach (['asub', 'aitem', 'gfact', 'gcourse', 'qatt', 'qitem', 'qques', 'qbq', 'qbcat'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026120600, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026120700) {
        // Stage K2: datasets of the Drop off points, Time to complete, Certifications, Badges and Competencies reports.
        $dbman = $DB->get_manager();
        $names = ['modview', 'dropuser', 'dropstep', 'dropcourse', 'ctime', 'ctcourse', 'cert', 'bissue', 'bitem', 'ucomp',
            'citem'];
        foreach ($names as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026120700, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026120800) {
        // Stage K3: datasets of the Forums, H5P content, Feedback and surveys and Messages reports.
        $dbman = $DB->get_manager();
        $names = ['fpost', 'fitem', 'fforum', 'hatt', 'hitem', 'fbresp', 'fbrate', 'fbitem', 'msgfact', 'msgcourse'];
        foreach ($names as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026120800, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026120900) {
        // Question counts are written per batch and added up at the end of the pass: the index may not be unique.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chronifycompliance_qques');
        $unique = new xmldb_index('passquizq', XMLDB_INDEX_UNIQUE, ['pass', 'quizid', 'questionid']);
        if ($dbman->index_exists($table, $unique)) {
            $dbman->drop_index($table, $unique);
        }
        $index = new xmldb_index('passquizq', XMLDB_INDEX_NOTUNIQUE, ['pass', 'quizid', 'questionid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        // Messages keep each course's figures per period and kind; the table is rebuilt by the next refresh.
        $table = new xmldb_table('local_chronifycompliance_msgcourse');
        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }
        $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_msgcourse');
        \local_chronifycompliance\data\refresher::request('messages');
        upgrade_plugin_savepoint(true, 2026120900, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121100) {
        // Stage M1: datasets of the Needs grading, Teacher activity and Time spent reports.
        $dbman = $DB->get_manager();
        foreach (['sesday', 'sesstate', 'gwait', 'gteacher', 'tscourse'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121100, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121200) {
        // Stage M2: datasets of the Overdue training and Attendance reports.
        $dbman = $DB->get_manager();
        foreach (['odue', 'attsess', 'attlog'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121200, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121300) {
        // Stage M3: datasets of the Course readiness and Grade distribution reports, and learners of Attendance.
        $dbman = $DB->get_manager();
        foreach (['attuser', 'readycourse', 'gband'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121300, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121400) {
        // Stage M4: datasets of the AI usage and Accessibility reports.
        $dbman = $DB->get_manager();
        foreach (['aiact', 'acsum', 'acact'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121400, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121500) {
        // Stage N1: time tracking tables.
        $dbman = $DB->get_manager();
        foreach (['timebeat', 'timeday', 'timesess'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121500, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121600) {
        // Stage N2: Time spent keeps how much of each total is an estimate.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chronifycompliance_tscourse');
        $field = new xmldb_field('estseconds', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'mediancompleted');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026121600, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121700) {
        // Stage N3: time per person and the usual time per course.
        $dbman = $DB->get_manager();
        foreach (['timeuc', 'timeuser', 'timecourse'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026121700, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026121800) {
        // Stage N4: time per activity and per day, and an index for time per activity.
        $dbman = $DB->get_manager();
        foreach (['timecm', 'timesite'] as $name) {
            if (!$dbman->table_exists('local_chronifycompliance_' . $name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_chronifycompliance_' . $name);
            }
        }
        $table = new xmldb_table('local_chronifycompliance_timeday');
        $index = new xmldb_index('cmday', XMLDB_INDEX_NOTUNIQUE, ['cmid', 'day']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026121800, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026122200) {
        // Stage P1: the learner report reads one person's rows from these tables.
        $dbman = $DB->get_manager();
        foreach (['asub', 'gfact', 'qatt', 'bissue', 'ucomp', 'fpost', 'msgfact', 'cert', 'hatt'] as $name) {
            $table = new xmldb_table('local_chronifycompliance_' . $name);
            $index = new xmldb_index('passuser', XMLDB_INDEX_NOTUNIQUE, ['pass', 'userid']);
            if ($dbman->table_exists($table) && !$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
        upgrade_plugin_savepoint(true, 2026122200, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026122600) {
        // Stage P5: replies in the discussions one person started.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chronifycompliance_fpost');
        $index = new xmldb_index('passdiscussion', XMLDB_INDEX_NOTUNIQUE, ['pass', 'discussionid']);
        if ($dbman->table_exists($table) && !$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026122600, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123100) {
        // Stage Q3: the nightly full scan is on by default. Turn it on where the administrator never changed the task;
        // a schedule they changed or a task they turned off themselves stays as they set it.
        $DB->set_field('task_scheduled', 'disabled', 0, [
            'classname' => '\\local_chronifycompliance\\task\\scan_site',
            'customised' => 0,
        ]);
        upgrade_plugin_savepoint(true, 2026123100, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123101) {
        // Stage Q6: reviews of a framework mapping recorded on the site.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chronifycompliance_fwreview');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('framework', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
        $table->add_field('revision', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('role', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('note', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('frameworktime', XMLDB_INDEX_NOTUNIQUE, ['framework', 'timecreated']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123101, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123103) {
        // Stage R1: question discrimination, course changes and weekly course health.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chronifycompliance_qques');
        $fields = [
            new xmldb_field('scoresum', XMLDB_TYPE_NUMBER, '14, 2', null, XMLDB_NOTNULL, null, '0', 'correct'),
            new xmldb_field('rightscoresum', XMLDB_TYPE_NUMBER, '14, 2', null, XMLDB_NOTNULL, null, '0', 'scoresum'),
            new xmldb_field('scoresquares', XMLDB_TYPE_NUMBER, '18, 2', null, XMLDB_NOTNULL, null, '0', 'rightscoresum'),
            new xmldb_field('discrim', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'scoresquares'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        $table = new xmldb_table('local_chronifycompliance_cchange');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('target', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('action', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('objectid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('modname', XMLDB_TYPE_CHAR, '64', null, null, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('coursetime', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timecreated']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_chronifycompliance_cscore');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('score', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('critical', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('warning', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('info', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('coursetime', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123103, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123104) {
        // Prepared messages from the course report: counts and dates only.
        $table = new xmldb_table('local_chronifycompliance_msglog');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('recipients', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('managers', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('coursetime', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123104, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123105) {
        // Courses that need a look this week: the nightly ranking.
        $table = new xmldb_table('local_chronifycompliance_cweek');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('position', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reason', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('details', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('position', XMLDB_INDEX_NOTUNIQUE, ['position']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123105, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123107) {
        // Notifications: rules, who was told about what, and the sent log.
        $table = new xmldb_table('local_chronifycompliance_nrule');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('notification', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('settings', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('lastrun', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('enabledtime', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('baseline', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_index('notification', XMLDB_INDEX_UNIQUE, ['notification']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_nsent');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('notification', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('problemkey', XMLDB_TYPE_CHAR, '200', null, XMLDB_NOTNULL, null, null);
        $table->add_field('problemlevel', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('times', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timefirst', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timelast', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('notifuserkey', XMLDB_INDEX_UNIQUE, ['notification', 'userid', 'problemkey']);
        $table->add_index('usertime', XMLDB_INDEX_NOTUNIQUE, ['userid', 'timelast']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_nlog');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('notification', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('audience', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sent', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('people', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('skipped', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reasons', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('web', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('email', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('app', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        $table->add_index('notiftime', XMLDB_INDEX_NOTUNIQUE, ['notification', 'timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123107, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123109) {
        // The two critical alerts to administrators start on, noted as turned on now for Did it help?
        $now = time();
        foreach (['critsecurity', 'tasksfailing'] as $notification) {
            if (!$DB->record_exists('local_chronifycompliance_nrule', ['notification' => $notification])) {
                $DB->insert_record('local_chronifycompliance_nrule', ['notification' => $notification, 'enabled' => 1,
                    'settings' => '[]', 'lastrun' => 0, 'enabledtime' => $now, 'timemodified' => $now, 'usermodified' => 0]);
            }
        }
        upgrade_plugin_savepoint(true, 2026123109, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123113) {
        // Sent log: people whose reason went away within a week of being told, for Did it help?
        $table = new xmldb_table('local_chronifycompliance_nlog');
        $field = new xmldb_field('resolved', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'people');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026123113, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123117) {
        // Past completions kept when a course is opened again for renewal.
        $table = new xmldb_table('local_chronifycompliance_recert');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecompleted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('grade', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('certificate', XMLDB_TYPE_CHAR, '1333', null, null, null, null);
        $table->add_field('timereset', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('how', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('resetby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fixlogid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('undone', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('fixlogid', XMLDB_KEY_FOREIGN, ['fixlogid'], 'local_chronifycompliance_fixlog', ['id']);
        $table->add_index('courseuser', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'userid']);
        $table->add_index('usertime', XMLDB_INDEX_NOTUNIQUE, ['userid', 'timereset']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123117, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123119) {
        // Ask: learned pairings and the site's own phrasings.
        $table = new xmldb_table('local_chronifycompliance_askpair');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('phrase', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('question', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('count', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('phrasequestion', XMLDB_INDEX_UNIQUE, ['phrase', 'question']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_askword');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('word', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('means', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_index('word', XMLDB_INDEX_UNIQUE, ['word']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123119, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123121) {
        // Saved dashboards.
        $table = new xmldb_table('local_chronifycompliance_dash');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('items', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('source', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('schedule', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123121, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123122) {
        // Term dates, the withdrawals dataset and early warnings per day.
        $table = new xmldb_table('local_chronifycompliance_term');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('categoryid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timestart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeend', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('categoryid', XMLDB_KEY_FOREIGN, ['categoryid'], 'course_categories', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_index('categorystart', XMLDB_INDEX_NOTUNIQUE, ['categoryid', 'timestart']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_withdraw');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('week', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('enrolweek', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('count', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('courseweek', XMLDB_INDEX_UNIQUE, ['courseid', 'week', 'enrolweek']);
        $table->add_index('week', XMLDB_INDEX_NOTUNIQUE, ['week']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_warnday');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('day', XMLDB_TYPE_INTEGER, '8', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('learners', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('notstarted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('behind', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('overdue', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('daycourse', XMLDB_INDEX_UNIQUE, ['day', 'courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123122, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123125) {
        // Step V1: risk score with seven parts and its reasons, finish by, next step, and dismissed labels.
        $table = new xmldb_table('local_chronifycompliance_progress');
        $fields = [
            new xmldb_field('reasons', XMLDB_TYPE_CHAR, '60', null, null, null, null, 'risk'),
            new xmldb_field('parts', XMLDB_TYPE_TEXT, null, null, null, null, null, 'reasons'),
            new xmldb_field('dismissed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'parts'),
            new xmldb_field('finishby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'dismissed'),
            new xmldb_field('nextcmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'finishby'),
            new xmldb_field('nextmins', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0', 'nextcmid'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('local_chronifycompliance_dismiss');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reasons', XMLDB_TYPE_CHAR, '60', null, null, null, null);
        $table->add_field('note', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('byuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('fixlogid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeended', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('kindcourseuser', XMLDB_INDEX_NOTUNIQUE, ['kind', 'courseid', 'userid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('timeended', XMLDB_INDEX_NOTUNIQUE, ['timeended']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        // Sites that kept the four old default points move to the new defaults, so the seven parts add up to 100.
        $old = \local_chronifycompliance\report\risk_score::OLD_DEFAULTS;
        $stored = (array) get_config('local_chronifycompliance');
        $kept = true;
        foreach ($old as $name => $value) {
            if (isset($stored[$name]) && (string) $stored[$name] !== (string) $value) {
                $kept = false;
            }
        }
        if ($kept) {
            foreach (array_keys($old) as $name) {
                set_config($name, \local_chronifycompliance\report\risk_score::DEFAULTS[$name], 'local_chronifycompliance');
            }
        }
        upgrade_plugin_savepoint(true, 2026123125, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123126) {
        // Step V3: completions per course and day, for the forecast's last run.
        $table = new xmldb_table('local_chronifycompliance_warnday');
        $field = new xmldb_field('completed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'overdue');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026123126, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123127) {
        // Step V4: content findings per course module.
        $table = new xmldb_table('local_chronifycompliance_content');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('kind', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL, null, null);
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '1333', null, null, null, null);
        $table->add_field('value', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('base', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('learners', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('facts', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123127, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123128) {
        // Step V5: course patterns for What works, and when each person is usually active.
        $table = new xmldb_table('local_chronifycompliance_pattern');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('pass', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('category', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('format', XMLDB_TYPE_CHAR, '21', null, null, null, null);
        $table->add_field('startdate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('enddate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('learners', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('completion', XMLDB_TYPE_NUMBER, '5, 1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('dropoff', XMLDB_TYPE_NUMBER, '5, 1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('flags', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('passcourse', XMLDB_INDEX_NOTUNIQUE, ['pass', 'courseid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_activehour');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('counts', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('total', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usualhour', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '-1');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userid', XMLDB_INDEX_UNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_msglog');
        foreach (['pending' => 'managers', 'lastsend' => 'pending', 'cancelled' => 'lastsend'] as $name => $previous) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026123128, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123130) {
        // Step V6: nudge sequences.
        $table = new xmldb_table('local_chronifycompliance_seqin');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('seqkey', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('anchor', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('step', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('facts', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timejoined', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timestep', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timestopped', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reason', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('keystopped', XMLDB_INDEX_NOTUNIQUE, ['seqkey', 'timestopped']);
        $table->add_index('usercourse', XMLDB_INDEX_NOTUNIQUE, ['userid', 'courseid']);
        $table->add_index('coursestopped', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timestopped']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123130, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123131) {
        // Step V7: Reach out.
        $table = new xmldb_table('local_chronifycompliance_contact');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('byuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('reasons', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('coursetime', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timecreated']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        $table->add_index('byuserid', XMLDB_INDEX_NOTUNIQUE, ['byuserid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123131, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123142) {
        // Step X2: the log of requests to the connected AI.
        $table = new xmldb_table('local_chronifycompliance_ailog');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('kind', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'answer');
        $table->add_field('provider', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('model', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('question', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('tools', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('toolnames', XMLDB_TYPE_CHAR, '1333', null, null, null, null);
        $table->add_field('livereads', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('livestate', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('tokensin', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('tokensout', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('dropped', XMLDB_TYPE_INTEGER, '5', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('names', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ok');
        $table->add_field('error', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('usertime', XMLDB_INDEX_NOTUNIQUE, ['userid', 'timecreated']);
        $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123142, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123143) {
        // Step X3: chats with Chronify.
        $table = new xmldb_table('local_chronifycompliance_aiconv');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('usermodified', XMLDB_INDEX_NOTUNIQUE, ['userid', 'timemodified']);
        $table->add_index('timemodified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        $table = new xmldb_table('local_chronifycompliance_aimsg');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('convid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('role', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'user');
        $table->add_field('text', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('blocks', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('toolnames', XMLDB_TYPE_CHAR, '1333', null, null, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'ok');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('convid', XMLDB_INDEX_NOTUNIQUE, ['convid']);
        $table->add_index('userid', XMLDB_INDEX_NOTUNIQUE, ['userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123143, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123145) {
        // Step X5: My plan.
        $table = new xmldb_table('local_chronifycompliance_aitask');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('title', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('personid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('courses', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('source', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'manual');
        $table->add_field('sourceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sourcename', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('findings', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('duedate', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('status', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'todo');
        $table->add_field('closedhow', XMLDB_TYPE_CHAR, '10', null, null, null, null);
        $table->add_field('timeclosed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('userstatus', XMLDB_INDEX_NOTUNIQUE, ['userid', 'status']);
        $table->add_index('createdby', XMLDB_INDEX_NOTUNIQUE, ['createdby']);
        $table->add_index('coursestatus', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'status']);
        $table->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026123145, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2026123146) {
        // Step X5b: the weekly AI briefing is kept as a chat of its own.
        $table = new xmldb_table('local_chronifycompliance_aiconv');
        $field = new xmldb_field('kind', XMLDB_TYPE_CHAR, '30', null, null, null, null, 'title');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('userkind', XMLDB_INDEX_NOTUNIQUE, ['userid', 'kind']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026123146, 'local', 'chronifycompliance');
    }

    if ($oldversion < 2027010103) {
        // What was sent shows how many people's names really went out and what was read for each request.
        $table = new xmldb_table('local_chronifycompliance_ailog');
        $field = new xmldb_field('namecount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'names');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            // Earlier rows recorded only the setting.
            $DB->set_field('local_chronifycompliance_ailog', 'namecount', -1);
        }
        $field = new xmldb_field('calls', XMLDB_TYPE_TEXT, null, null, null, null, null, 'namecount');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2027010103, 'local', 'chronifycompliance');
    }

    return true;
}
