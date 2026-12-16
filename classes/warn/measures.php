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

namespace local_chronifycompliance\warn;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\overdue;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\data\datasets\withdrawals;
use local_chronifycompliance\report\risk_score;

/**
 * The early warning measures, per course: enrolments, not started, falling behind, overdue and withdrew in the first
 * week. Read from the plugin's own tables (course progress, overdue, withdrawals), and kept per day in warnday for
 * what changed week on week.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class measures {
    /** @var string Enrolments of learners. */
    public const LEARNERS = 'learners';
    /** @var string Enrolled, never opened the course and nothing completed. */
    public const NOTSTARTED = 'notstarted';
    /** @var string Not completed and at high risk. */
    public const BEHIND = 'behind';
    /** @var string Required training past its due date, or a lapsed renewal. */
    public const OVERDUE = 'overdue';
    /** @var string Completed the course (kept per day for the forecast's last run). */
    public const COMPLETED = 'completed';
    /** @var string Unenrolled in the first week of the enrolment. */
    public const WITHDREW = 'withdrew';
    /** @var string[] Measures kept per day. */
    public const DAILY = [self::LEARNERS, self::NOTSTARTED, self::BEHIND, self::OVERDUE, self::COMPLETED];
    /** @var string[] Measures with a list of people. */
    public const PEOPLE = [self::NOTSTARTED, self::BEHIND, self::OVERDUE];
    /** @var string Per course and day. */
    public const TABLE_DAY = 'local_chronifycompliance_warnday';
    /** @var int Days kept per day: over a year, so the forecast can show last year's run. */
    public const KEEP_DAYS = 400;
    /** @var int Days counted for withdrawals when there is no term. */
    public const DEFAULT_DAYS = 30;

    /** @var array Question of the pool => the measure it asks about. */
    public const QUESTIONS = [
        'hasntstartedcourse' => self::NOTSTARTED, 'hasntstartedterm' => self::NOTSTARTED,
        'fallingbehindcourse' => self::BEHIND, 'peopleoverdue' => self::OVERDUE, 'overduecourse' => self::OVERDUE,
        'overduegroup' => self::OVERDUE, 'coursesmostoverdue' => self::OVERDUE, 'coursesloselearnersfirst' => self::WITHDREW,
    ];

    /**
     * The measures a dashboard's questions ask about, in their order.
     *
     * @param array[] $items Each: q, d
     * @return string[]
     */
    public static function for_items(array $items): array {
        $out = [];
        foreach ($items as $item) {
            if (isset($item['q']) && isset(self::QUESTIONS[$item['q']])) {
                $out[self::QUESTIONS[$item['q']]] = true;
            }
        }
        return array_keys($out);
    }

    /**
     * Who a dashboard is about: the course, category or group its first question names.
     *
     * @param array[] $items Each: q, d
     * @return array blank => [value, label]
     */
    public static function details_of(array $items): array {
        foreach ($items as $item) {
            $details = array_intersect_key($item['d'] ?? [], array_flip(['course', 'category', 'group']));
            if ($details) {
                return $details;
            }
        }
        return [];
    }

    /**
     * Condition of a measure on the progress table (alias p), or on the overdue table (alias o).
     *
     * @param string $measure
     * @return string
     */
    private static function condition(string $measure): string {
        return match ($measure) {
            self::NOTSTARTED => 'p.timecompleted = 0 AND p.lastaccess = 0 AND p.done = 0',
            self::COMPLETED => 'p.timecompleted > 0',
            self::BEHIND => 'p.timecompleted = 0 AND p.risk >= ' . (int) (new risk_score())->get('risk_band_high'),
            self::OVERDUE => overdue::overdue_sql('o', time()),
            default => '1 = 1',
        };
    }

    /**
     * A measure per course for a population, most first.
     *
     * @param string $measure
     * @param population $pop
     * @param int $since Start of the period, for withdrawals.
     * @return int[] Course id => count
     */
    public static function by_course(string $measure, population $pop, int $since = 0): array {
        global $DB;
        if ($measure === self::WITHDREW) {
            return withdrawals::first_week($since ?: time() - self::DEFAULT_DAYS * DAYSECS, $pop->course_sql('w.courseid'));
        }
        $alias = $measure === self::OVERDUE ? 'o' : 'p';
        $table = $measure === self::OVERDUE ? overdue::TABLE : progress::TABLE;
        $pass = dataset::get_complete_pass($measure === self::OVERDUE ? 'overdue' : 'progress');
        [$csql, $cparams] = $pop->course_sql("{$alias}.courseid");
        [$usql, $uparams] = $pop->user_sql("{$alias}.userid");
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT {$alias}.courseid, COUNT(1)
               FROM {" . $table . "} {$alias}
              WHERE {$alias}.pass = :mpass AND " . self::condition($measure) . " AND {$csql} AND {$usql}
           GROUP BY {$alias}.courseid
           ORDER BY COUNT(1) DESC, {$alias}.courseid",
            ['mpass' => $pass] + $cparams + $uparams
        ));
    }

    /**
     * A measure for the courses of a population as it was on a day, from warnday; null when not kept.
     *
     * @param string $measure
     * @param population $pop
     * @param int $day YYYYMMDD
     * @return int|null
     */
    public static function on_day(string $measure, population $pop, int $day): ?int {
        global $DB;
        if (!in_array($measure, self::DAILY, true) || !$pop->by_course()) {
            return null;
        }
        if (!$DB->record_exists(self::TABLE_DAY, ['day' => $day])) {
            return null;
        }
        [$csql, $cparams] = $pop->course_sql('wd.courseid');
        return (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(wd.{$measure}), 0) FROM {" . self::TABLE_DAY . "} wd WHERE wd.day = :day AND {$csql}",
            ['day' => $day] + $cparams
        );
    }

    /**
     * The people of a measure, outside one course if given, with the courses they are in it for.
     *
     * @param string $measure One of PEOPLE.
     * @param population $pop
     * @param int $exclude Course left out, 0 for none.
     * @param int $limit 0 for all.
     * @return array[] Each: userid, courses (ids), lastaccess
     */
    public static function people(string $measure, population $pop, int $exclude = 0, int $limit = 0): array {
        global $DB;
        $alias = $measure === self::OVERDUE ? 'o' : 'p';
        $table = $measure === self::OVERDUE ? overdue::TABLE : progress::TABLE;
        $pass = dataset::get_complete_pass($measure === self::OVERDUE ? 'overdue' : 'progress');
        [$csql, $cparams] = $pop->course_sql("{$alias}.courseid");
        [$usql, $uparams] = $pop->user_sql("{$alias}.userid");
        $access = $measure === self::OVERDUE ? '0' : 'MAX(p.lastaccess)';
        $order = $measure === self::OVERDUE ? 'MIN(o.due)' : 'MAX(p.lastaccess)';
        $users = $DB->get_records_sql(
            "SELECT {$alias}.userid, {$access} AS lastaccess
               FROM {" . $table . "} {$alias}
              WHERE {$alias}.pass = :mpass AND " . self::condition($measure) . " AND {$csql} AND {$usql}
                    AND {$alias}.courseid <> :exclude
           GROUP BY {$alias}.userid
           ORDER BY {$order} ASC, {$alias}.userid",
            ['mpass' => $pass, 'exclude' => $exclude] + $cparams + $uparams,
            0,
            $limit
        );
        if (!$users) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED, 'mu');
        $out = [];
        foreach ($users as $userid => $u) {
            $out[(int) $userid] = ['userid' => (int) $userid, 'courses' => [], 'lastaccess' => (int) $u->lastaccess];
        }
        $pairs = $DB->get_recordset_sql(
            "SELECT {$alias}.userid, {$alias}.courseid
               FROM {" . $table . "} {$alias}
              WHERE {$alias}.pass = :mpass AND " . self::condition($measure) . " AND {$csql}
                    AND {$alias}.courseid <> :exclude AND {$alias}.userid {$insql}
           ORDER BY {$alias}.courseid",
            ['mpass' => $pass, 'exclude' => $exclude] + $cparams + $inparams
        );
        foreach ($pairs as $pair) {
            $out[(int) $pair->userid]['courses'][] = (int) $pair->courseid;
        }
        $pairs->close();
        return array_values($out);
    }

    /**
     * How many people a measure holds, outside one course if given.
     *
     * @param string $measure One of PEOPLE.
     * @param population $pop
     * @param int $exclude
     * @return int
     */
    public static function people_count(string $measure, population $pop, int $exclude = 0): int {
        global $DB;
        $alias = $measure === self::OVERDUE ? 'o' : 'p';
        $table = $measure === self::OVERDUE ? overdue::TABLE : progress::TABLE;
        $pass = dataset::get_complete_pass($measure === self::OVERDUE ? 'overdue' : 'progress');
        [$csql, $cparams] = $pop->course_sql("{$alias}.courseid");
        [$usql, $uparams] = $pop->user_sql("{$alias}.userid");
        return (int) $DB->count_records_sql(
            "SELECT COUNT(DISTINCT {$alias}.userid)
               FROM {" . $table . "} {$alias}
              WHERE {$alias}.pass = :mpass AND " . self::condition($measure) . " AND {$csql} AND {$usql}
                    AND {$alias}.courseid <> :exclude",
            ['mpass' => $pass, 'exclude' => $exclude] + $cparams + $uparams
        );
    }

    /**
     * Keep today's measures per course (the daily task).
     *
     * @param int|null $now
     * @return int Courses kept.
     */
    public static function note_day(?int $now = null): int {
        global $DB;
        $now ??= time();
        $day = dataset::day_of($now);
        $pop = new population([], \local_chronifycompliance\local\scope::for_user(0));
        $rows = [];
        foreach (self::DAILY as $measure) {
            foreach (self::by_course($measure, $pop) as $courseid => $count) {
                $rows[$courseid][$measure] = $count;
            }
        }
        $DB->delete_records(self::TABLE_DAY, ['day' => $day]);
        $records = [];
        foreach ($rows as $courseid => $counts) {
            $records[] = ['day' => $day, 'courseid' => $courseid] + array_merge(array_fill_keys(self::DAILY, 0), $counts);
        }
        if ($records) {
            $DB->insert_records(self::TABLE_DAY, $records);
        }
        $DB->delete_records_select(self::TABLE_DAY, 'day < :old', ['old' => dataset::day_of($now - self::KEEP_DAYS * DAYSECS)]);
        return count($records);
    }
}
