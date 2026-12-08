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
use local_chronifycompliance\data\datasets\usertime;
use local_chronifycompliance\report\risk_score;

/**
 * The learners of one course and where each stands: completed, overdue on required training, stuck at an activity,
 * at risk, not started or in progress. Reads the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class learners {
    /** @var string Status: past the due date on required training. */
    public const OVERDUE = 'overdue';
    /** @var string Status: stopped where at least three others stopped, a week or more ago. */
    public const STUCK = 'stuck';
    /** @var string Status: the risk score is high. */
    public const AT_RISK = 'atrisk';
    /** @var string Status: nothing done yet. */
    public const NOT_STARTED = 'notstarted';
    /** @var string Status: started. */
    public const IN_PROGRESS = 'inprogress';
    /** @var string Status: completed the course. */
    public const COMPLETED = 'completed';
    /** @var string Filter, not a status: learners whose risk band is Watch (step V2). */
    public const WATCH = 'watch';
    /** @var string[] Statuses, most urgent first. */
    public const STATUSES = [self::OVERDUE, self::STUCK, self::AT_RISK, self::NOT_STARTED, self::IN_PROGRESS,
        self::COMPLETED];

    /** @var \stdClass[]|null Learners, read once. */
    private ?array $rows = null;

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param int|null $now
     */
    public function __construct(
        /** @var \stdClass The course. */
        private \stdClass $course,
        /** @var int|null Now, for tests. */
        private ?int $now = null
    ) {
        $this->now ??= time();
    }

    /**
     * Every learner with their status, most urgent first, then by last access.
     *
     * @return \stdClass[] userid, status, progress, timecompleted, lastaccess, risk, band (risk_score::LOW, MEDIUM or
     *     HIGH, LOW when dismissed, '' when completed), reasons (part names), parts (JSON), dismissed, finishby,
     *     nextcmid, nextmins, due, stopped (activity name), seconds (null without time), estseconds, pace.
     */
    public function all(): array {
        global $DB;
        if ($this->rows !== null) {
            return $this->rows;
        }
        $id = (int) $this->course->id;
        $stuck = summary::stuck($id, $this->now);
        $stucksteps = $stuck['steps'];
        $rows = $DB->get_records_sql(
            "SELECT p.userid, p.progress, p.done, p.timecompleted, p.lastaccess, p.risk, p.reasons, p.parts, p.dismissed,
                    p.finishby, p.nextcmid, p.nextmins, d.furthest, d.steps,
                    d.lastseen, o.due, t.seconds, t.estseconds
               FROM {local_chronifycompliance_progress} p
          LEFT JOIN {local_chronifycompliance_dropuser} d ON d.pass = :dpass AND d.courseid = p.courseid
                    AND d.userid = p.userid
          LEFT JOIN (SELECT userid, MIN(due) AS due FROM {local_chronifycompliance_odue}
                      WHERE pass = :opass AND courseid = :ocourseid AND due > 0
                            AND (kind = :renewal OR timecompleted = 0)
                   GROUP BY userid) o ON o.userid = p.userid
          LEFT JOIN {" . usertime::TABLE . "} t ON t.pass = :upass AND t.courseid = p.courseid AND t.userid = p.userid
              WHERE p.pass = :pass AND p.courseid = :courseid
                    AND NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_gteacher} g
                                     WHERE g.pass = :tpass AND g.courseid = p.courseid AND g.teacherid = p.userid)",
            ['pass' => dataset::get_complete_pass('progress'), 'dpass' => dataset::get_complete_pass('dropoff'),
                'opass' => dataset::get_complete_pass('overdue'), 'ocourseid' => $id, 'renewal' => 'renewal',
                'upass' => dataset::get_complete_pass('usertime'), 'tpass' => dataset::get_complete_pass('grading'),
                'courseid' => $id]
        );
        $usual = $DB->get_record(
            usertime::TABLE_COURSE,
            ['pass' => dataset::get_complete_pass('usertime'), 'courseid' => $id],
            'mediancompleted, completers'
        );
        $names = $DB->get_records_menu(
            'local_chronifycompliance_dropstep',
            ['pass' => dataset::get_complete_pass('dropoff'), 'courseid' => $id],
            'position',
            'position, name'
        );
        $risk = new risk_score();
        $out = [];
        foreach ($rows as $row) {
            $completed = (int) $row->timecompleted > 0;
            $next = $row->furthest !== null && (int) $row->furthest < (int) $row->steps ? (int) $row->furthest + 1 : 0;
            $isstuck = !$completed && $next && isset($stucksteps[$next])
                && (int) $row->lastseen < $this->now - summary::STUCK_DAYS * DAYSECS;
            // A lapsed renewal makes a completed learner overdue again.
            $overdue = $row->due !== null && (int) $row->due < $this->now;
            if ($overdue) {
                $status = self::OVERDUE;
            } else if ($completed) {
                $status = self::COMPLETED;
            } else if ($isstuck) {
                $status = self::STUCK;
            } else if ((int) $row->risk >= $risk->get('risk_band_high') && !(int) $row->dismissed) {
                $status = self::AT_RISK;
            } else if (!(int) $row->done && !(int) $row->lastaccess) {
                $status = self::NOT_STARTED;
            } else {
                $status = self::IN_PROGRESS;
            }
            $seconds = $row->seconds === null ? null : (int) $row->seconds;
            $out[(int) $row->userid] = (object) [
                'userid' => (int) $row->userid,
                'status' => $status,
                'progress' => $completed ? 100 : (int) $row->progress,
                'timecompleted' => (int) $row->timecompleted,
                'lastaccess' => (int) $row->lastaccess,
                'risk' => (int) $row->risk,
                'band' => $completed || $row->risk === null ? '' : ((int) $row->dismissed ? risk_score::LOW
                    : $risk->band((int) $row->risk)),
                'reasons' => (int) $row->dismissed ? [] : array_values(array_filter(explode(',', (string) $row->reasons))),
                'parts' => (string) $row->parts,
                'dismissed' => (int) $row->dismissed === 1,
                'finishby' => (int) $row->finishby,
                'nextcmid' => (int) $row->nextcmid,
                'nextmins' => (int) $row->nextmins,
                'due' => (int) $row->due,
                'stopped' => !$completed && $next ? (string) ($names[$next] ?? '') : '',
                'left' => !$completed && $usual && (int) $usual->mediancompleted > 0
                    ? (int) round((int) $usual->mediancompleted * (100 - (int) $row->progress) / 100) : 0,
                'seconds' => $seconds,
                'estseconds' => (int) $row->estseconds,
                'pace' => $seconds === null || !$usual ? '' : usertime::pace(
                    $seconds,
                    $completed,
                    (int) $usual->mediancompleted,
                    (int) $usual->completers
                ),
            ];
        }
        $order = array_flip(self::STATUSES);
        uasort($out, fn($a, $b) => [$order[$a->status], -$a->lastaccess, $a->userid]
            <=> [$order[$b->status], -$b->lastaccess, $b->userid]);
        return $this->rows = $out;
    }

    /**
     * Learners by status.
     *
     * @return int[] Status => count, every status listed.
     */
    public function counts(): array {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($this->all() as $row) {
            $counts[$row->status]++;
        }
        return $counts;
    }

    /**
     * Learners with one status, or everyone.
     *
     * @param string $status '' for everyone.
     * @return \stdClass[]
     */
    public function with_status(string $status): array {
        if ($status === self::WATCH) {
            return array_filter($this->all(), fn($r) => $r->band === risk_score::MEDIUM);
        }
        return $status === '' ? $this->all() : array_filter($this->all(), fn($r) => $r->status === $status);
    }

    /**
     * Learners whose risk band is Watch.
     *
     * @return int
     */
    public function watch_count(): int {
        return count($this->with_status(self::WATCH));
    }
}
