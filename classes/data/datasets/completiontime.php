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

use local_chronifycompliance\data\row_dataset;

/**
 * Time to complete: every course completion with when the learner was enrolled and how many days the course expects
 * (from its start to its end date). Then, for each course and report period, the median and middle half of the days
 * taken and how many finished within the expected days. A snapshot of the course completions, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completiontime extends row_dataset {
    /** @var string Completions. */
    public const TABLE = 'local_chronifycompliance_ctime';
    /** @var string Figures per course and period. */
    public const TABLE_COURSE = 'local_chronifycompliance_ctcourse';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'completiontime';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_COURSE => ['user' => null, 'others' => []],
        ];
    }

    /**
     * Read completions after the high water mark. Enrolment time: the completion's own, else the earliest start of the
     * learner's enrolments in the course.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT cc.id AS rowkey, cc.course, cc.userid, cc.timeenrolled, cc.timecompleted, c.startdate, c.enddate,
                       (SELECT MIN(CASE WHEN ue.timestart > 0 THEN ue.timestart ELSE ue.timecreated END)
                          FROM {user_enrolments} ue
                          JOIN {enrol} e ON e.id = ue.enrolid
                         WHERE e.courseid = cc.course AND ue.userid = cc.userid) AS enrolstart
                  FROM {course_completions} cc
                  JOIN {course} c ON c.id = cc.course
                  JOIN {user} u ON u.id = cc.userid AND u.deleted = 0
                 WHERE cc.id > :after AND cc.timecompleted > 0
              ORDER BY cc.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Rows of a batch.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $rows = [];
        foreach ($records as $r) {
            $enrolled = (int) $r->timeenrolled > 0 ? (int) $r->timeenrolled : (int) $r->enrolstart;
            if ($enrolled <= 0 || $enrolled > (int) $r->timecompleted) {
                continue;
            }
            $length = (int) $r->enddate - (int) $r->startdate;
            $expected = (int) $r->enddate > 0 && $length > 0 ? (int) round($length / DAYSECS) : 0;
            $rows[] = ['courseid' => (int) $r->course, 'userid' => (int) $r->userid, 'timeenrolled' => $enrolled,
                'timecompleted' => (int) $r->timecompleted, 'expected' => $expected];
        }
        return [self::TABLE => $rows];
    }

    /**
     * A quantile of sorted values.
     *
     * @param float[] $sorted
     * @param float $q From 0 to 1.
     * @return float
     */
    public static function quantile(array $sorted, float $q): float {
        $n = count($sorted);
        if (!$n) {
            return 0.0;
        }
        $pos = ($n - 1) * $q;
        $low = (int) floor($pos);
        $high = (int) ceil($pos);
        return $sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($pos - $low);
    }

    /**
     * Figures of each course for each report period.
     */
    protected function finish_pass(): void {
        global $DB;
        $starts = [];
        foreach (\local_chronifycompliance\report\filters::PERIODS as $days) {
            $starts[$days] = usergetmidnight(time() - ($days - 1) * DAYSECS, \core_date::get_server_timezone());
        }
        $rows = [];
        $flush = function (int $courseid, array $items) use (&$rows, $starts) {
            foreach ($starts as $period => $start) {
                $in = array_values(array_filter($items, fn($i) => $i[1] >= $start));
                if (!$in) {
                    continue;
                }
                $days = array_column($in, 0);
                sort($days);
                $expected = (int) $in[0][2];
                $rows[] = ['pass' => $this->pass, 'courseid' => $courseid, 'period' => $period, 'completions' => count($in),
                    'median' => round(self::quantile($days, .5), 2), 'low' => round(self::quantile($days, .25), 2),
                    'high' => round(self::quantile($days, .75), 2), 'expected' => $expected,
                    'inexpected' => $expected ? count(array_filter($days, fn($d) => $d <= $expected)) : 0];
            }
        };
        $rs = $DB->get_recordset(
            self::TABLE,
            ['pass' => $this->pass],
            'courseid, id',
            'id, courseid, timeenrolled, timecompleted, expected'
        );
        $current = null;
        $items = [];
        foreach ($rs as $r) {
            if ($current !== null && (int) $r->courseid !== $current) {
                $flush($current, $items);
                $items = [];
            }
            $current = (int) $r->courseid;
            $items[] = [((int) $r->timecompleted - (int) $r->timeenrolled) / DAYSECS, (int) $r->timecompleted, (int) $r->expected];
            if (count($rows) >= 1000) {
                $DB->insert_records(self::TABLE_COURSE, $rows);
                $rows = [];
            }
        }
        $rs->close();
        if ($current !== null) {
            $flush($current, $items);
        }
        $DB->insert_records(self::TABLE_COURSE, $rows);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_completions}');
    }
}
