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

namespace local_chronifycompliance\data\datasets;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\row_dataset;
use local_chronifycompliance\local\timetrack;

/**
 * Time per person: each person's time in each course (measured, or estimated before measuring began), their time on
 * the whole site in the last 30 days, and per course the usual time of those who completed it and of those who
 * stopped. Feeds the time columns and the pace tags. A snapshot read person by person.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usertime extends row_dataset {
    /** @var string Time per person and course. */
    public const TABLE = 'local_chronifycompliance_timeuc';
    /** @var string Time per person on the site in the last 30 days. */
    public const TABLE_USER = 'local_chronifycompliance_timeuser';
    /** @var string Usual times per course. */
    public const TABLE_COURSE = 'local_chronifycompliance_timecourse';
    /** @var int Days of the site total. */
    public const SITE_DAYS = 30;
    /** @var int Completions needed before the usual time counts. */
    public const MIN_COMPLETERS = 10;
    /** @var float Under this share of the usual time is fast. */
    public const FAST = 0.25;
    /** @var float Over this share of the usual time is slow. */
    public const SLOW = 2.0;
    /** @var string Pace: fast. */
    public const PACE_FAST = 'fast';
    /** @var string Pace: on time. */
    public const PACE_ONTIME = 'ontime';
    /** @var string Pace: slow. */
    public const PACE_SLOW = 'slow';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'usertime';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_USER => ['user' => 'userid', 'others' => []],
            self::TABLE_COURSE => ['user' => null, 'others' => []],
        ];
    }

    /**
     * People in batches.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 2000;
    }

    /**
     * Read people after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_select(
            'user',
            'id > :after AND deleted = 0',
            ['after' => $after],
            'id',
            'id AS rowkey, id',
            0,
            $limit
        ));
    }

    /**
     * Rows of a batch of people.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $ids = array_map(fn($r) => (int) $r->id, $records);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $courses = [];
        $rs = $DB->get_recordset_sql(
            "SELECT s.userid, s.courseid, SUM(s.seconds) AS seconds, SUM(CASE WHEN s.est = 1 THEN s.seconds ELSE 0 END) AS est
               FROM " . timetrack::days_sql() . " s
              WHERE s.userid {$insql} AND s.courseid > 0
           GROUP BY s.userid, s.courseid",
            $params
        );
        foreach ($rs as $r) {
            if ((int) $r->seconds > 0) {
                $courses[] = ['userid' => (int) $r->userid, 'courseid' => (int) $r->courseid, 'seconds' => (int) $r->seconds,
                    'estseconds' => (int) $r->est];
            }
        }
        $rs->close();

        // The whole site in the last 30 days, site pages included once measuring began.
        $from = timetrack::day(time() - (self::SITE_DAYS - 1) * DAYSECS);
        $start = timetrack::start_day();
        $site = [];
        $estimate = $DB->get_records_sql_menu(
            "SELECT userid, SUM(seconds) FROM {" . sessions::TABLE . "}
              WHERE userid {$insql} AND day >= :from" . ($start ? " AND day < :start" : '') . "
           GROUP BY userid",
            $params + ['from' => $from] + ($start ? ['start' => $start] : [])
        );
        foreach ($estimate as $userid => $seconds) {
            $site[$userid] = ['seconds' => (int) $seconds, 'est' => (int) $seconds];
        }
        if ($start) {
            $measured = $DB->get_records_sql_menu(
                "SELECT userid, SUM(seconds) FROM {" . timetrack::TABLE_DAY . "}
                  WHERE userid {$insql} AND day >= :from GROUP BY userid",
                $params + ['from' => max($from, $start)]
            );
            foreach ($measured as $userid => $seconds) {
                $site[$userid] ??= ['seconds' => 0, 'est' => 0];
                $site[$userid]['seconds'] += (int) $seconds;
            }
        }
        $users = [];
        foreach ($site as $userid => $t) {
            if ($t['seconds'] > 0) {
                $users[] = ['userid' => (int) $userid, 'seconds' => $t['seconds'], 'estseconds' => $t['est']];
            }
        }
        return [self::TABLE => $courses, self::TABLE_USER => $users];
    }

    /**
     * Usual times per course: the median time of those who completed it, and of those who stopped part way (not
     * finished and not seen for 14 days).
     */
    protected function finish_pass(): void {
        global $DB;
        $ppass = dataset::get_complete_pass('progress');
        $dpass = dataset::get_complete_pass('dropoff');
        $away = time() - \local_chronifycompliance\report\reports\dropoff::DEFAULT_AWAY * DAYSECS;
        $done = [];
        $stopped = [];
        if ($ppass) {
            $rs = $DB->get_recordset_sql(
                "SELECT t.id, t.courseid, t.seconds FROM {" . self::TABLE . "} t
                   JOIN {" . progress::TABLE . "} p ON p.pass = :ppass AND p.userid = t.userid AND p.courseid = t.courseid
                  WHERE t.pass = :pass AND p.timecompleted > 0",
                ['pass' => $this->pass, 'ppass' => $ppass]
            );
            foreach ($rs as $r) {
                $done[(int) $r->courseid][] = (int) $r->seconds;
            }
            $rs->close();
        }
        if ($dpass) {
            $rs = $DB->get_recordset_sql(
                "SELECT t.id, t.courseid, t.seconds FROM {" . self::TABLE . "} t
                   JOIN {" . dropoff::TABLE . "} d ON d.pass = :dpass AND d.userid = t.userid AND d.courseid = t.courseid
                  WHERE t.pass = :pass AND d.furthest < d.steps AND d.lastseen < :away",
                ['pass' => $this->pass, 'dpass' => $dpass, 'away' => $away]
            );
            foreach ($rs as $r) {
                $stopped[(int) $r->courseid][] = (int) $r->seconds;
            }
            $rs->close();
        }
        $rows = [];
        foreach (array_unique(array_merge(array_keys($done), array_keys($stopped))) as $courseid) {
            $rows[] = ['pass' => $this->pass, 'courseid' => $courseid, 'completers' => count($done[$courseid] ?? []),
                'mediancompleted' => timespent::median_of($done[$courseid] ?? []),
                'stoppers' => count($stopped[$courseid] ?? []), 'medianstopped' => timespent::median_of($stopped[$courseid] ?? [])];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            $DB->insert_records(self::TABLE_COURSE, $chunk);
        }
    }

    /**
     * Pace of a person against the usual time of the course.
     *
     * @param int $seconds Their time in the course.
     * @param bool $completed Whether they completed it.
     * @param int $usual Median time of those who completed it.
     * @param int $completers How many completed it.
     * @return string One of the PACE_* constants, or '' for none.
     */
    public static function pace(int $seconds, bool $completed, int $usual, int $completers): string {
        if ($completers < self::MIN_COMPLETERS || $usual <= 0) {
            return '';
        }
        if ($seconds > self::SLOW * $usual) {
            return self::PACE_SLOW;
        }
        if (!$completed) {
            return '';
        }
        return $seconds < self::FAST * $usual ? self::PACE_FAST : self::PACE_ONTIME;
    }

    /**
     * SQL for the pace of a progress row, for filters and sorting.
     *
     * @param string $seconds Time column.
     * @param string $completed Completion time column.
     * @param string $usual Usual time column.
     * @param string $completers Completers column.
     * @return string CASE expression giving fast, ontime, slow or ''.
     */
    public static function pace_sql(string $seconds, string $completed, string $usual, string $completers): string {
        $min = self::MIN_COMPLETERS;
        return "CASE WHEN {$seconds} IS NULL OR COALESCE({$completers}, 0) < {$min} OR COALESCE({$usual}, 0) <= 0 THEN ''
                     WHEN COALESCE({$seconds}, 0) > " . self::SLOW . " * {$usual} THEN '" . self::PACE_SLOW . "'
                     WHEN {$completed} = 0 THEN ''
                     WHEN COALESCE({$seconds}, 0) < " . self::FAST . " * {$usual} THEN '" . self::PACE_FAST . "'
                     ELSE '" . self::PACE_ONTIME . "' END";
    }

    /**
     * Course deleted: the site totals have no course.
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
        $DB->delete_records(self::TABLE_COURSE, ['courseid' => $courseid]);
    }

    /**
     * People with time, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        return ['people' => $DB->count_records(self::TABLE_USER, ['pass' => $this->pass])];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {user}');
    }
}
