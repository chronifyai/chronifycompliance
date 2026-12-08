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
use local_chronifycompliance\data\datasets\coursechanges;
use local_chronifycompliance\data\datasets\overdue;
use local_chronifycompliance\data\datasets\progress;

/**
 * Suggested for learners: resets only, never due date extensions.
 *
 * - Take the new version: an overdue learner with 80% or more done whose remaining activity changed after their last
 *   result in it. Clearing that activity's completion lets them take it again.
 * - Open again for the renewal: a learner whose renewal lapsed and who has not started again. Their completion is reset
 *   for this year's renewal, the past completion kept.
 *
 * Each goes through fix\fixer (preview, fix log, undo).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class suggest {
    /** @var string Clear one activity. */
    public const ACTIVITY = 'activity';
    /** @var string Reset the course for the renewal. */
    public const RENEWAL = 'renewal';
    /** @var float Share done for Take the new version. */
    public const DONE = 0.8;
    /** @var int Days of activity changes looked at. */
    public const CHANGE_DAYS = 180;
    /** @var int Suggestions of each kind per course. */
    public const LIMIT = 10;

    /**
     * Suggestions in a course.
     *
     * @param int $courseid
     * @param int|null $now
     * @param int $userid One learner only, 0 for all.
     * @return \stdClass[] kind, userid, cmid (activity), done (percent), due, changed (time), completed (renewal), expires
     */
    public static function for_course(int $courseid, ?int $now = null, int $userid = 0): array {
        return array_merge(self::activities($courseid, $now ?? time(), $userid), self::renewals(
            $courseid,
            $now ?? time(),
            $userid
        ));
    }

    /**
     * Suggestions for one learner in every course they are overdue or lapsed in.
     *
     * @param int $userid
     * @param int|null $now
     * @return \stdClass[]
     */
    public static function for_user(int $userid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $courses = array_unique(array_merge(
            $DB->get_fieldset_select(
                overdue::TABLE,
                'courseid',
                'pass = :pass AND userid = :userid AND due < :now',
                ['pass' => dataset::get_complete_pass('overdue'), 'userid' => $userid, 'now' => $now]
            ),
            $DB->get_fieldset_select(
                'local_chronifycompliance_cert',
                'courseid',
                'pass = :pass AND userid = :userid AND expires > 0 AND expires < :now',
                ['pass' => dataset::get_complete_pass('certifications'), 'userid' => $userid, 'now' => $now]
            )
        ));
        $out = [];
        foreach ($courses as $courseid) {
            foreach (self::for_course((int) $courseid, $now, $userid) as $s) {
                $out[] = $s;
            }
        }
        return $out;
    }

    /**
     * Take the new version.
     *
     * @param int $courseid
     * @param int $now
     * @param int $userid
     * @return \stdClass[]
     */
    private static function activities(int $courseid, int $now, int $userid): array {
        global $DB;
        $params = ['pass' => dataset::get_complete_pass('overdue'), 'ppass' => dataset::get_complete_pass('progress'),
            'courseid' => $courseid, 'now' => $now, 'done' => (int) round(self::DONE * 10)];
        $one = '';
        if ($userid) {
            $one = 'AND o.userid = :userid';
            $params['userid'] = $userid;
        }
        $late = $DB->get_records_sql(
            "SELECT o.userid, MIN(o.due) AS due, MAX(p.done) AS done, MAX(p.total) AS total
               FROM {" . overdue::TABLE . "} o
               JOIN {" . progress::TABLE . "} p ON p.pass = :ppass AND p.courseid = o.courseid AND p.userid = o.userid
              WHERE o.pass = :pass AND o.courseid = :courseid AND o.timecompleted = 0 AND o.due < :now {$one}
                    AND p.timecompleted = 0 AND p.total > 0 AND p.done < p.total AND p.done * 10 >= p.total * :done
           GROUP BY o.userid",
            $params
        );
        if (!$late) {
            return [];
        }
        $changes = $DB->get_records_sql_menu(
            "SELECT cmid, MAX(timecreated) FROM {" . coursechanges::TABLE . "}
              WHERE courseid = :courseid AND cmid > 0 AND target = 'module' AND action = 'updated' AND timecreated >= :from
           GROUP BY cmid",
            ['courseid' => $courseid, 'from' => $now - self::CHANGE_DAYS * DAYSECS]
        );
        if (!$changes) {
            return [];
        }
        [$cmsql, $cmparams] = $DB->get_in_or_equal(array_keys($changes), SQL_PARAMS_NAMED, 'cm');
        [$usql, $uparams] = $DB->get_in_or_equal(array_keys($late), SQL_PARAMS_NAMED, 'u');
        // Their result in a changed activity, not complete, from before the change.
        $rows = $DB->get_records_select(
            'course_modules_completion',
            "coursemoduleid {$cmsql} AND userid {$usql} AND completionstate IN (0, 3)",
            $cmparams + $uparams,
            'timemodified',
            'id, coursemoduleid, userid, timemodified'
        );
        $out = [];
        foreach ($rows as $row) {
            $changed = (int) $changes[(int) $row->coursemoduleid];
            if ((int) $row->timemodified >= $changed || isset($out[(int) $row->userid])) {
                continue;
            }
            $l = $late[(int) $row->userid];
            $out[(int) $row->userid] = (object) ['kind' => self::ACTIVITY, 'courseid' => $courseid,
                'userid' => (int) $row->userid, 'cmid' => (int) $row->coursemoduleid, 'changed' => $changed,
                'attempt' => (int) $row->timemodified, 'due' => (int) $l->due, 'doneof' => (int) $l->done,
                'total' => (int) $l->total, 'done' => (int) round(100 * $l->done / $l->total)];
        }
        return array_slice(array_values($out), 0, self::LIMIT);
    }

    /**
     * Open again for the renewal: lapsed, not started again.
     *
     * @param int $courseid
     * @param int $now
     * @param int $userid
     * @return \stdClass[]
     */
    private static function renewals(int $courseid, int $now, int $userid): array {
        $out = [];
        foreach (\local_chronifycompliance\recert\ready::people($courseid, $now) as $row) {
            if ((int) $row->expires > $now || ($userid && (int) $row->userid !== $userid)) {
                continue;
            }
            $out[] = (object) ['kind' => self::RENEWAL, 'courseid' => $courseid, 'userid' => (int) $row->userid,
                'cmid' => 0, 'completed' => (int) $row->timecompleted, 'expires' => (int) $row->expires, 'done' => 100];
            if (count($out) >= self::LIMIT) {
                break;
            }
        }
        return $out;
    }

    /**
     * Words for one suggestion: why, what we suggest, what the preview says.
     *
     * @param \stdClass $s
     * @param \stdClass $user
     * @return array why (lines), what, whatcourse (naming the course), preview
     */
    public static function words(\stdClass $s, \stdClass $user): array {
        $c = 'local_chronifycompliance';
        $date = fn(int $t) => userdate($t, get_string('strftimedateshort', 'langconfig'));
        if ($s->kind === self::ACTIVITY) {
            $cm = get_fast_modinfo($s->courseid, -1)->cms[$s->cmid] ?? null;
            $a = (object) ['name' => fullname($user), 'activity' => $cm ? format_string($cm->name) : '',
                'due' => $date($s->due), 'done' => $s->doneof, 'total' => $s->total, 'changed' => $date($s->changed)];
            return ['why' => [get_string('suggest:activity:why1', $c, $a), get_string('suggest:activity:why2', $c, $a)],
                'what' => get_string('suggest:activity:what', $c, $a),
                'whatcourse' => get_string('suggest:activity:what', $c, $a),
                'preview' => get_string('suggest:activity:preview', $c, $a)];
        }
        $a = (object) ['name' => fullname($user), 'course' => format_string(get_course($s->courseid)->fullname),
            'year' => userdate($s->completed, '%Y'), 'lapsed' => $date($s->expires)];
        return ['why' => [get_string('suggest:renewal:why', $c, $a)],
            'what' => get_string('suggest:renewal:what', $c, $a),
            'whatcourse' => get_string('suggest:renewal:whatcourse', $c, $a),
            'preview' => get_string('suggest:renewal:preview', $c, $a)];
    }

    /**
     * Apply one, through the fixer.
     *
     * @param \stdClass $s
     * @param int $byuserid
     * @return int|null Fix log id.
     */
    public static function apply(\stdClass $s, int $byuserid): ?int {
        if ($s->kind === self::ACTIVITY) {
            return \local_chronifycompliance\fix\fixer::reset_activity($s->courseid, $s->cmid, $s->userid, $byuserid);
        }
        return \local_chronifycompliance\fix\fixer::reset_completion(
            $s->courseid,
            $s->userid,
            \local_chronifycompliance\recert\history::NOW,
            $byuserid
        );
    }

    /**
     * Find one suggestion again (for the preview and confirm), so nothing is applied that is no longer suggested.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $kind
     * @return \stdClass|null
     */
    public static function find(int $courseid, int $userid, string $kind): ?\stdClass {
        foreach (self::for_course($courseid, null, $userid) as $s) {
            if ($s->kind === $kind) {
                return $s;
            }
        }
        return null;
    }
}
