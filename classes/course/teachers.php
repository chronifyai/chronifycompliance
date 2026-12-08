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

namespace local_chronifycompliance\course;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\assignments;
use local_chronifycompliance\data\datasets\coursechanges;
use local_chronifycompliance\data\datasets\forums;
use local_chronifycompliance\data\datasets\usertime;

/**
 * The teachers of one course and what they do in it: grading, forum replies, edits and time; and the recent changes
 * to the course. Reads the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teachers {
    /** @var int Days of grading counted. */
    public const GRADED_DAYS = 30;
    /** @var int Days of forum replies, grading speed and changes counted. */
    public const DAYS = 90;
    /** @var int Most changes listed. */
    public const MAX_CHANGES = 20;

    /**
     * Teachers of the course with their figures, the one with the most waiting first.
     *
     * @param int $courseid
     * @param int|null $now
     * @return \stdClass[] userid, lastaccess, graded (30 days), everygraded (ever), waiting, gradedays (median days
     *     to grade, null without grading), replies, lastedit, seconds (null without time).
     */
    public static function all(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $teachers = $DB->get_records_select_menu(
            'local_chronifycompliance_gteacher',
            'pass = :pass AND courseid = :courseid AND teacherid > 0',
            ['pass' => dataset::get_complete_pass('grading'), 'courseid' => $courseid],
            '',
            'teacherid, lastaccess'
        );
        if (!$teachers) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($teachers), SQL_PARAMS_NAMED);
        $apass = dataset::get_complete_pass('assignments');
        $graded = [];
        $rows = $DB->get_recordset_sql(
            "SELECT id, graderid, timesubmitted, timegraded FROM {" . assignments::TABLE . "}
              WHERE pass = :pass AND courseid = :courseid AND graderid {$insql} AND timegraded > 0",
            $params + ['pass' => $apass, 'courseid' => $courseid]
        );
        foreach ($rows as $row) {
            $graded[(int) $row->graderid][] = $row;
        }
        $rows->close();
        $waiting = $DB->get_records_sql_menu(
            "SELECT i.teacherid, COALESCE(SUM(s.waiting), 0)
               FROM {" . assignments::TABLE_ITEM . "} i
               JOIN {" . assignments::TABLE . "} s ON s.pass = i.pass AND s.assignid = i.assignid
              WHERE i.pass = :pass AND i.courseid = :courseid AND i.teacherid {$insql}
           GROUP BY i.teacherid",
            $params + ['pass' => $apass, 'courseid' => $courseid]
        );
        $replies = $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {" . forums::TABLE . "}
              WHERE pass = :pass AND courseid = :courseid AND userid {$insql} AND isstart = 0 AND created >= :from
           GROUP BY userid",
            $params + ['pass' => dataset::get_complete_pass('forums'), 'courseid' => $courseid,
                'from' => $now - self::DAYS * DAYSECS]
        );
        $edits = $DB->get_records_sql_menu(
            "SELECT userid, MAX(timecreated) FROM {" . coursechanges::TABLE . "}
              WHERE courseid = :courseid AND userid {$insql}
           GROUP BY userid",
            $params + ['courseid' => $courseid]
        );
        $time = $DB->get_records_select_menu(
            usertime::TABLE,
            "pass = :pass AND courseid = :courseid AND userid {$insql}",
            $params + ['pass' => dataset::get_complete_pass('usertime'), 'courseid' => $courseid],
            '',
            'userid, seconds'
        );
        $out = [];
        foreach ($teachers as $userid => $lastaccess) {
            $mine = $graded[$userid] ?? [];
            $recent = array_filter($mine, fn($r) => (int) $r->timegraded >= $now - self::GRADED_DAYS * DAYSECS);
            $days = array_map(
                fn($r) => max(0, ((int) $r->timegraded - (int) $r->timesubmitted) / DAYSECS),
                array_filter($mine, fn($r) => (int) $r->timegraded >= $now - self::DAYS * DAYSECS)
            );
            $out[] = (object) [
                'userid' => (int) $userid,
                'lastaccess' => (int) $lastaccess,
                'graded' => count($recent),
                'everygraded' => count($mine),
                'waiting' => (int) ($waiting[$userid] ?? 0),
                'gradedays' => $days ? summary::median(array_values($days)) : null,
                'replies' => (int) ($replies[$userid] ?? 0),
                'lastedit' => (int) ($edits[$userid] ?? 0),
                'seconds' => isset($time[$userid]) ? (int) $time[$userid] : null,
            ];
        }
        usort($out, fn($a, $b) => [$b->waiting, $b->lastaccess] <=> [$a->waiting, $a->lastaccess]);
        return $out;
    }

    /**
     * Changes to the course in the last 90 days, newest first.
     *
     * @param int $courseid
     * @param int|null $now
     * @return \stdClass[] Rows of the course changes dataset.
     */
    public static function changes(int $courseid, ?int $now = null): array {
        global $DB;
        return array_values($DB->get_records_select(
            coursechanges::TABLE,
            'courseid = :courseid AND timecreated >= :from',
            ['courseid' => $courseid, 'from' => ($now ?? time()) - self::DAYS * DAYSECS],
            'timecreated DESC, id DESC',
            'id, userid, target, action, cmid, modname, name, timecreated',
            0,
            self::MAX_CHANGES
        ));
    }

    /**
     * A change in plain words.
     *
     * @param \stdClass $change
     * @return string
     */
    public static function describe(\stdClass $change): string {
        $key = 'coursereport:te:change:' . $change->target . ':' . $change->action;
        return get_string($key, 'local_chronifycompliance', (string) $change->name);
    }
}
