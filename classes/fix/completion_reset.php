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

namespace local_chronifycompliance\fix;

use local_chronifycompliance\recert\history;

/**
 * Opens a course again for one person whose renewal is due: clears course completion and the activity
 * completions the course needs, and keeps the past completion for audits. Grades, attempts, certificates,
 * enrolments and groups stay. Called only by the fixer, inside its transaction.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completion_reset {
    /** @var string Check id of the fix log entries (not a check). */
    public const CHECKID = 'recertify';
    /** @var string Fix type of the fix log entries. */
    public const FIXTYPE = 'completionreset';

    /**
     * Activities whose completion the course needs (activity completion criteria).
     *
     * @param int $courseid
     * @return int[] course module ids
     */
    public static function criteria_cmids(int $courseid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'course_completion_criteria',
            'moduleinstance',
            'course = :course AND criteriatype = :type AND moduleinstance IS NOT NULL',
            ['course' => $courseid, 'type' => COMPLETION_CRITERIA_TYPE_ACTIVITY]
        ));
    }

    /**
     * The state a reset would remove, null when the person has no completion to reset.
     *
     * @param int $courseid
     * @param int $userid
     * @return array|null completion, criteria, activities
     */
    public static function state(int $courseid, int $userid): ?array {
        global $DB;
        $completion = $DB->get_record('course_completions', ['course' => $courseid, 'userid' => $userid]);
        if (!$completion || empty($completion->timecompleted)) {
            return null;
        }
        $activities = [];
        $cmids = self::criteria_cmids($courseid);
        if ($cmids) {
            [$insql, $params] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);
            $activities = $DB->get_records_select(
                'course_modules_completion',
                "userid = :userid AND coursemoduleid {$insql}",
                $params + ['userid' => $userid]
            );
        }
        $criteria = $DB->get_records('course_completion_crit_compl', ['course' => $courseid, 'userid' => $userid]);
        return [
            'completion' => self::plain($completion),
            'criteria' => array_values(array_map([self::class, 'plain'], $criteria)),
            'activities' => array_values(array_map([self::class, 'plain'], $activities)),
        ];
    }

    /**
     * Reset one person. The caller holds a transaction.
     *
     * @param int $courseid
     * @param array $before The state from state().
     * @param string $how history::DUE or history::NOW
     * @param int $resetby Who chose Reset now, 0 for the nightly task.
     * @param int $fixlogid
     * @param int $now
     */
    public static function apply(int $courseid, array $before, string $how, int $resetby, int $fixlogid, int $now): void {
        global $DB;
        $userid = (int) $before['completion']['userid'];
        $history = [
            'courseid' => $courseid,
            'userid' => $userid,
            'timecompleted' => (int) $before['completion']['timecompleted'],
            'grade' => self::grade($courseid, $userid),
            'certificate' => self::certificate($courseid, $userid),
            'timereset' => $now,
            'how' => $how,
            'resetby' => $resetby,
            'fixlogid' => $fixlogid,
            'undone' => 0,
        ];
        $DB->insert_record(history::TABLE, $history);
        $ids = array_column($before['activities'], 'id');
        if ($ids) {
            $DB->delete_records_list('course_modules_completion', 'id', $ids);
        }
        $DB->delete_records('course_completion_crit_compl', ['course' => $courseid, 'userid' => $userid]);
        $DB->delete_records('course_completions', ['course' => $courseid, 'userid' => $userid]);
        self::purge($courseid, $userid);
    }

    /**
     * Whether the person started again after a reset: anything new was recorded for the course.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $since Time of the reset.
     * @return bool
     */
    public static function started_again(int $courseid, int $userid, int $since): bool {
        global $DB;
        if (
            $DB->record_exists_select(
                'course_completions',
                'course = :course AND userid = :userid AND (timecompleted > 0 OR timestarted >= :since)',
                ['course' => $courseid, 'userid' => $userid, 'since' => $since]
            )
        ) {
            return true;
        }
        if ($DB->record_exists('course_completion_crit_compl', ['course' => $courseid, 'userid' => $userid])) {
            return true;
        }
        $cmids = self::criteria_cmids($courseid);
        if (!$cmids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);
        return $DB->record_exists_select(
            'course_modules_completion',
            "userid = :userid AND coursemoduleid {$insql} AND completionstate > 0",
            $params + ['userid' => $userid]
        );
    }

    /**
     * Put a completion back. The caller holds a transaction.
     *
     * @param array $before
     * @param int $fixlogid
     * @return fix_result
     */
    public static function undo(array $before, int $fixlogid): fix_result {
        global $DB;
        $completion = $before['completion'] ?? null;
        if (!$completion) {
            return new fix_result(false, [], get_string('recert:undo:nothing', 'local_chronifycompliance'));
        }
        $courseid = (int) $completion['course'];
        $userid = (int) $completion['userid'];
        $reset = (int) $DB->get_field(history::TABLE, 'timereset', ['fixlogid' => $fixlogid]);
        if (self::started_again($courseid, $userid, $reset ?: time())) {
            return new fix_result(false, [], get_string('recert:undo:started', 'local_chronifycompliance'));
        }
        // A row Moodle made since (enrolment, a view) gives way to the one that was there.
        $DB->delete_records('course_completions', ['course' => $courseid, 'userid' => $userid]);
        unset($completion['id']);
        $DB->insert_record('course_completions', (object) $completion);
        foreach ($before['criteria'] ?? [] as $row) {
            unset($row['id']);
            $DB->insert_record('course_completion_crit_compl', (object) $row);
        }
        foreach ($before['activities'] ?? [] as $row) {
            $DB->delete_records('course_modules_completion', ['coursemoduleid' => $row['coursemoduleid'], 'userid' => $userid]);
            unset($row['id']);
            $DB->insert_record('course_modules_completion', (object) $row);
        }
        $DB->set_field(history::TABLE, 'undone', 1, ['fixlogid' => $fixlogid]);
        self::purge($courseid, $userid);
        return new fix_result(true);
    }

    /**
     * Final course grade as a fraction of the maximum, null when there is none.
     *
     * @param int $courseid
     * @param int $userid
     * @return float|null
     */
    private static function grade(int $courseid, int $userid): ?float {
        global $DB;
        $row = $DB->get_record_sql(
            "SELECT gg.finalgrade, gg.rawgrademax, gg.rawgrademin
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = :userid
              WHERE gi.courseid = :courseid AND gi.itemtype = 'course'",
            ['userid' => $userid, 'courseid' => $courseid]
        );
        if (!$row || $row->finalgrade === null || (float) $row->rawgrademax <= (float) $row->rawgrademin) {
            return null;
        }
        return round(((float) $row->finalgrade - (float) $row->rawgrademin)
            / ((float) $row->rawgrademax - (float) $row->rawgrademin), 5);
    }

    /**
     * Name of the latest certificate the person holds from the course, from the Certifications data.
     *
     * @param int $courseid
     * @param int $userid
     * @return string|null
     */
    private static function certificate(int $courseid, int $userid): ?string {
        global $DB;
        $rows = $DB->get_records_select(
            'local_chronifycompliance_cert',
            "courseid = :courseid AND userid = :userid AND certkey LIKE 't%'",
            ['courseid' => $courseid, 'userid' => $userid],
            'timecompleted DESC, id DESC',
            'id, name',
            0,
            1
        );
        $row = reset($rows);
        return $row && $row->name !== null && $row->name !== '' ? \core_text::substr($row->name, 0, 1333) : null;
    }

    /**
     * Forget the cached completion state.
     *
     * @param int $courseid
     * @param int $userid
     */
    private static function purge(int $courseid, int $userid): void {
        \cache::make('core', 'completion')->delete($userid . '_' . $courseid);
        \cache::make('core', 'coursecompletion')->delete($userid . '_' . $courseid);
    }

    /**
     * A record as a plain array.
     *
     * @param \stdClass $record
     * @return array
     */
    private static function plain(\stdClass $record): array {
        return (array) $record;
    }
}
