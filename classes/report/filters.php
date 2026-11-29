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

namespace local_chronifycompliance\report;

use local_chronifycompliance\data\dataset;

/**
 * Filters of a report: period, category and course. Reports offer only the filters their summary tables can answer.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class filters {
    /** @var int[] Periods offered, in days. */
    public const PERIODS = [7, 30, 90, 365];
    /** @var int Default period. */
    public const DEFAULT_PERIOD = 30;

    /**
     * Constructor.
     *
     * @param int $period Days back from today, today included.
     * @param int $categoryid Course category, 0 for all.
     * @param int $courseid Course, 0 for all.
     */
    public function __construct(
        /** @var int Days. */
        public readonly int $period = self::DEFAULT_PERIOD,
        /** @var int Category id or 0. */
        public readonly int $categoryid = 0,
        /** @var int Course id or 0. */
        public readonly int $courseid = 0,
    ) {
    }

    /**
     * From request or report parameters, keeping only valid values.
     *
     * @param array $values period, category, course.
     * @return self
     */
    public static function from_array(array $values): self {
        $period = (int) ($values['period'] ?? self::DEFAULT_PERIOD);
        return new self(
            in_array($period, self::PERIODS, true) ? $period : self::DEFAULT_PERIOD,
            max(0, (int) ($values['category'] ?? 0)),
            max(0, (int) ($values['course'] ?? 0)),
        );
    }

    /**
     * As parameters for links and the report table.
     *
     * @return array
     */
    public function to_array(): array {
        return ['period' => $this->period, 'category' => $this->categoryid, 'course' => $this->courseid];
    }

    /**
     * First day of the period, YYYYMMDD.
     *
     * @param int|null $now
     * @return int
     */
    public function get_from_day(?int $now = null): int {
        return dataset::day_of(($now ?? time()) - ($this->period - 1) * DAYSECS);
    }

    /**
     * SQL restricting a course id column to the chosen course or category.
     *
     * @param string $column Course id column.
     * @return array [sql, params]; sql is '1 = 1' without a course filter.
     */
    public function course_sql(string $column): array {
        if ($this->courseid) {
            return ["{$column} = :fcourse", ['fcourse' => $this->courseid]];
        }
        if ($this->categoryid) {
            $category = \core_course_category::get($this->categoryid, IGNORE_MISSING, true);
            if ($category) {
                return ["{$column} IN (SELECT fc.id FROM {course} fc JOIN {course_categories} fcc ON fcc.id = fc.category
                                       WHERE fcc.id = :fcat OR fcc.path LIKE :fcatpath)",
                    ['fcat' => $this->categoryid, 'fcatpath' => $category->path . '/%']];
            }
        }
        return ['1 = 1', []];
    }
}
