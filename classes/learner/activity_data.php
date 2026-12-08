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

namespace local_chronifycompliance\learner;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\assignments;
use local_chronifycompliance\data\datasets\badges;
use local_chronifycompliance\data\datasets\competencies;
use local_chronifycompliance\data\datasets\forums;
use local_chronifycompliance\data\datasets\grades;
use local_chronifycompliance\data\datasets\messages;
use local_chronifycompliance\data\datasets\quizzes;

/**
 * One person's grades, quizzes, assignments, forum posts, badges, competencies and message counts, from the plugin's
 * datasets. A few small reads of the person's own rows in Moodle fill in what the datasets do not keep: the due
 * dates of assignments not submitted, an assignment's grade, a quiz's allowed attempts and pass mark, a badge's expiry.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_data {
    /** @var string Assignment state: graded. */
    public const GRADED = 'graded';
    /** @var string Assignment state: submitted, waiting for a grade. */
    public const SUBMITTED = 'submitted';
    /** @var string Assignment state: submitted after the due date. */
    public const LATE = 'late';
    /** @var string Assignment state: due date passed, nothing submitted. */
    public const MISSING = 'missing';
    /** @var int Most rows in a list. */
    public const MAX_ROWS = 50;

    /**
     * Course grades in the courses they learn in, with the course average.
     *
     * @param int $userid
     * @param int[] $courseids
     * @return \stdClass[] courseid, percent, gradepass, passed, average
     */
    public static function grades(int $userid, array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $pass = dataset::get_complete_pass('grades');
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT g.courseid, g.percent, g.gradepass, g.passed,
                    (SELECT AVG(a.percent) FROM {" . grades::TABLE . "} a WHERE a.pass = :pass2 AND a.courseid = g.courseid)
                    AS average
               FROM {" . grades::TABLE . "} g
              WHERE g.pass = :pass AND g.userid = :userid AND g.courseid {$insql}",
            $params + ['pass' => $pass, 'pass2' => $pass, 'userid' => $userid]
        );
        return array_values(array_map(fn($r) => (object) ['courseid' => (int) $r->courseid, 'percent' => (float) $r->percent,
            'gradepass' => (float) $r->gradepass, 'passed' => (bool) $r->passed, 'average' => (float) $r->average], $rows));
    }

    /**
     * Quizzes they attempted: attempts, best score, pass mark, allowed attempts and the last attempt.
     *
     * @param int $userid
     * @return \stdClass[] quizid, cmid, courseid, name, attempts, allowed, best, gradepass (percent), passed, last
     */
    public static function quizzes(int $userid): array {
        global $DB;
        $pass = dataset::get_complete_pass('quizzes');
        $rows = $DB->get_records_sql(
            "SELECT a.quizid, MAX(a.cmid) AS cmid, MAX(a.courseid) AS courseid, COUNT(1) AS attempts, MAX(a.score) AS best,
                    MAX(a.passed) AS passed, MAX(a.timefinish) AS last, MAX(i.name) AS name
               FROM {" . quizzes::TABLE . "} a
          LEFT JOIN {" . quizzes::TABLE_ITEM . "} i ON i.pass = a.pass AND i.quizid = a.quizid
              WHERE a.pass = :pass AND a.userid = :userid
           GROUP BY a.quizid
           ORDER BY MAX(a.timefinish) DESC",
            ['pass' => $pass, 'userid' => $userid],
            0,
            self::MAX_ROWS
        );
        if (!$rows) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
        $quiz = $DB->get_records_select('quiz', "id {$insql}", $params, '', 'id, attempts, grade, sumgrades');
        $items = $DB->get_records_select(
            'grade_items',
            "itemtype = 'mod' AND itemmodule = 'quiz' AND iteminstance {$insql}",
            $params,
            '',
            'iteminstance, gradepass, grademax'
        );
        $out = [];
        foreach ($rows as $r) {
            $item = $items[$r->quizid] ?? null;
            $out[] = (object) [
                'quizid' => (int) $r->quizid, 'cmid' => (int) $r->cmid, 'courseid' => (int) $r->courseid,
                'name' => (string) $r->name, 'attempts' => (int) $r->attempts,
                'allowed' => (int) ($quiz[$r->quizid]->attempts ?? 0), 'best' => (float) $r->best,
                'gradepass' => $item && (float) $item->grademax > 0 ? (float) $item->gradepass / (float) $item->grademax * 100 : 0,
                'grademax' => $item ? (float) $item->grademax : 0,
                'passed' => (bool) $r->passed, 'last' => (int) $r->last,
            ];
        }
        return $out;
    }

    /**
     * Assignments in the courses they learn in: submitted (late, waiting, graded with the grade) and those past their
     * due date with nothing submitted.
     *
     * @param int $userid
     * @param int[] $courseids
     * @param int|null $now
     * @return \stdClass[] assignid, cmid, courseid, name, due, submitted, grade (text), state
     */
    public static function assignments(int $userid, array $courseids, ?int $now = null): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $now = $now ?? time();
        $pass = dataset::get_complete_pass('assignments');
        $subs = $DB->get_records_sql(
            "SELECT s.assignid, s.cmid, s.courseid, s.timesubmitted, s.duedate, s.late, s.waiting, s.timegraded
               FROM {" . assignments::TABLE . "} s
              WHERE s.pass = :pass AND s.userid = :userid",
            ['pass' => $pass, 'userid' => $userid]
        );
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $assigns = $DB->get_records_select(
            'assign',
            "course {$insql} AND duedate > 0 AND duedate < :now",
            $params + ['now' => $now],
            'duedate DESC',
            'id, course, name, duedate',
            0,
            self::MAX_ROWS
        );
        $ids = array_unique(array_merge(array_keys($subs), array_keys($assigns)));
        if (!$ids) {
            return [];
        }
        [$idsql, $idparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $names = $DB->get_records_select_menu('assign', "id {$idsql}", $idparams, '', 'id, name');
        $grades = $DB->get_records_sql(
            "SELECT gi.iteminstance, gg.finalgrade, gi.grademax
               FROM {grade_items} gi
               JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = :userid
              WHERE gi.itemtype = 'mod' AND gi.itemmodule = 'assign' AND gi.iteminstance {$idsql} AND gg.finalgrade IS NOT NULL",
            $idparams + ['userid' => $userid]
        );
        $out = [];
        foreach ($ids as $id) {
            $s = $subs[$id] ?? null;
            if (!$s && !isset($assigns[$id])) {
                continue;
            }
            $grade = isset($grades[$id])
                ? format_float($grades[$id]->finalgrade, 0) . ' / ' . format_float($grades[$id]->grademax, 0) : '';
            $state = !$s ? self::MISSING : ($grade !== '' || (int) $s->timegraded ? self::GRADED
                : ((int) $s->late ? self::LATE : self::SUBMITTED));
            $out[] = (object) [
                'assignid' => (int) $id,
                'courseid' => $s ? (int) $s->courseid : (int) $assigns[$id]->course,
                'name' => (string) ($names[$id] ?? ''),
                'due' => $s ? (int) $s->duedate : (int) $assigns[$id]->duedate,
                'submitted' => $s ? (int) $s->timesubmitted : 0,
                'late' => $s && (int) $s->late,
                'waiting' => $s && (int) $s->waiting,
                'grade' => $grade,
                'state' => $state,
            ];
        }
        $rank = [self::MISSING => 0, self::LATE => 1, self::SUBMITTED => 2, self::GRADED => 3];
        usort($out, fn($a, $b) => [$rank[$a->state], -$a->due] <=> [$rank[$b->state], -$b->due]);
        return array_slice($out, 0, self::MAX_ROWS);
    }

    /**
     * Forum posts since a time, per forum: their posts, replies others made in discussions they started, last post.
     *
     * @param int $userid
     * @param int $since
     * @return \stdClass[] forumid, courseid, name, posts, started, replies, last
     */
    public static function forums(int $userid, int $since): array {
        global $DB;
        $pass = dataset::get_complete_pass('forums');
        $rows = $DB->get_records_sql(
            "SELECT p.forumid, MAX(p.courseid) AS courseid, COUNT(1) AS posts, SUM(p.isstart) AS started, MAX(p.created) AS last,
                    MAX(i.name) AS name
               FROM {" . forums::TABLE . "} p
          LEFT JOIN {" . forums::TABLE_ITEM . "} i ON i.pass = p.pass AND i.forumid = p.forumid
              WHERE p.pass = :pass AND p.userid = :userid AND p.created >= :since
           GROUP BY p.forumid
           ORDER BY MAX(p.created) DESC",
            ['pass' => $pass, 'userid' => $userid, 'since' => $since],
            0,
            self::MAX_ROWS
        );
        $replies = $DB->get_records_sql_menu(
            "SELECT o.forumid, COUNT(1)
               FROM {" . forums::TABLE . "} o
              WHERE o.pass = :pass AND o.userid <> :userid AND o.isstart = 0 AND o.created >= :since
                    AND o.discussionid IN (SELECT s.discussionid FROM {" . forums::TABLE . "} s
                                            WHERE s.pass = :pass2 AND s.userid = :userid2 AND s.isstart = 1)
           GROUP BY o.forumid",
            ['pass' => $pass, 'pass2' => $pass, 'userid' => $userid, 'userid2' => $userid, 'since' => $since]
        );
        return array_values(array_map(fn($r) => (object) ['forumid' => (int) $r->forumid, 'courseid' => (int) $r->courseid,
            'name' => (string) $r->name, 'posts' => (int) $r->posts, 'started' => (int) $r->started,
            'replies' => (int) ($replies[$r->forumid] ?? 0), 'last' => (int) $r->last], $rows));
    }

    /**
     * Badges they hold, newest first, with the expiry.
     *
     * @param int $userid
     * @return \stdClass[] name, courseid, issued, expires
     */
    public static function badges(int $userid): array {
        global $DB;
        $pass = dataset::get_complete_pass('badges');
        $rows = $DB->get_records_sql(
            "SELECT b.badgeid, MAX(b.courseid) AS courseid, MAX(b.dateissued) AS issued, MAX(i.name) AS name
               FROM {" . badges::TABLE . "} b
          LEFT JOIN {" . badges::TABLE_ITEM . "} i ON i.pass = b.pass AND i.badgeid = b.badgeid
              WHERE b.pass = :pass AND b.userid = :userid
           GROUP BY b.badgeid
           ORDER BY MAX(b.dateissued) DESC",
            ['pass' => $pass, 'userid' => $userid],
            0,
            self::MAX_ROWS
        );
        if (!$rows) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
        $expiry = $DB->get_records_sql_menu(
            "SELECT bi.badgeid, MAX(bi.dateexpire) FROM {badge_issued} bi
              WHERE bi.userid = :userid AND bi.badgeid {$insql} GROUP BY bi.badgeid",
            $params + ['userid' => $userid]
        );
        return array_values(array_map(fn($r) => (object) ['name' => (string) $r->name, 'courseid' => (int) $r->courseid,
            'issued' => (int) $r->issued, 'expires' => (int) ($expiry[$r->badgeid] ?? 0)], $rows));
    }

    /**
     * Competencies in their learning plans with the rating.
     *
     * @param int $userid
     * @return \stdClass[] name, framework, state (competencies::PROFICIENT, IN_PROGRESS or NOT_STARTED)
     */
    public static function competencies(int $userid): array {
        global $DB;
        $pass = dataset::get_complete_pass('competencies');
        $rows = $DB->get_records_sql(
            "SELECT u.competencyid, MAX(u.state) AS state, MAX(i.name) AS name, MAX(i.framework) AS framework
               FROM {" . competencies::TABLE . "} u
          LEFT JOIN {" . competencies::TABLE_ITEM . "} i ON i.pass = u.pass AND i.competencyid = u.competencyid
              WHERE u.pass = :pass AND u.userid = :userid
           GROUP BY u.competencyid
           ORDER BY MAX(u.state) DESC, MAX(i.name)",
            ['pass' => $pass, 'userid' => $userid]
        );
        return array_values(array_map(fn($r) => (object) ['name' => (string) $r->name, 'framework' => (string) $r->framework,
            'state' => (int) $r->state], $rows));
    }

    /**
     * Messages they sent since a time (counts only).
     *
     * @param int $userid
     * @param int $since
     * @return int
     */
    public static function messages_sent(int $userid, int $since): int {
        global $DB;
        return (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(messages), 0) FROM {" . messages::TABLE . "}
              WHERE pass = :pass AND userid = :userid AND day >= :since",
            ['pass' => dataset::get_complete_pass('messages'), 'userid' => $userid, 'since' => usergetmidnight($since)]
        );
    }
}
