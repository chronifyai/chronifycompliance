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

namespace local_chronifycompliance\reach;

use local_chronifycompliance\course\risk_explain;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\report\risk_score;

/**
 * Reach out: for a teacher, up to five learners per course to reach out to this week, At risk first, then Watch, then
 * the longest since last access. Marking someone as contacted keeps them off the list for 14 days unless a new reason
 * appears; Dismiss (the risk label's own) hides them until their reasons change.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reachout {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var string Contacts table. */
    public const TABLE = 'local_chronifycompliance_contact';
    /** @var string Capability, in the course. */
    public const CAPABILITY = 'local/chronifycompliance:viewreachout';
    /** @var int Learners per course. */
    public const PER_COURSE = 5;
    /** @var int Days a contacted learner stays off the list. */
    public const QUIET_DAYS = 14;
    /** @var int Days contacts are kept. */
    public const KEEP_DAYS = 90;
    /** @var int Courses an administrator who teaches none sees. */
    public const ADMIN_COURSES = 10;

    /**
     * The courses a person reaches out in: the ones they teach with the capability. A site administrator who teaches
     * none sees the courses with most learners at risk.
     *
     * @param int $userid
     * @return int[]
     */
    public static function courses(int $userid): array {
        global $DB;
        $out = [];
        foreach (enrol_get_all_users_courses($userid, true, 'id') as $course) {
            $context = \context_course::instance((int) $course->id);
            if (has_capability(self::CAPABILITY, $context, $userid) && has_capability('moodle/course:update', $context, $userid)) {
                $out[] = (int) $course->id;
            }
        }
        if (!$out && is_siteadmin($userid)) {
            $medium = (int) (new risk_score())->get('risk_band_medium');
            $out = array_map('intval', array_keys($DB->get_records_sql_menu(
                "SELECT courseid, COUNT(1) FROM {" . progress::TABLE . "}
                  WHERE pass = :pass AND timecompleted = 0 AND dismissed = 0 AND risk >= :medium
               GROUP BY courseid ORDER BY COUNT(1) DESC, courseid",
                ['pass' => dataset::get_complete_pass('progress'), 'medium' => $medium],
                0,
                self::ADMIN_COURSES
            )));
        }
        return $out;
    }

    /**
     * Whether a person can open Reach out.
     *
     * @param int $userid
     * @return bool
     */
    public static function can_view(int $userid): bool {
        return is_siteadmin($userid) || (bool) self::courses($userid);
    }

    /**
     * The list: courses with their learners to reach out to.
     *
     * @param int[] $courseids
     * @param bool $withcontacted Keep the learners contacted lately, marked as such.
     * @param int|null $now
     * @return array courseid => [course, learners, atrisk, picked (\stdClass[]: userid, band, risk, reasons, parts,
     *     lastaccess, nextcmid, nextmins, contacted (\stdClass|null))]
     */
    public static function get(array $courseids, bool $withcontacted = false, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $out = [];
        if (!$courseids) {
            return $out;
        }
        $risk = new risk_score();
        $medium = (int) $risk->get('risk_band_medium');
        $high = (int) $risk->get('risk_band_high');
        $pass = dataset::get_complete_pass('progress');
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $totals = $DB->get_records_sql(
            "SELECT courseid, COUNT(1) AS learners, SUM(CASE WHEN risk >= :high THEN 1 ELSE 0 END) AS atrisk
               FROM {" . progress::TABLE . "}
              WHERE pass = :pass AND courseid {$insql}
           GROUP BY courseid",
            $params + ['pass' => $pass, 'high' => $high]
        );
        $contacts = self::contacts($courseids, $now);
        $teachers = self::teacher_rows($courseids);
        $courses = $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname, enddate');
        foreach ($courseids as $courseid) {
            if (!isset($courses[$courseid])) {
                continue;
            }
            $rows = $DB->get_records_select(
                progress::TABLE,
                'pass = :pass AND courseid = :courseid AND timecompleted = 0 AND dismissed = 0 AND risk >= :medium',
                ['pass' => $pass, 'courseid' => $courseid, 'medium' => $medium],
                'risk DESC, lastaccess ASC, userid ASC',
                'id, userid, risk, reasons, parts, lastaccess, nextcmid, nextmins, timeenrolled'
            );
            $picked = [];
            foreach ($rows as $row) {
                if (isset($teachers[$courseid . '-' . $row->userid])) {
                    continue;
                }
                $reasons = array_values(array_filter(explode(',', (string) $row->reasons)));
                $contact = $contacts[$courseid . '-' . $row->userid] ?? null;
                $quiet = $contact && !array_diff($reasons, explode(',', (string) $contact->reasons));
                if ($quiet && !$withcontacted) {
                    continue;
                }
                $row->band = (int) $row->risk >= $high ? risk_score::HIGH : risk_score::MEDIUM;
                $row->reasonlist = $reasons;
                $row->contacted = $quiet ? $contact : null;
                $picked[] = $row;
                if (count(array_filter($picked, fn($p) => !$p->contacted)) >= self::PER_COURSE) {
                    break;
                }
            }
            // Bring every picked person's late contact to the bottom of the course.
            usort($picked, fn($a, $b) => [(bool) $a->contacted] <=> [(bool) $b->contacted]);
            $total = $totals[$courseid] ?? null;
            $out[$courseid] = ['course' => $courses[$courseid], 'learners' => $total ? (int) $total->learners : 0,
                'atrisk' => $total ? (int) $total->atrisk : 0, 'picked' => $picked];
        }
        return $out;
    }

    /**
     * How many learners a person has to reach out to this week, over their courses.
     *
     * @param int $userid
     * @param int|null $now
     * @return int
     */
    public static function count_for(int $userid, ?int $now = null): int {
        $count = 0;
        foreach (self::get(self::courses($userid), false, $now) as $c) {
            $count += count($c['picked']);
        }
        return $count;
    }

    /**
     * How many in one course.
     *
     * @param int $courseid
     * @param int|null $now
     * @return int
     */
    public static function count_course(int $courseid, ?int $now = null): int {
        return count(self::get([$courseid], false, $now)[$courseid]['picked'] ?? []);
    }

    /**
     * Latest contacts in the last 14 days, by course and learner.
     *
     * @param int[] $courseids
     * @param int $now
     * @return \stdClass[] "courseid-userid" => contact
     */
    private static function contacts(array $courseids, int $now): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $out = [];
        $rows = $DB->get_records_select(
            self::TABLE,
            "courseid {$insql} AND timecreated >= :since",
            $params + ['since' => $now - self::QUIET_DAYS * DAYSECS],
            'timecreated ASC'
        );
        foreach ($rows as $row) {
            $out[$row->courseid . '-' . $row->userid] = $row;
        }
        return $out;
    }

    /**
     * Teachers of the courses, left out of the list.
     *
     * @param int[] $courseids
     * @return array "courseid-userid" => true
     */
    private static function teacher_rows(array $courseids): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $out = [];
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_gteacher',
            "pass = :pass AND courseid {$insql}",
            $params + ['pass' => dataset::get_complete_pass('grading')],
            '',
            'id, courseid, teacherid'
        );
        foreach ($rows as $row) {
            $out[$row->courseid . '-' . $row->teacherid] = true;
        }
        $rows->close();
        return $out;
    }

    /**
     * Mark a learner as contacted: off the list for 14 days unless a new reason appears.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $byuserid
     * @param int|null $now
     * @return int Contact id.
     */
    public static function mark_contacted(int $courseid, int $userid, int $byuserid, ?int $now = null): int {
        global $DB;
        $row = risk_explain::row($courseid, $userid);
        return (int) $DB->insert_record(self::TABLE, ['courseid' => $courseid, 'userid' => $userid, 'byuserid' => $byuserid,
            'reasons' => $row ? (string) $row->reasons : '', 'timecreated' => $now ?? time()]);
    }

    /**
     * Undo a contact mark.
     *
     * @param int $contactid
     * @param int $byuserid Only the person who marked it.
     */
    public static function unmark(int $contactid, int $byuserid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $contactid, 'byuserid' => $byuserid]);
    }

    /**
     * A reason in a few words.
     *
     * @param string $reason
     * @param array $parts Decoded parts.
     * @param int $now
     * @return string
     */
    public static function reason(string $reason, array $parts, int $now): string {
        return risk_explain::reason($reason, $parts[$reason]['facts'] ?? [], $now);
    }
}
