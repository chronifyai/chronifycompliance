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
use local_chronifycompliance\data\datasets\readiness;

/**
 * Courses that need a look this week: every night the courses are ranked by urgency (not ready and starting within 14
 * days, stuck learners, required training due soon and far from done, a grading backlog, health getting worse), each
 * course once with its most urgent reason. Reads the plugin's own tables; the ranking is stored for the dashboards.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class week {
    /** @var string Table of the ranking. No user ids. */
    public const TABLE = 'local_chronifycompliance_cweek';
    /** @var string Reason: not ready and starting soon. */
    public const NOT_READY = 'notready';
    /** @var string Reason: learners stuck at the same activity. */
    public const STUCK = 'stuck';
    /** @var string Reason: required training due soon and far from done. */
    public const AT_RISK = 'atrisk';
    /** @var string Reason: work waiting for a grade. */
    public const BEHIND = 'behind';
    /** @var string Reason: health getting worse. */
    public const WORSE = 'worse';
    /** @var string[] Reasons, most urgent first. */
    public const REASONS = [self::NOT_READY, self::STUCK, self::AT_RISK, self::BEHIND, self::WORSE];
    /** @var int Days before the start counted as starting soon. */
    public const SOON_DAYS = 14;
    /** @var int Days ahead counted as due soon. */
    public const DUE_DAYS = 7;
    /** @var int Learners due soon and not done before a course counts. */
    public const DUE_LEARNERS = 3;
    /** @var int Share done under which due soon counts, in percent. */
    public const DUE_PERCENT = 50;
    /** @var int Submissions waiting more than a week before a course counts. */
    public const BACKLOG = 5;
    /** @var int Health points lost in four weeks before a course counts. */
    public const HEALTH_DROP = 10;
    /** @var int Most courses kept. */
    public const MAX = 50;
    /** @var int Courses shown on a dashboard. */
    public const SHOWN = 5;

    /**
     * Rank the courses now and store the ranking.
     *
     * @param int|null $now
     * @return int Courses that need a look (the first 50 are stored).
     */
    public static function rank(?int $now = null): int {
        global $DB;
        $now ??= time();
        $found = [];
        $add = function (int $courseid, string $reason, float $weight, array $details) use (&$found) {
            if (
                !isset($found[$courseid]) || array_search($reason, self::REASONS) < array_search(
                    $found[$courseid]['reason'],
                    self::REASONS
                )
            ) {
                $found[$courseid] = ['reason' => $reason, 'weight' => $weight, 'details' => $details];
            }
        };

        // Not ready and starting within 14 days.
        foreach (
            $DB->get_records_select(
                readiness::TABLE,
                'pass = :pass AND state = :state AND gaps > 0 AND startdate <= :soon',
                ['pass' => dataset::get_complete_pass('readiness'), 'state' => readiness::SOON,
                    'soon' => $now + self::SOON_DAYS * DAYSECS],
                '',
                'id, courseid, startdate, gaps'
            ) as $row
        ) {
            $days = max(1, (int) ceil(((int) $row->startdate - $now) / DAYSECS));
            $add((int) $row->courseid, self::NOT_READY, 1000 - $days, ['days' => $days, 'gaps' => (int) $row->gaps]);
        }

        // Stuck learners: three or more stopped at the same activity a week ago or more.
        $rows = $DB->get_recordset_sql(
            "SELECT d.courseid, d.furthest, COUNT(1) AS n
               FROM {local_chronifycompliance_dropuser} d
               JOIN {local_chronifycompliance_progress} p ON p.pass = :ppass AND p.courseid = d.courseid
                    AND p.userid = d.userid AND p.timecompleted = 0
              WHERE d.pass = :pass AND d.lastseen < :before AND d.furthest < d.steps
           GROUP BY d.courseid, d.furthest
             HAVING COUNT(1) >= :min",
            ['pass' => dataset::get_complete_pass('dropoff'), 'ppass' => dataset::get_complete_pass('progress'),
                'before' => $now - summary::STUCK_DAYS * DAYSECS, 'min' => summary::STUCK_LEARNERS]
        );
        $stuck = [];
        foreach ($rows as $row) {
            $c = (int) $row->courseid;
            if (!isset($stuck[$c]) || (int) $row->n > $stuck[$c]['count']) {
                $stuck[$c] = ['count' => (int) $row->n, 'position' => (int) $row->furthest + 1];
            }
        }
        $rows->close();
        if ($stuck) {
            $names = [];
            $dpass = dataset::get_complete_pass('dropoff');
            foreach (array_chunk(array_keys($stuck), 500) as $chunk) {
                [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
                foreach (
                    $DB->get_recordset_select(
                        'local_chronifycompliance_dropstep',
                        "pass = :pass AND courseid {$insql}",
                        $params + ['pass' => $dpass],
                        '',
                        'id, courseid, position, name'
                    ) as $step
                ) {
                    $names[(int) $step->courseid][(int) $step->position] = (string) $step->name;
                }
            }
            foreach ($stuck as $c => $s) {
                $add($c, self::STUCK, 800 + $s['count'], ['count' => $s['count'], 'name' => $names[$c][$s['position']] ?? '',
                    'overdue' => summary::overdue($c, $now)['count']]);
            }
        }

        // Required training due within 7 days and less than half done.
        $rows = $DB->get_recordset_sql(
            "SELECT courseid, MIN(due) AS due,
                    COUNT(DISTINCT CASE WHEN timecompleted = 0 THEN userid END) AS open, COUNT(DISTINCT userid) AS people
               FROM {local_chronifycompliance_odue}
              WHERE pass = :pass AND kind = :kind AND due >= :now AND due < :soon
           GROUP BY courseid",
            ['pass' => dataset::get_complete_pass('overdue'), 'kind' => 'required', 'now' => $now,
                'soon' => $now + self::DUE_DAYS * DAYSECS]
        );
        foreach ($rows as $row) {
            $people = (int) $row->people;
            $done = $people ? (int) round(($people - (int) $row->open) / $people * 100) : 0;
            if ((int) $row->open >= self::DUE_LEARNERS && $done < self::DUE_PERCENT) {
                $days = max(1, (int) ceil(((int) $row->due - $now) / DAYSECS));
                $add((int) $row->courseid, self::AT_RISK, 600 - $days, ['days' => $days, 'percent' => $done,
                    'open' => (int) $row->open]);
            }
        }
        $rows->close();

        // Work waiting for a grade more than a week.
        $rows = $DB->get_recordset_sql(
            "SELECT courseid, SUM(waiting) AS waiting, SUM(week) AS week, MIN(CASE WHEN oldest > 0 THEN oldest END) AS oldest
               FROM {local_chronifycompliance_gwait}
              WHERE pass = :pass
           GROUP BY courseid",
            ['pass' => dataset::get_complete_pass('grading')]
        );
        foreach ($rows as $row) {
            if ((int) $row->week >= self::BACKLOG) {
                $add((int) $row->courseid, self::BEHIND, 400 + (int) $row->week, ['waiting' => (int) $row->waiting,
                    'days' => $row->oldest ? (int) floor(($now - (int) $row->oldest) / DAYSECS) : 0]);
            }
        }
        $rows->close();

        // Health down 10 points or more in four weeks.
        $rows = $DB->get_recordset_sql(
            "SELECT s.courseid, s.score, s.timecreated
               FROM {local_chronifycompliance_cscore} s
              WHERE s.timecreated >= :from
           ORDER BY s.courseid, s.timecreated",
            ['from' => $now - 29 * DAYSECS]
        );
        $scores = [];
        foreach ($rows as $row) {
            $scores[(int) $row->courseid][] = (int) $row->score;
        }
        $rows->close();
        foreach ($scores as $c => $list) {
            $drop = reset($list) - end($list);
            if (count($list) > 1 && $drop >= self::HEALTH_DROP) {
                $add($c, self::WORSE, 200 + $drop, ['points' => $drop]);
            }
        }

        // Courses that still exist and are visible, most urgent first.
        $order = array_flip(self::REASONS);
        uasort($found, fn($a, $b) => [$order[$a['reason']], -$a['weight']] <=> [$order[$b['reason']], -$b['weight']]);
        $existing = $found ? $DB->get_records_list('course', 'id', array_keys($found), '', 'id') : [];
        $rows = [];
        $total = 0;
        foreach ($found as $courseid => $f) {
            if (!isset($existing[$courseid]) || $courseid === (int) SITEID) {
                continue;
            }
            $total++;
            if (count($rows) >= self::MAX) {
                continue;
            }
            $rows[] = ['courseid' => $courseid, 'position' => count($rows) + 1, 'reason' => $f['reason'],
                'details' => json_encode($f['details']), 'timecreated' => $now];
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE);
        if ($rows) {
            $DB->insert_records(self::TABLE, $rows);
        }
        $transaction->allow_commit();
        set_config('weektotal', $total, 'local_chronifycompliance');
        return $total;
    }

    /**
     * The stored ranking.
     *
     * @param int $limit 0 for all.
     * @return array courses (each with courseid, position, reason, details array) and total.
     */
    public static function get(int $limit = self::SHOWN): array {
        global $DB;
        $rows = $DB->get_records(self::TABLE, null, 'position', '*', 0, $limit);
        foreach ($rows as $row) {
            $row->details = (array) json_decode((string) $row->details, true);
        }
        $stored = $DB->count_records(self::TABLE);
        return ['courses' => array_values($rows),
            'total' => $stored ? max($stored, (int) get_config('local_chronifycompliance', 'weektotal')) : 0];
    }
}
