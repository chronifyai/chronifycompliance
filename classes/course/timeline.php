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
use local_chronifycompliance\data\datasets\overdue;
use local_chronifycompliance\score\health_score;

/**
 * What happened in one course, newest first: completions and enrolments by day, due dates and learners who became
 * overdue, teacher changes, new forum discussions, changes in health and prepared messages sent. Reads the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class timeline {
    /** @var string Kind: completions. */
    public const COMPLETIONS = 'completions';
    /** @var string Kind: enrolments. */
    public const ENROLMENTS = 'enrolments';
    /** @var string Kind: due dates and renewals. */
    public const DUE = 'due';
    /** @var string Kind: teacher changes. */
    public const TEACHER = 'teacher';
    /** @var string Kind: forum discussions. */
    public const FORUMS = 'forums';
    /** @var string Kind: health. */
    public const HEALTH = 'health';
    /** @var string Kind: prepared messages sent from the course report. */
    public const MESSAGES = 'messages';
    /** @var string[] Kinds, in filter order. */
    public const KINDS = [self::COMPLETIONS, self::ENROLMENTS, self::DUE, self::TEACHER, self::FORUMS, self::HEALTH,
        self::MESSAGES];
    /** @var int[] Periods, in days. */
    public const PERIODS = [7, 30, 90, 365];
    /** @var int Default period. */
    public const DEFAULT_PERIOD = 90;
    /** @var int Most events shown. */
    public const MAX_EVENTS = 60;
    /** @var int Points of health a week that count as a change. */
    public const HEALTH_STEP = 5;

    /**
     * Events of the course, newest first.
     *
     * @param \stdClass $course
     * @param int $days Period.
     * @param string[] $kinds Kinds to include.
     * @param int|null $now
     * @return array[] time, kind (one of KINDS), type (completed, enrolled, overdue, due, edit, forum, health), tone,
     *     and the words: count, userid, name, extra (sub line values).
     */
    public static function events(\stdClass $course, int $days, array $kinds, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $id = (int) $course->id;
        $from = $now - $days * DAYSECS;
        $events = [];
        $want = array_flip($kinds);
        $day = fn(int $t) => usergetmidnight($t);
        $ppass = dataset::get_complete_pass('progress');
        if (isset($want[self::COMPLETIONS]) || isset($want[self::ENROLMENTS])) {
            $rows = $DB->get_recordset_select(
                'local_chronifycompliance_progress',
                'pass = :pass AND courseid = :courseid AND (timecompleted >= :from1 OR timeenrolled >= :from2)',
                ['pass' => $ppass, 'courseid' => $id, 'from1' => $from, 'from2' => $from],
                '',
                'id, userid, timeenrolled, timecompleted'
            );
            $done = [];
            $enrolled = [];
            foreach ($rows as $row) {
                if ((int) $row->timecompleted >= $from) {
                    $done[$day((int) $row->timecompleted)][] = [(int) $row->timecompleted, (int) $row->userid];
                }
                if ((int) $row->timeenrolled >= $from) {
                    $enrolled[$day((int) $row->timeenrolled)][] = (int) $row->timeenrolled;
                }
            }
            $rows->close();
            if (isset($want[self::COMPLETIONS])) {
                foreach ($done as $list) {
                    $events[] = ['time' => max(array_column($list, 0)), 'kind' => self::COMPLETIONS, 'type' => 'completed',
                        'tone' => 'lime', 'count' => count($list), 'userid' => count($list) === 1 ? $list[0][1] : 0];
                }
            }
            if (isset($want[self::ENROLMENTS])) {
                foreach ($enrolled as $list) {
                    $events[] = ['time' => max($list), 'kind' => self::ENROLMENTS, 'type' => 'enrolled', 'tone' => 'white',
                        'count' => count($list)];
                }
            }
        }
        if (isset($want[self::DUE])) {
            $rows = $DB->get_records_sql(
                "SELECT due, COUNT(DISTINCT userid) AS n
                   FROM {" . overdue::TABLE . "}
                  WHERE pass = :pass AND courseid = :courseid AND due >= :from AND due < :now
                        AND (kind = :renewal OR timecompleted = 0)
               GROUP BY due",
                ['pass' => dataset::get_complete_pass('overdue'), 'courseid' => $id, 'from' => $from, 'now' => $now,
                    'renewal' => overdue::KIND_RENEWAL]
            );
            $byday = [];
            foreach ($rows as $row) {
                $byday[$day((int) $row->due)] = ($byday[$day((int) $row->due)] ?? 0) + (int) $row->n;
            }
            foreach ($byday as $time => $n) {
                $events[] = ['time' => $time, 'kind' => self::DUE, 'type' => 'overdue', 'tone' => 'crit', 'count' => $n];
            }
            foreach (assessment::assignments($id, $now) as $a) {
                if ($a->due >= $from && $a->due < $now) {
                    $events[] = ['time' => $a->due, 'kind' => self::DUE, 'type' => 'due', 'tone' => 'amber', 'name' => $a->name,
                        'extra' => ['submitted' => $a->submitted, 'late' => $a->late]];
                }
            }
        }
        if (isset($want[self::TEACHER])) {
            foreach (
                $DB->get_records_select(
                    coursechanges::TABLE,
                    'courseid = :courseid AND timecreated >= :from',
                    ['courseid' => $id, 'from' => $from],
                    'timecreated DESC',
                    'id, userid, target, action, cmid, modname, name, timecreated',
                    0,
                    self::MAX_EVENTS
                ) as $c
            ) {
                $events[] = ['time' => (int) $c->timecreated, 'kind' => self::TEACHER, 'type' => 'edit', 'tone' => 'ink',
                    'userid' => (int) $c->userid, 'change' => $c];
            }
        }
        if (isset($want[self::FORUMS])) {
            foreach (
                $DB->get_records_select(
                    forums::TABLE,
                    'pass = :pass AND courseid = :courseid AND isstart = 1 AND created >= :from',
                    ['pass' => dataset::get_complete_pass('forums'), 'courseid' => $id, 'from' => $from],
                    'created DESC',
                    'id, discussionid, userid, created, replytime',
                    0,
                    self::MAX_EVENTS
                ) as $p
            ) {
                $events[] = ['time' => (int) $p->created, 'kind' => self::FORUMS, 'type' => 'forum', 'tone' => 'amber',
                    'userid' => (int) $p->userid, 'discussionid' => (int) $p->discussionid,
                    'unanswered' => (int) $p->replytime === 0 && (int) $p->created < $now - forums::NO_REPLY
                        ? (int) floor(($now - (int) $p->created) / DAYSECS) : 0];
            }
        }
        if (isset($want[self::HEALTH])) {
            $previous = null;
            foreach (health_score::course_history($id, (int) ceil($days / 7) + 1) as $row) {
                if (
                    $previous !== null && abs((int) $row->score - $previous) >= self::HEALTH_STEP
                        && (int) $row->timecreated >= $from
                ) {
                    $events[] = ['time' => (int) $row->timecreated, 'kind' => self::HEALTH, 'type' => 'health',
                        'tone' => (int) $row->score < $previous ? 'crit' : 'lime',
                        'extra' => ['from' => $previous, 'to' => (int) $row->score]];
                }
                $previous = (int) $row->score;
            }
        }
        if (isset($want[self::MESSAGES])) {
            foreach (message::sent($id, $from) as $m) {
                $events[] = ['time' => (int) $m->timecreated, 'kind' => self::MESSAGES, 'type' => 'message', 'tone' => 'white',
                    'extra' => ['kind' => $m->kind, 'count' => (int) $m->recipients, 'managers' => (int) $m->managers,
                        'pending' => (int) ($m->pending ?? 0), 'lastsend' => (int) ($m->lastsend ?? 0), 'logid' => (int) $m->id,
                        'cancelled' => (int) ($m->cancelled ?? 0)]];
            }
        }
        if (isset($want[self::MESSAGES])) {
            // Content findings, when first found.
            foreach (
                $DB->get_records_select(
                    \local_chronifycompliance\content\finder::TABLE,
                    'courseid = :courseid AND timecreated >= :from AND kind IN (:d, :t, :q)',
                    ['courseid' => $id, 'from' => $from, 'd' => \local_chronifycompliance\content\finder::DEADEND,
                        't' => \local_chronifycompliance\content\finder::TROUBLE,
                        'q' => \local_chronifycompliance\content\finder::QUESTION],
                    'timecreated DESC',
                    '*',
                    0,
                    self::MAX_EVENTS
                ) as $f
            ) {
                $f->facts = (array) json_decode((string) $f->facts, true);
                $f->key = \local_chronifycompliance\content\finder::key($f->kind, (int) $f->itemid);
                $f->dismissal = null;
                $events[] = ['time' => (int) $f->timecreated, 'kind' => self::MESSAGES, 'type' => 'content',
                    'tone' => $f->kind === \local_chronifycompliance\content\finder::QUESTION ? 'amber' : 'crit', 'finding' => $f];
            }
            // Nudges: how many each sequence reached on a day, and how many of them moved within 3 days.
            $steps = $DB->get_records_select(
                \local_chronifycompliance\notify\sequences\membership::TABLE,
                'courseid = :courseid AND step > 0 AND timestep >= :from',
                ['courseid' => $id, 'from' => $from],
                '',
                'id, seqkey, timestep, timestopped, reason'
            );
            $byday = [];
            foreach ($steps as $s) {
                $k = $s->seqkey . '|' . $day((int) $s->timestep);
                $byday[$k] ??= ['time' => 0, 'count' => 0, 'moved' => 0, 'key' => $s->seqkey];
                $byday[$k]['time'] = max($byday[$k]['time'], (int) $s->timestep);
                $byday[$k]['count']++;
                if (
                    in_array($s->reason, [\local_chronifycompliance\notify\sequences\membership::MOVED,
                        \local_chronifycompliance\notify\sequences\membership::COMPLETED], true)
                        && (int) $s->timestopped <= (int) $s->timestep + 3 * DAYSECS
                ) {
                    $byday[$k]['moved']++;
                }
            }
            foreach ($byday as $n) {
                $events[] = ['time' => $n['time'], 'kind' => self::MESSAGES, 'type' => 'nudge', 'tone' => 'lime',
                    'extra' => $n];
            }
        }
        if (isset($want[self::MESSAGES])) {
            // Tasks of My plan about the course that closed by themselves: the problem behind them is gone.
            foreach (
                $DB->get_records_select(
                    \local_chronifycompliance\plan\tasks::TABLE,
                    'courseid = :courseid AND status = :done AND closedhow <> :person AND timeclosed >= :from',
                    ['courseid' => $id, 'done' => \local_chronifycompliance\plan\tasks::DONE,
                        'person' => \local_chronifycompliance\plan\tasks::BY_PERSON, 'from' => $from],
                    'timeclosed DESC',
                    'id, title, closedhow, timeclosed',
                    0,
                    self::MAX_EVENTS
                ) as $t
            ) {
                $events[] = ['time' => (int) $t->timeclosed, 'kind' => self::MESSAGES, 'type' => 'task', 'tone' => 'lime',
                    'extra' => ['title' => $t->title, 'closedhow' => $t->closedhow]];
            }
        }
        usort($events, fn($a, $b) => $b['time'] <=> $a['time']);
        return array_slice($events, 0, self::MAX_EVENTS);
    }
}
