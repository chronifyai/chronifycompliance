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
use local_chronifycompliance\data\datasets\quizzes;

/**
 * One person's timeline, built from what the plugin's datasets already hold: enrolments and completions, due dates
 * passed and certificates lapsed, quiz attempts and submissions, badges, and grading done as a teacher. Not every
 * click in the log.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timeline_data {
    /** @var string Filter: completions and badges. */
    public const COMPLETIONS = 'completions';
    /** @var string Filter: enrolments. */
    public const ENROLMENTS = 'enrolments';
    /** @var string Filter: due dates and renewals. */
    public const DUE = 'due';
    /** @var string Filter: grades and attempts. */
    public const ATTEMPTS = 'attempts';
    /** @var string Filter: teaching. */
    public const TEACHING = 'teaching';
    /** @var string[] Filters in order. */
    public const FILTERS = [self::COMPLETIONS, self::ENROLMENTS, self::DUE, self::ATTEMPTS, self::TEACHING];

    /**
     * Events since a time, newest first.
     *
     * @param person $person
     * @param int $since
     * @param string[] $filters
     * @param int|null $now
     * @return \stdClass[] time, kind, filter, text (plain, see the strings learnerreport:tl:*), a (string parameters)
     */
    public static function events(person $person, int $since, array $filters = self::FILTERS, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $userid = (int) $person->user->id;
        $learning = $person->learning();
        $teaching = $person->teaching();
        $courses = $learning + $teaching;
        $name = fn($courseid) => isset($courses[$courseid]) ? $courses[$courseid]->fullname : '';
        $events = [];
        $add = function (
            int $time,
            string $kind,
            string $filter,
            array $a,
            int $courseid = 0
        ) use (
            &$events,
            $since,
            $now,
            $filters
        ) {
            if ($time >= $since && $time <= $now && in_array($filter, $filters, true)) {
                $events[] = (object) ['time' => $time, 'kind' => $kind, 'filter' => $filter, 'a' => (object) $a,
                    'courseid' => $courseid];
            }
        };
        foreach ($learning as $c) {
            $add($c->timeenrolled, 'enrolled', self::ENROLMENTS, ['course' => $c->fullname, 'sub' => $c->category]);
            if ($c->timecompleted) {
                $add($c->timecompleted, 'completed', self::COMPLETIONS, ['course' => $c->fullname, 'sub' => $c->category]);
            }
        }
        foreach (training_data::required($userid, $now) as $r) {
            if ($r->status === person::OVERDUE && $r->due && !$r->timecompleted) {
                $add($r->due, 'overdue', self::DUE, ['course' => $r->name], (int) $r->courseid);
            }
        }
        foreach (training_data::certificates($userid, $now) as $cert) {
            if ($cert->state === training_data::LAPSED) {
                $add($cert->expires, 'lapsed', self::DUE, ['course' => $cert->name, 'sub' => $cert->course], (int) $cert->courseid);
            }
        }
        $pass = dataset::get_complete_pass('quizzes');
        $rs = $DB->get_recordset_sql(
            "SELECT a.id, a.courseid, a.attempt, a.score, a.passed, a.timefinish, i.name
               FROM {" . quizzes::TABLE . "} a
          LEFT JOIN {" . quizzes::TABLE_ITEM . "} i ON i.pass = a.pass AND i.quizid = a.quizid
              WHERE a.pass = :pass AND a.userid = :userid AND a.timefinish >= :since",
            ['pass' => $pass, 'userid' => $userid, 'since' => $since]
        );
        foreach ($rs as $r) {
            $add((int) $r->timefinish, 'quiz', self::ATTEMPTS, ['name' => (string) $r->name, 'attempt' => (int) $r->attempt,
                'score' => round((float) $r->score) . '%', 'course' => $name((int) $r->courseid),
                'passed' => (int) $r->passed], (int) $r->courseid);
        }
        $rs->close();
        $pass = dataset::get_complete_pass('assignments');
        $rs = $DB->get_recordset_sql(
            "SELECT s.id, s.assignid, s.courseid, s.timesubmitted, s.late, a.name
               FROM {" . assignments::TABLE . "} s
          LEFT JOIN {assign} a ON a.id = s.assignid
              WHERE s.pass = :pass AND s.userid = :userid AND s.timesubmitted >= :since",
            ['pass' => $pass, 'userid' => $userid, 'since' => $since]
        );
        foreach ($rs as $r) {
            $add(
                (int) $r->timesubmitted,
                (int) $r->late ? 'submittedlate' : 'submitted',
                self::ATTEMPTS,
                ['name' => (string) $r->name, 'course' => $name((int) $r->courseid)],
                (int) $r->courseid
            );
        }
        $rs->close();
        if ($teaching && in_array(self::TEACHING, $filters, true)) {
            // Grading as a teacher: one event per course and day.
            $graded = [];
            $rs = $DB->get_recordset_select(
                assignments::TABLE,
                'pass = :pass AND graderid = :userid AND timegraded >= :since',
                ['pass' => $pass, 'userid' => $userid, 'since' => $since],
                '',
                'id, courseid, timegraded'
            );
            foreach ($rs as $r) {
                $key = (int) $r->courseid . '-' . usergetmidnight((int) $r->timegraded);
                $graded[$key] = $graded[$key] ?? ['time' => 0, 'count' => 0, 'courseid' => (int) $r->courseid];
                $graded[$key]['count']++;
                $graded[$key]['time'] = max($graded[$key]['time'], (int) $r->timegraded);
            }
            $rs->close();
            foreach ($graded as $g) {
                $add(
                    $g['time'],
                    'graded',
                    self::TEACHING,
                    ['count' => $g['count'], 'course' => $name($g['courseid'])],
                    $g['courseid']
                );
            }
        }
        $pass = dataset::get_complete_pass('badges');
        $rs = $DB->get_recordset_sql(
            "SELECT b.id, b.dateissued, i.name
               FROM {" . badges::TABLE . "} b
          LEFT JOIN {" . badges::TABLE_ITEM . "} i ON i.pass = b.pass AND i.badgeid = b.badgeid
              WHERE b.pass = :pass AND b.userid = :userid AND b.dateissued >= :since",
            ['pass' => $pass, 'userid' => $userid, 'since' => $since]
        );
        foreach ($rs as $r) {
            $add((int) $r->dateissued, 'badge', self::COMPLETIONS, ['name' => (string) $r->name]);
        }
        $rs->close();
        $events = array_values($person->mine($events));
        usort($events, fn($a, $b) => $b->time <=> $a->time);
        return $events;
    }
}
