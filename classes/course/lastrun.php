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
use local_chronifycompliance\warn\measures;
use local_chronifycompliance\warn\terms;

/**
 * The last run of a course at the same weeks, for the forecast: the previous term of its category when terms are set,
 * otherwise the same weeks a year ago (52 weeks, so weekdays line up). Read from the daily counts in warnday, which
 * keeps 400 days, so nothing shows until the course has a year (or a term) of history.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lastrun {
    /** @var int A year back, in whole weeks. */
    public const YEAR = 52 * WEEKSECS;
    /** @var string The previous term of the category. */
    public const TERM = 'term';
    /** @var string The same weeks a year ago. */
    public const LASTYEAR = 'year';

    /**
     * Where the last run was: how far back, its name and when it ended.
     *
     * @param \stdClass $course
     * @param int $now
     * @return array kind, shift (seconds back), name, end (time it ended, 0 when unknown)
     */
    public static function find(\stdClass $course, int $now): array {
        $term = terms::for_course((int) $course->id, $now);
        if ($term && (int) $term->timeend >= $now) {
            $prev = terms::for_course((int) $course->id, (int) $term->timestart - 1);
            if ($prev && (int) $prev->id !== (int) $term->id) {
                return ['kind' => self::TERM, 'shift' => (int) $term->timestart - (int) $prev->timestart,
                    'name' => format_string($prev->name), 'end' => (int) $prev->timeend];
            }
        }
        $end = (int) $course->enddate > 0 ? (int) $course->enddate - self::YEAR : 0;
        return ['kind' => self::LASTYEAR, 'shift' => self::YEAR, 'name' => userdate($now - self::YEAR, '%Y'), 'end' => $end];
    }

    /**
     * Completion of the last run at the same points as this run, and where it ended.
     *
     * @param \stdClass $course
     * @param int[] $points Times of this run's points, oldest first; the last is now.
     * @param int $now
     * @return array|null kind, name, values (percent or null per point), then (at the last point), end (percent when the
     *     last run has ended and was kept, else null). Null when the last point of the last run was not kept.
     */
    public static function for_course(\stdClass $course, array $points, int $now): ?array {
        global $DB;
        $run = self::find($course, $now);
        $days = array_map(fn($t) => dataset::day_of($t - $run['shift']), $points);
        $endday = $run['end'] && $run['end'] <= $now ? dataset::day_of($run['end']) : 0;
        $first = min($days);
        $last = max(array_merge($days, [$endday]));
        $first = min($first, $endday ?: $first);
        $rows = $DB->get_records_select(
            measures::TABLE_DAY,
            'courseid = :courseid AND day >= :first AND day <= :last',
            ['courseid' => $course->id, 'first' => $first, 'last' => $last],
            'day',
            'day, learners, ' . measures::COMPLETED
        );
        $percent = fn($r) => (int) $r->learners ? round(min(100, (int) $r->{measures::COMPLETED} / (int) $r->learners * 100), 1)
            : 0.0;
        $values = array_map(fn($d) => isset($rows[$d]) ? $percent($rows[$d]) : null, $days);
        $then = end($values);
        if ($then === null) {
            return null;
        }
        $end = null;
        if ($endday) {
            // The last kept day of the last run in its final week.
            $from = dataset::day_of($run['end'] - WEEKSECS);
            $kept = array_filter($rows, fn($r) => (int) $r->day <= $endday && (int) $r->day >= $from);
            $end = $kept ? (int) round($percent(end($kept))) : null;
        }
        return ['kind' => $run['kind'], 'name' => $run['name'], 'values' => $values, 'then' => $then, 'end' => $end];
    }
}
