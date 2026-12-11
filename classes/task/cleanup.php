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

namespace local_chronifycompliance\task;

use local_chronifycompliance\framework\loader;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\links\link_scan;
use local_chronifycompliance\local\audit_store;
use local_chronifycompliance\local\scan_manager;
use local_chronifycompliance\local\setup;
use local_chronifycompliance\scorm\package_analyzer;

/**
 * Hourly cleanup of the plugin's own tables: stuck and old scans, dead and old link checks, check
 * requests that were never answered, resolved findings, analyses of packages that no longer exist or
 * of older parser versions, and rows of deleted courses.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /** @var int Days finished scans, link checks and resolved findings are kept. */
    public const KEEP_DAYS = 90;
    /** @var int Days fixes are kept in the fix log (and fixed findings with them): undo is offered for two years. */
    public const KEEP_FIX_DAYS = 730;
    /** @var int Days an analysis of a package file that is gone is kept (the file may come back from the recycle bin). */
    public const KEEP_ORPHAN_DAYS = 7;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:cleanup', 'local_chronifycompliance');
    }

    /**
     * Clean up.
     */
    public function execute(): void {
        global $DB;
        $now = time();
        $old = $now - self::KEEP_DAYS * DAYSECS;
        $counts = [];

        $counts['stuckscans'] = scan_manager::cancel_stuck($now);
        $counts['stucklinkchecks'] = link_scan::fail_stuck($now);
        $counts['requests'] = audit_store::clear_expired_requests($now - check_course::REQUEST_EXPIRY);
        $counts['scans'] = $this->delete(
            'local_chronifycompliance_scan',
            "status IN ('finished', 'cancelled') AND timemodified < :old",
            ['old' => $old]
        );

        // Link checks: keep the latest of each course.
        $counts['linkchecks'] = $this->delete(
            'local_chronifycompliance_linkcheck',
            "status IN ('finished', 'failed', 'cancelled') AND timemodified < :old
             AND id NOT IN (SELECT latest FROM (SELECT MAX(id) AS latest FROM {local_chronifycompliance_linkcheck}
                                                 GROUP BY courseid) keep)",
            ['old' => $old]
        );

        // Resolved findings; fixed and ignored ones stay (undo and the ignore reason need them).
        $counts['findings'] = $this->delete(
            'local_chronifycompliance_finding',
            "status = 'resolved' AND timemodified < :old",
            ['old' => $old]
        );

        // Analyses of other parser versions, and of package files that no longer exist.
        $counts['packages'] = $this->delete(
            package_analyzer::TABLE,
            'parserversion <> :version',
            ['version' => package_analyzer::PARSER_VERSION]
        );
        $counts['packages'] += $this->delete_orphan_packages($now - self::KEEP_ORPHAN_DAYS * DAYSECS);

        // Results of frameworks that are no longer chosen or no longer shipped.
        $counts['frameworkresults'] = result_store::delete_others(array_values(array_intersect(
            setup::get_frameworks(),
            array_keys(loader::get_all())
        )));

        // Reviews of frameworks the plugin no longer ships.
        $shipped = array_keys(loader::get_all());
        if ($shipped) {
            global $DB;
            [$notin, $params] = $DB->get_in_or_equal($shipped, SQL_PARAMS_NAMED, 'fw', false);
            $counts['frameworkreviews'] = $this->delete('local_chronifycompliance_fwreview', "framework {$notin}", $params);
        }

        // Early warnings per day past their days, and terms of categories that no longer exist.
        $counts['warnday'] = $this->delete(
            \local_chronifycompliance\warn\measures::TABLE_DAY,
            'day < :oldday',
            ['oldday' => \local_chronifycompliance\data\dataset::day_of($now
                - \local_chronifycompliance\warn\measures::KEEP_DAYS * DAYSECS)]
        );
        $counts['terms'] = $this->delete(
            \local_chronifycompliance\warn\terms::TABLE,
            'NOT EXISTS (SELECT 1 FROM {course_categories} cc WHERE cc.id = categoryid)',
            []
        );

        // Content findings of courses that no longer exist (the nightly task replaces the others).
        $counts['content'] = $this->delete(
            \local_chronifycompliance\content\finder::TABLE,
            'NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = courseid)',
            []
        );

        // Nudge sequences: who left over 90 days ago, and people in courses that no longer exist.
        $counts['seqin'] = $this->delete(
            \local_chronifycompliance\notify\sequences\membership::TABLE,
            '(timestopped > 0 AND timestopped < :seqold) OR NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = courseid)',
            ['seqold' => $now - \local_chronifycompliance\notify\sequences\membership::KEEP_DAYS * DAYSECS]
        );

        // Reach out: contacts over 90 days old.
        $counts['contact'] = $this->delete(
            \local_chronifycompliance\reach\reachout::TABLE,
            'timecreated < :contactold',
            ['contactold' => $now - \local_chronifycompliance\reach\reachout::KEEP_DAYS * DAYSECS]
        );

        // Ask Chronify: question text after the days set on Connect AI, every row after a year.
        $counts['ailog'] = \local_chronifycompliance\ai\usage::cleanup($now);
        $counts['aichats'] = \local_chronifycompliance\ai\chat::cleanup($now);
        $counts['aitasks'] = \local_chronifycompliance\plan\tasks::cleanup($now);

        // Fix plans of courses that no longer exist (normally removed when the course is deleted).
        $counts['fixplans'] = $this->delete(
            'local_chronifycompliance_fixplan',
            'courseid <> :siteid AND NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = courseid)',
            ['siteid' => SITEID]
        );

        // Fixes older than two years, and the fixed findings they belong to (undo is no longer offered).
        $fixold = $now - self::KEEP_FIX_DAYS * DAYSECS;
        $counts['fixedfindings'] = $this->delete(
            'local_chronifycompliance_finding',
            "status = 'fixed' AND timemodified < :old
             AND NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_fixlog} fl
                              WHERE fl.findingid = {local_chronifycompliance_finding}.id AND fl.timecreated >= :old2)",
            ['old' => $fixold, 'old2' => $fixold]
        );
        $counts['fixlogs'] = $this->delete('local_chronifycompliance_fixlog', 'timecreated < :old', ['old' => $fixold]);

        // Learner activity of users Moodle has deleted (normally removed when the user is deleted).
        $activity = ['local_chronifycompliance_actday', 'local_chronifycompliance_compl', 'local_chronifycompliance_asub',
            'local_chronifycompliance_gfact', 'local_chronifycompliance_qatt', 'local_chronifycompliance_modview',
            'local_chronifycompliance_dropuser', 'local_chronifycompliance_ctime', 'local_chronifycompliance_cert',
            'local_chronifycompliance_bissue', 'local_chronifycompliance_ucomp', 'local_chronifycompliance_fpost',
            'local_chronifycompliance_hatt', 'local_chronifycompliance_msgfact', 'local_chronifycompliance_sesday',
            'local_chronifycompliance_sesstate', 'local_chronifycompliance_recert'];
        foreach ($activity as $table) {
            $counts['deletedusers_' . $table] = $this->delete(
                $table,
                "userid IN (SELECT u.id FROM {user} u WHERE u.deleted = 1)",
                []
            );
        }

        // Measured time past its retention, and of deleted users and courses.
        $counts['time'] = \local_chronifycompliance\local\timetrack::cleanup();
        $timetables = [
            \local_chronifycompliance\local\timetrack::TABLE_DAY,
            \local_chronifycompliance\local\timetrack::TABLE_SESSION,
        ];
        foreach ($timetables as $table) {
            $counts['deletedusers_' . $table] = $this->delete(
                $table,
                "userid IN (SELECT u.id FROM {user} u WHERE u.deleted = 1)",
                []
            );
        }
        $counts['deletedcourses_time'] = $this->delete(
            \local_chronifycompliance\local\timetrack::TABLE_DAY,
            'courseid > 0 AND courseid NOT IN (SELECT c.id FROM {course} c)',
            []
        );

        // Health score snapshots older than two years.
        $counts['scoresnapshots'] = \local_chronifycompliance\score\health_score::delete_old();

        // Prepared message counts older than two years.
        $counts['messages'] = $this->delete(
            \local_chronifycompliance\course\message::TABLE,
            'timecreated < :old',
            ['old' => $now - 2 * 365 * DAYSECS]
        );

        // SCORM evidence of deleted activities.
        $counts['scormevidence'] = \local_chronifycompliance\scorm\runtime_evidence::delete_orphans();

        // Daily data layer rows older than the retention period.
        $keep = (int) get_config('local_chronifycompliance', 'refreshkeep');
        $keep = $keep > 0 ? $keep : \local_chronifycompliance\data\datasets\activity::DEFAULT_KEEP;
        foreach (\local_chronifycompliance\data\dataset_registry::get_datasets() as $id => $dataset) {
            $counts['days_' . $id] = $dataset->delete_older_than($keep);
        }
        $counts['datasetsums'] = $this->delete(
            \local_chronifycompliance\data\dataset::TABLE_SUM,
            'day < :day',
            ['day' => \local_chronifycompliance\data\dataset::day_of(time() - $keep * DAYSECS)]
        );

        // State of datasets that no longer exist (removed in a newer plugin version).
        $counts['refreshstates'] = $this->delete_unknown_dataset_states();

        // Expert requests about findings that are gone, and requests older than a year.
        $counts['expert'] = \local_chronifycompliance\fixhelp\expert::cleanup();

        // Notifications: the sent log for 12 months; what was told about a problem goes when the reason is gone, else after a
        // year without telling; rows of deleted accounts and of notifications no longer in the plugin go at once.
        $year = $now - 365 * DAYSECS;
        $counts['notifylog'] = $this->delete(
            \local_chronifycompliance\notify\sender::TABLE_LOG,
            'timecreated < :old',
            ['old' => $year]
        );
        $counts['notifysent'] = $this->delete(
            \local_chronifycompliance\notify\sender::TABLE_SENT,
            "timelast < :old OR (userid > 0 AND NOT EXISTS (SELECT 1 FROM {user} u
                WHERE u.id = {local_chronifycompliance_nsent}.userid AND u.deleted = 0))",
            ['old' => $year]
        );
        $known = array_keys(\local_chronifycompliance\notify\registry::all());
        $tables = [\local_chronifycompliance\notify\sender::TABLE_SENT, \local_chronifycompliance\notify\registry::TABLE];
        foreach ($tables as $table) {
            if ($known) {
                [$notin, $params] = $DB->get_in_or_equal($known, SQL_PARAMS_NAMED, 'n', false);
                $counts[$table] = $this->delete($table, "notification {$notin}", $params);
            } else {
                $counts[$table] = $this->delete($table, '1 = 1', []);
            }
        }

        // Ask: pairings of questions gone from the pool, and pairings chosen once a year ago or more.
        $counts['askpairs'] = \local_chronifycompliance\ask\learned::cleanup($now);

        // Dismissed labels that ended a year ago or more.
        $counts['dismiss'] = \local_chronifycompliance\fix\label_dismiss::cleanup($now);

        // Rows of deleted courses (normally removed by the course_deleted observer).
        foreach (
            ['local_chronifycompliance_finding', 'local_chronifycompliance_fixlog', 'local_chronifycompliance_audit',
                'local_chronifycompliance_link', 'local_chronifycompliance_linkcheck', 'local_chronifycompliance_msglog',
                'local_chronifycompliance_cweek', 'local_chronifycompliance_recert', 'local_chronifycompliance_dismiss'] as $table
        ) {
            $counts[$table] = $this->delete(
                $table,
                "courseid <> :siteid AND NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = {{$table}}.courseid)",
                ['siteid' => SITEID]
            );
        }
        $counts = array_filter($counts);
        if ($counts) {
            \cache::make('local_chronifycompliance', 'coursesummary')->purge();
            mtrace('Chronify.Compliance cleanup: ' . json_encode($counts));
        }
    }

    /**
     * Delete the refresh state of datasets that are no longer registered.
     *
     * @return int Rows deleted.
     */
    private function delete_unknown_dataset_states(): int {
        global $DB;
        $known = array_keys(\local_chronifycompliance\data\dataset_registry::get_datasets());
        if (!$known) {
            return $this->delete(\local_chronifycompliance\data\refresher::TABLE, '1 = 1', []);
        }
        [$notin, $params] = $DB->get_in_or_equal($known, SQL_PARAMS_NAMED, 'ds', false);
        return $this->delete(\local_chronifycompliance\data\refresher::TABLE, "dataset {$notin}", $params);
    }

    /**
     * Delete analyses of package files that no longer exist. Checked hash by hash (the table is small):
     * a join on the hash fails on sites whose core and plugin tables have different collations.
     *
     * @param int $before Only analyses not changed since then.
     * @return int Rows deleted.
     */
    private function delete_orphan_packages(int $before): int {
        global $DB;
        $deleted = 0;
        $rows = $DB->get_records_select_menu(
            package_analyzer::TABLE,
            'timemodified < :before',
            ['before' => $before],
            '',
            'id, contenthash'
        );
        foreach ($rows as $id => $hash) {
            if (!$DB->record_exists('files', ['contenthash' => $hash])) {
                $DB->delete_records(package_analyzer::TABLE, ['id' => $id]);
                $deleted++;
            }
        }
        return $deleted;
    }

    /**
     * Delete rows of a table and count them.
     *
     * @param string $table
     * @param string $select
     * @param array $params
     * @return int Rows deleted.
     */
    private function delete(string $table, string $select, array $params): int {
        global $DB;
        $count = $DB->count_records_select($table, $select, $params);
        if ($count) {
            $DB->delete_records_select($table, $select, $params);
        }
        return $count;
    }
}
