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
use local_chronifycompliance\data\refresher;

/**
 * A ready report. Every report has the same layout: title, data age with Refresh now, filters, two to four
 * headline numbers, one chart, then the detail table (Report Builder, with its exports). Everything is read from the
 * plugin's own tables, filled by one dataset.
 *
 * The detail table is described as data (get_table()); the system report report_table builds it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_report {
    /** @var string Column type: whole number. */
    public const INT = 'int';
    /** @var string Column type: text. */
    public const TEXT = 'text';
    /** @var string Column type: day as YYYYMMDD. */
    public const DAY = 'day';
    /** @var string Column type: unix time. */
    public const TIME = 'time';
    /** @var string Column type: bytes. */
    public const BYTES = 'bytes';
    /** @var string Column type: percentage (0 to 100). */
    public const PERCENT = 'percent';
    /** @var string Column type: seconds. */
    public const SECONDS = 'seconds';

    /**
     * Report id, [a-z]+.
     *
     * @return string
     */
    abstract public function get_id(): string;

    /**
     * Position in the list of reports.
     *
     * @return int
     */
    abstract public function get_order(): int;

    /**
     * Dataset that fills the report's tables.
     *
     * @return string
     */
    abstract public function get_dataset(): string;

    /**
     * Headline numbers, two to four.
     *
     * @param filters $filters
     * @return array[] Each with label and value (formatted).
     */
    abstract public function get_headlines(filters $filters): array;

    /**
     * The one chart of the report.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    abstract public function get_chart(filters $filters): ?\core\chart_base;

    /**
     * The detail table.
     *
     * @param filters $filters
     * @return array With table (plugin table), joins (SQL with {alias} for the main table), where (SQL with {alias}),
     *     params, columns (each: name, title, field (SQL with {alias}), type, sortable) and sort (column name,
     *     SORT_ASC or SORT_DESC).
     */
    abstract public function get_table(filters $filters): array;

    /**
     * Filters the report offers: period, category, course.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period'];
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('report:' . $this->get_id() . ':name', 'local_chronifycompliance');
    }

    /**
     * One line saying what the report answers.
     *
     * @return string
     */
    public function get_description(): string {
        return get_string('report:' . $this->get_id() . ':desc', 'local_chronifycompliance');
    }

    /**
     * Whether the dataset finished its first load (before that the report shows the first load in progress).
     *
     * @return bool
     */
    public function is_ready(): bool {
        $state = refresher::get_state($this->get_dataset());
        return $state && (int) $state->timefinished > 0;
    }

    /**
     * Format a number for a headline.
     *
     * @param int|float $value
     * @param int $decimals
     * @return string
     */
    protected static function number($value, int $decimals = 0): string {
        return format_float((float) $value, $decimals, true);
    }

    /**
     * Label of a day for charts.
     *
     * @param int $day YYYYMMDD.
     * @return string
     */
    public static function day_label(int $day): string {
        $date = \DateTime::createFromFormat('Ymd', (string) $day, \core_date::get_server_timezone_object());
        return $date ? userdate($date->getTimestamp(), get_string('strftimedateshort', 'langconfig')) : (string) $day;
    }

    /**
     * Pass of a snapshot dataset to read.
     *
     * @return int
     */
    protected function pass(): int {
        return dataset::get_complete_pass($this->get_dataset());
    }
}
