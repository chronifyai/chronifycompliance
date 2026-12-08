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
use local_chronifycompliance\local\timetrack;

/**
 * Time in one course: each learner's active time, the spread, time week by week and how long completers took. Reads
 * the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class timing {
    /** @var int Completions under this many seconds count as very fast. */
    public const VERY_FAST = 15 * MINSECS;
    /** @var float[] Upper ends of the time to complete bands, in hours; the last band is open. */
    public const BANDS = [0.5, 1, 1.5, 2, 3, 4];

    /**
     * Each learner's time in the course, teachers left out.
     *
     * @param int $courseid
     * @return array seconds (userid => seconds), estimated (seconds estimated from clicks), completed (userid =>
     *     seconds, completers only).
     */
    public static function learners(int $courseid): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT t.userid, t.seconds, t.estseconds, p.timecompleted
               FROM {" . usertime::TABLE . "} t
          LEFT JOIN {local_chronifycompliance_progress} p ON p.pass = :ppass AND p.courseid = t.courseid
                    AND p.userid = t.userid
              WHERE t.pass = :pass AND t.courseid = :courseid
                    AND NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_gteacher} g
                                     WHERE g.pass = :tpass AND g.courseid = t.courseid AND g.teacherid = t.userid)",
            ['pass' => dataset::get_complete_pass('usertime'), 'ppass' => dataset::get_complete_pass('progress'),
                'tpass' => dataset::get_complete_pass('grading'), 'courseid' => $courseid]
        );
        $seconds = [];
        $completed = [];
        $estimated = 0;
        foreach ($rows as $row) {
            $seconds[(int) $row->userid] = (int) $row->seconds;
            $estimated += (int) $row->estseconds;
            if ((int) $row->timecompleted > 0) {
                $completed[(int) $row->userid] = (int) $row->seconds;
            }
        }
        return ['seconds' => $seconds, 'estimated' => $estimated, 'completed' => $completed];
    }

    /**
     * A percentile of numbers.
     *
     * @param int[] $values
     * @param float $share From 0 to 1.
     * @return int
     */
    public static function percentile(array $values, float $share): int {
        if (!$values) {
            return 0;
        }
        sort($values);
        return (int) $values[(int) min(count($values) - 1, max(0, floor($share * (count($values) - 1) + 0.5)))];
    }

    /**
     * Completers in bands of time to complete.
     *
     * @param int[] $seconds Seconds of each completer.
     * @return int[] Band index => count, one more band than BANDS for the open last band.
     */
    public static function bands(array $seconds): array {
        $bands = array_fill(0, count(self::BANDS) + 1, 0);
        foreach ($seconds as $s) {
            $i = 0;
            while ($i < count(self::BANDS) && $s >= self::BANDS[$i] * HOURSECS) {
                $i++;
            }
            $bands[$i]++;
        }
        return $bands;
    }

    /**
     * Time in the course each week, oldest first, the last week ending today: measured time and estimates from clicks
     * before measuring began.
     *
     * @param int $courseid
     * @param int $weeks
     * @param int|null $now
     * @return array[] start (time the week starts) and seconds.
     */
    public static function weekly(int $courseid, int $weeks = 13, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $out = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $start = $now - ($i + 1) * WEEKSECS + DAYSECS;
            $out[] = ['start' => $start, 'from' => timetrack::day($start), 'seconds' => 0];
        }
        $rows = $DB->get_records_sql(
            "SELECT d.day, SUM(d.seconds) AS seconds FROM " . timetrack::days_sql() . " d
              WHERE d.courseid = :courseid AND d.day >= :from
           GROUP BY d.day",
            ['courseid' => $courseid, 'from' => $out[0]['from']]
        );
        foreach ($rows as $row) {
            for ($w = $weeks - 1; $w >= 0; $w--) {
                if ((int) $row->day >= $out[$w]['from']) {
                    $out[$w]['seconds'] += (int) $row->seconds;
                    break;
                }
            }
        }
        return array_map(fn($w) => ['start' => $w['start'], 'seconds' => $w['seconds']], $out);
    }
}
