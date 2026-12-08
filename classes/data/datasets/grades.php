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
 * Grades: the final course grade of each learner as a percentage of the course total, with the grade to pass as a
 * percentage too (half the course total when the course sets none). A snapshot of the course total grades, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grades extends row_dataset {
    /** @var string Final grades. */
    public const TABLE = 'local_chronifycompliance_gfact';
    /** @var string Figures of each course for each report period. */
    public const TABLE_COURSE = 'local_chronifycompliance_gcourse';
    /** @var float Grade to pass when the course sets none, in percent. */
    public const DEFAULT_PASS = 50.0;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'grades';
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
     * Read course total grades after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT gg.id AS rowkey, gi.courseid, gg.userid, gg.finalgrade, gi.grademin, gi.grademax, gi.gradepass,
                       COALESCE(gg.timemodified, gg.timecreated, 0) AS timemodified
                  FROM {grade_grades} gg
                  JOIN {grade_items} gi ON gi.id = gg.itemid AND gi.itemtype = :course
                  JOIN {user} u ON u.id = gg.userid AND u.deleted = 0
                 WHERE gg.id > :after AND gg.finalgrade IS NOT NULL
              ORDER BY gg.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after, 'course' => 'course'], 0, $limit));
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
            $range = (float) $r->grademax - (float) $r->grademin;
            if ($range <= 0) {
                continue;
            }
            $percent = max(0, min(100, ((float) $r->finalgrade - (float) $r->grademin) / $range * 100));
            $pass = (float) $r->gradepass > 0
                ? max(0, min(100, ((float) $r->gradepass - (float) $r->grademin) / $range * 100))
                : self::DEFAULT_PASS;
            $rows[] = [
                'courseid' => (int) $r->courseid,
                'userid' => (int) $r->userid,
                'percent' => round($percent, 2),
                'gradepass' => round($pass, 2),
                'passed' => (int) (round($percent, 2) >= round($pass, 2)),
                'timemodified' => (int) $r->timemodified,
            ];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Figures of each course for each report period: graded learners, average, median and pass rate of the final
     * grades changed in the period (the median needs every grade of the course, so it is worked out here once).
     */
    protected function finish_pass(): void {
        global $DB;
        $starts = [];
        foreach (\local_chronifycompliance\report\filters::PERIODS as $days) {
            $starts[$days] = usergetmidnight(time() - ($days - 1) * DAYSECS, \core_date::get_server_timezone());
        }
        $rows = [];
        $flush = function (int $courseid, array $grades) use (&$rows, $starts) {
            foreach ($starts as $days => $start) {
                $in = array_values(array_filter($grades, fn($g) => $g[1] >= $start));
                $n = count($in);
                if (!$n) {
                    continue;
                }
                $percents = array_column($in, 0);
                $mid = intdiv($n - 1, 2);
                $median = $n % 2 ? $percents[$mid] : ($percents[$mid] + $percents[$mid + 1]) / 2;
                $rows[] = ['pass' => $this->pass, 'courseid' => $courseid, 'period' => $days, 'graded' => $n,
                    'average' => round(array_sum($percents) / $n, 2), 'median' => round($median, 2),
                    'passrate' => round(array_sum(array_column($in, 2)) / $n * 100, 2)];
            }
        };
        $rs = $DB->get_recordset(
            self::TABLE,
            ['pass' => $this->pass],
            'courseid, percent, id',
            'id, courseid, percent, passed, timemodified'
        );
        $current = null;
        $grades = [];
        foreach ($rs as $r) {
            if ($current !== null && (int) $r->courseid !== $current) {
                $flush($current, $grades);
                $grades = [];
            }
            $current = (int) $r->courseid;
            $grades[] = [(float) $r->percent, (int) $r->timemodified, (int) $r->passed];
            if (count($rows) >= 1000) {
                $DB->insert_records(self::TABLE_COURSE, $rows);
                $rows = [];
            }
        }
        $rs->close();
        if ($current !== null) {
            $flush($current, $grades);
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
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {grade_grades}');
    }
}
