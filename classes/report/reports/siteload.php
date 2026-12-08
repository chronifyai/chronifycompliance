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
use local_chronifycompliance\data\datasets\tasks;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Site load: events per day, and the scheduled and ad hoc tasks that run most, fail or take longest.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class siteload extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'siteload';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 100;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_SITE;
    }

    /**
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'tasks';
    }

    /**
     * Filters offered.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period'];
    }
    /**
     * Events per day, busiest day, task runs and failures.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $events = $DB->get_record_sql(
            'SELECT COALESCE(AVG(events), 0) AS average, COALESCE(MAX(events), 0) AS peak
                                         FROM {' . activity::TABLE_SITEDAY . '} WHERE day >= :day',
            ['day' => $filters->get_from_day()]
        );
        $tasks = $DB->get_record_sql('SELECT COALESCE(SUM(runs), 0) AS runs, COALESCE(SUM(failures), 0) AS failures
                                        FROM {' . tasks::TABLE . '} WHERE day >= :day', ['day' => $filters->get_from_day()]);
        return [
            ['label' => get_string('report:siteload:events', $component), 'value' => self::number($events->average)],
            ['label' => get_string('report:siteload:peak', $component), 'value' => self::number($events->peak)],
            ['label' => get_string('report:siteload:runs', $component), 'value' => self::number($tasks->runs)],
            ['label' => get_string('report:siteload:failures', $component), 'value' => self::number($tasks->failures)],
        ];
    }

    /**
     * Events per day and task run time per day.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        $events = $DB->get_records_select_menu(
            activity::TABLE_SITEDAY,
            'day >= :day',
            ['day' => $filters->get_from_day()],
            'day',
            'day, events'
        );
        if (!$events) {
            return null;
        }
        $minutes = $DB->get_records_sql_menu('SELECT day, SUM(seconds) FROM {' . tasks::TABLE . '} WHERE day >= :day
                                               GROUP BY day', ['day' => $filters->get_from_day()]);
        $component = 'local_chronifycompliance';
        $chart = new \core\chart_line();
        $chart->set_title(get_string('report:siteload:chart', $component));
        $chart->add_series(new \core\chart_series(
            get_string('report:siteload:col:events', $component),
            array_map('intval', array_values($events))
        ));
        $series = new \core\chart_series(
            get_string('report:siteload:taskminutes', $component),
            array_map(fn($day) => round((int) ($minutes[$day] ?? 0) / 60), array_keys($events))
        );
        $series->set_yaxis(1);
        $eventaxis = new \core\chart_axis();
        $eventaxis->set_label(get_string('report:siteload:col:events', $component));
        $chart->set_yaxis($eventaxis, 0);
        $axis = new \core\chart_axis();
        $axis->set_position(\core\chart_axis::POS_RIGHT);
        $axis->set_label(get_string('report:siteload:taskminutes', $component));
        $chart->set_yaxis($axis, 1);
        $chart->add_series($series);
        $chart->set_labels(array_map(fn($day) => self::day_label((int) $day), array_keys($events)));
        return $chart;
    }

    /**
     * One row per task and day in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $title = fn(string $name) => new \lang_string('report:siteload:col:' . $name, 'local_chronifycompliance');
        $col = fn(string $name, string $type) => ['name' => $name, 'title' => $title($name), 'type' => $type,
            'field' => '{alias}.' . $name];
        return [
            'table' => tasks::TABLE,
            'where' => '{alias}.day >= :from',
            'params' => ['from' => $filters->get_from_day()],
            'columns' => [$col('day', self::DAY), $col('classname', self::TEXT), $col('runs', self::INT),
                $col('failures', self::INT), $col('seconds', self::SECONDS), $col('maxseconds', self::SECONDS)],
            'sort' => ['seconds', SORT_DESC],
        ];
    }

    /**
     * Reports about the whole site are for leaders only.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [];
    }
}
