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
use local_chronifycompliance\data\datasets\cmtime;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\data\datasets\timespent;
use local_chronifycompliance\data\datasets\usertime;
use local_chronifycompliance\local\timetrack;

/**
 * One person's time, read from the plugin's own tables: in a course, per activity, on the site, and their visits.
 * Used by the learner diagnostic and the learner report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class time_data {
    /**
     * Time in a course with the usual time and the pace.
     *
     * @param int $userid
     * @param int $courseid
     * @return \stdClass seconds (null when none), est, usual, completers, completed, pace
     */
    public static function course(int $userid, int $courseid): \stdClass {
        global $DB;
        $uc = $DB->get_record(usertime::TABLE, ['pass' => dataset::get_complete_pass('usertime'), 'userid' => $userid,
            'courseid' => $courseid], 'seconds, estseconds', IGNORE_MULTIPLE);
        $tc = $DB->get_record(
            usertime::TABLE_COURSE,
            ['pass' => dataset::get_complete_pass('usertime'), 'courseid' => $courseid],
            'completers, mediancompleted',
            IGNORE_MULTIPLE
        );
        $completed = (bool) $DB->get_field(progress::TABLE, 'timecompleted', ['pass' => dataset::get_complete_pass('progress'),
            'userid' => $userid, 'courseid' => $courseid], IGNORE_MULTIPLE);
        $out = (object) [
            'seconds' => $uc ? (int) $uc->seconds : null,
            'est' => $uc ? (int) $uc->estseconds : 0,
            'usual' => $tc ? (int) $tc->mediancompleted : 0,
            'completers' => $tc ? (int) $tc->completers : 0,
            'completed' => $completed,
        ];
        $out->pace = $out->seconds === null ? '' : usertime::pace($out->seconds, $completed, $out->usual, $out->completers);
        return $out;
    }

    /**
     * Days with time, in one course or anywhere, since a day.
     *
     * @param int $userid
     * @param int $courseid 0 for any course.
     * @param int $fromday Day number (timetrack::day()); 0 for all.
     * @return \stdClass days, last (day number, 0 when none)
     */
    public static function active_days(int $userid, int $courseid, int $fromday = 0): \stdClass {
        global $DB;
        $where = 't.userid = :userid AND t.day >= :fromday' . ($courseid ? ' AND t.courseid = :courseid' : '');
        $row = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT t.day) AS days, MAX(t.day) AS last
                                      FROM " . timetrack::days_sql() . " t WHERE {$where}",
            ['userid' => $userid, 'fromday' => $fromday, 'courseid' => $courseid]
        );
        return (object) ['days' => (int) ($row->days ?? 0), 'last' => (int) ($row->last ?? 0)];
    }

    /**
     * Visits on the site in the last days: how many, the median and the longest.
     *
     * @param int $userid
     * @param int $days
     * @return \stdClass count, median, longest (seconds)
     */
    public static function visits(int $userid, int $days = 30): \stdClass {
        global $DB;
        $lengths = array_map('intval', $DB->get_fieldset_select(
            timetrack::TABLE_SESSION,
            'seconds',
            'userid = :userid AND timeend >= :since',
            ['userid' => $userid, 'since' => time() - $days * DAYSECS]
        ));
        return (object) ['count' => count($lengths), 'median' => timespent::median_of($lengths),
            'longest' => $lengths ? max($lengths) : 0];
    }

    /**
     * Time on the site in the last 30 days and how many courses it was spread over.
     *
     * @param int $userid
     * @return \stdClass seconds (null when none), est, courses
     */
    public static function site(int $userid): \stdClass {
        global $DB;
        $row = $DB->get_record(
            usertime::TABLE_USER,
            ['pass' => dataset::get_complete_pass('usertime'), 'userid' => $userid],
            'seconds, estseconds',
            IGNORE_MULTIPLE
        );
        $courses = (int) $DB->get_field_sql(
            "SELECT COUNT(DISTINCT t.courseid) FROM " . timetrack::days_sql() . " t
                                              WHERE t.userid = :userid AND t.day >= :fromday AND t.courseid > 0",
            ['userid' => $userid, 'fromday' => timetrack::day(time() - usertime::SITE_DAYS * DAYSECS)]
        );
        return (object) ['seconds' => $row ? (int) $row->seconds : null, 'est' => $row ? (int) $row->estseconds : 0,
            'courses' => $courses];
    }

    /**
     * Measured time per activity of a course, longest first, with the usual time and the days with time. Time on
     * course pages outside any activity comes last, with cmid 0.
     *
     * @param int $userid
     * @param int $courseid
     * @return \stdClass[] cmid, seconds, days, last (day number), usual (seconds or null)
     */
    public static function activities(int $userid, int $courseid): array {
        global $DB;
        $pass = dataset::get_complete_pass('cmtime');
        $rows = $DB->get_records_sql(
            "SELECT t.cmid, SUM(t.seconds) AS seconds, COUNT(DISTINCT t.day) AS days, MAX(t.day) AS last,
                    MAX(tc.median) AS usual
               FROM {" . timetrack::TABLE_DAY . "} t
          LEFT JOIN {" . cmtime::TABLE . "} tc ON tc.pass = :pass AND tc.cmid = t.cmid AND t.cmid > 0
              WHERE t.userid = :userid AND t.courseid = :courseid
           GROUP BY t.cmid",
            ['pass' => $pass, 'userid' => $userid, 'courseid' => $courseid]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = (object) ['cmid' => (int) $row->cmid, 'seconds' => (int) $row->seconds, 'days' => (int) $row->days,
                'last' => (int) $row->last, 'usual' => $row->usual === null ? null : (int) $row->usual];
        }
        usort($out, fn($a, $b) => [$a->cmid === 0, -$a->seconds] <=> [$b->cmid === 0, -$b->seconds]);
        return $out;
    }

    /**
     * Time and pace in each course a person has a progress row for, from the nightly datasets.
     *
     * @param int $userid
     * @return \stdClass[] Keyed by course id: seconds (null when none), est, pace
     */
    public static function courses(int $userid): array {
        global $DB;
        $pass = dataset::get_complete_pass('usertime');
        $rows = $DB->get_records_sql(
            "SELECT p.courseid, p.timecompleted, uc.seconds, uc.estseconds, tc.completers, tc.mediancompleted
               FROM {" . progress::TABLE . "} p
          LEFT JOIN {" . usertime::TABLE . "} uc ON uc.pass = :pass1 AND uc.userid = p.userid AND uc.courseid = p.courseid
          LEFT JOIN {" . usertime::TABLE_COURSE . "} tc ON tc.pass = :pass2 AND tc.courseid = p.courseid
              WHERE p.pass = :ppass AND p.userid = :userid",
            ['pass1' => $pass, 'pass2' => $pass, 'ppass' => dataset::get_complete_pass('progress'), 'userid' => $userid]
        );
        $out = [];
        foreach ($rows as $row) {
            $seconds = $row->seconds === null ? null : (int) $row->seconds;
            $out[(int) $row->courseid] = (object) [
                'seconds' => $seconds,
                'est' => (int) ($row->estseconds ?? 0),
                'pace' => $seconds === null ? '' : usertime::pace(
                    $seconds,
                    (int) $row->timecompleted > 0,
                    (int) ($row->mediancompleted ?? 0),
                    (int) ($row->completers ?? 0)
                ),
            ];
        }
        return $out;
    }

    /**
     * Active time per day anywhere on the site since a day: estimates from clicks before measuring began, measured time
     * (course pages, activities and the rest of the site) from then on.
     *
     * @param int $userid
     * @param int $fromday Day number (Ymd).
     * @return int[] Day number => seconds.
     */
    public static function site_days(int $userid, int $fromday): array {
        global $DB;
        $start = timetrack::start_day();
        $out = [];
        $params = ['userid' => $userid, 'fromday' => $fromday];
        $where = $start ? ' AND day < :start' : '';
        $rows = $DB->get_records_sql_menu(
            "SELECT day, SUM(seconds) FROM {" . \local_chronifycompliance\data\datasets\sessions::TABLE . "}
              WHERE userid = :userid AND day >= :fromday{$where} GROUP BY day",
            $params + ['start' => $start]
        );
        foreach ($rows as $day => $seconds) {
            $out[(int) $day] = (int) $seconds;
        }
        if ($start) {
            $rows = $DB->get_records_sql_menu(
                "SELECT day, SUM(seconds) FROM {" . timetrack::TABLE_DAY . "}
                  WHERE userid = :userid AND day >= :fromday AND day >= :start GROUP BY day",
                $params + ['start' => $start]
            );
            foreach ($rows as $day => $seconds) {
                $out[(int) $day] = ($out[(int) $day] ?? 0) + (int) $seconds;
            }
        }
        return $out;
    }

    /**
     * Time per course since a day.
     *
     * @param int $userid
     * @param int $fromday
     * @return int[] Course id => seconds.
     */
    public static function per_course(int $userid, int $fromday): array {
        global $DB;
        $rows = $DB->get_records_sql_menu(
            "SELECT t.courseid, SUM(t.seconds) FROM " . timetrack::days_sql() . " t
              WHERE t.userid = :userid AND t.day >= :fromday GROUP BY t.courseid",
            ['userid' => $userid, 'fromday' => $fromday]
        );
        return array_map('intval', $rows);
    }

    /**
     * Measured active time by hour of the day, from the visits since a time.
     *
     * @param int $userid
     * @param int $since
     * @return int[] Hour (0 to 23) => seconds.
     */
    public static function hours(int $userid, int $since): array {
        global $DB;
        $out = array_fill(0, 24, 0);
        $tz = \core_date::get_user_timezone_object();
        $rs = $DB->get_recordset_select(
            timetrack::TABLE_SESSION,
            'userid = :userid AND timeend >= :since',
            ['userid' => $userid, 'since' => $since],
            '',
            'id, timestart, timeend, seconds'
        );
        foreach ($rs as $r) {
            $start = (int) $r->timestart;
            $span = max(1, (int) $r->timeend - $start);
            // Spread the active seconds evenly over the hours the visit covered.
            $share = (int) $r->seconds / $span;
            for ($t = $start; $t < (int) $r->timeend; $t = $next) {
                $date = (new \DateTime('@' . $t))->setTimezone($tz);
                $hour = (int) $date->format('G');
                $next = min((int) $r->timeend, $t + (60 - (int) $date->format('i')) * MINSECS - (int) $date->format('s'));
                $out[$hour] += (int) round(($next - $t) * $share);
            }
        }
        $rs->close();
        return $out;
    }

    /**
     * The day numbers of the last days, oldest first.
     *
     * @param int $days
     * @param int|null $now
     * @return int[]
     */
    public static function last_days(int $days, ?int $now = null): array {
        $date = (new \DateTime('@' . ($now ?? time())))->setTimezone(\core_date::get_server_timezone_object());
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[] = (int) $date->format('Ymd');
            $date->modify('-1 day');
        }
        return array_reverse($out);
    }

    /**
     * Pace tag as HTML, or empty.
     *
     * @param string $pace
     * @return string
     */
    public static function pace_tag(string $pace): string {
        if ($pace === '') {
            return '';
        }
        return \html_writer::span(get_string('time:pace:' . $pace, 'local_chronifycompliance'), 'lcc-pace lcc-pace-' . $pace);
    }

    /**
     * A day number (Ymd, as timetrack::day()) as a short date.
     *
     * @param int $day
     * @return string
     */
    public static function day_date(int $day): string {
        if (!$day) {
            return '';
        }
        $date = \DateTime::createFromFormat('Ymd H:i', $day . ' 12:00', \core_date::get_server_timezone_object());
        return userdate($date->getTimestamp(), get_string('strftimedateshort', 'langconfig'));
    }
}
