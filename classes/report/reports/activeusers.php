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

namespace local_chronifycompliance\report\reports;

use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Active users: how many people use the site each day, and over the last week and month.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activeusers extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'activeusers';
    }

    /**
     * First in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 10;
    }

    /**
     * Filled by the activity dataset.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'activity';
    }

    /**
     * Daily, weekly and monthly active users.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $today = activity::day_of();
        $distinct = fn(int $days) => (int) $DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid) FROM {' . activity::TABLE_ACTDAY . '} WHERE day >= :day',
            ['day' => activity::day_of(time() - ($days - 1) * DAYSECS)]
        );
        $average = $DB->get_field_sql('SELECT AVG(activeusers) FROM {' . activity::TABLE_SITEDAY . '} WHERE day >= :day
                                         AND day < :today', ['day' => $filters->get_from_day(), 'today' => $today]);
        return [
            ['label' => get_string('report:activeusers:daily', $component), 'value' => self::number((float) $average)],
            ['label' => get_string('report:activeusers:weekly', $component), 'value' => self::number($distinct(7))],
            ['label' => get_string('report:activeusers:monthly', $component), 'value' => self::number($distinct(30))],
        ];
    }

    /**
     * Active users per day over the period.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        $rows = $DB->get_records_select_menu(
            activity::TABLE_SITEDAY,
            'day >= :day',
            ['day' => $filters->get_from_day()],
            'day',
            'day, activeusers'
        );
        if (!$rows) {
            return null;
        }
        $chart = new \core\chart_line();
        $chart->set_title(get_string('report:activeusers:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(
            get_string('report:activeusers:col:activeusers', 'local_chronifycompliance'),
            array_map('intval', array_values($rows))
        ));
        $chart->set_labels(array_map(fn($day) => self::day_label((int) $day), array_keys($rows)));
        return $chart;
    }

    /**
     * One row per day.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $c = fn(string $name, string $type) => ['name' => $name, 'field' => '{alias}.' . $name, 'type' => $type,
            'title' => new \lang_string('report:activeusers:col:' . $name, 'local_chronifycompliance')];
        return [
            'table' => activity::TABLE_SITEDAY,
            'where' => '{alias}.day >= :from',
            'params' => ['from' => $filters->get_from_day()],
            'columns' => [
                $c('day', self::DAY),
                $c('activeusers', self::INT),
                $c('logins', self::INT),
                $c('failedlogins', self::INT),
                $c('events', self::INT),
                $c('completions', self::INT),
            ],
            'sort' => ['day', SORT_DESC],
        ];
    }
}
