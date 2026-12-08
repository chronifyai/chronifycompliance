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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\enrolments;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Enrolment health: active, suspended and ended enrolments per course and method, new enrolments, and the trend of
 * active enrolments.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrolmenthealth extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'enrolmenthealth';
    }

    /**
     * Fifth in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 50;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_LEARNERS;
    }

    /**
     * Filled by the enrolments dataset.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'enrolments';
    }

    /**
     * Period (for the trend) and category.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period', 'category'];
    }

    /**
     * Totals of the last pass.
     *
     * @param filters $filters
     * @return \stdClass active, suspended, ended, recent, total.
     */
    public static function totals(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $filters->course_sql('e.courseid');
        return $DB->get_record_sql(
            "SELECT COALESCE(SUM(e.active), 0) AS active, COALESCE(SUM(e.suspended), 0) AS suspended,
                                           COALESCE(SUM(e.ended), 0) AS ended, COALESCE(SUM(e.recent), 0) AS recent,
                                           COALESCE(SUM(e.total), 0) AS total
                                      FROM {" . enrolments::TABLE . "} e WHERE e.pass = :pass AND {$where}",
            $params + ['pass' => dataset::get_complete_pass('enrolments')]
        );
    }

    /**
     * Active, suspended, ended and new enrolments.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        $component = 'local_chronifycompliance';
        $totals = self::totals($filters);
        $headlines = [];
        foreach (['active', 'suspended', 'ended', 'recent'] as $field) {
            $headlines[] = ['label' => get_string('report:enrolmenthealth:col:' . $field, $component),
                'value' => self::number($totals->$field)];
        }
        return $headlines;
    }

    /**
     * Active enrolments per day over the period (site totals, recorded at each refresh).
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        $rows = $DB->get_records_select_menu(
            dataset::TABLE_SUM,
            'dataset = :dataset AND metric = :metric AND day >= :day',
            ['dataset' => 'enrolments', 'metric' => 'active', 'day' => $filters->get_from_day()],
            'day',
            'day, value'
        );
        if (!$rows) {
            return null;
        }
        $chart = new \core\chart_line();
        $chart->set_title(get_string('report:enrolmenthealth:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(
            get_string('report:enrolmenthealth:col:active', 'local_chronifycompliance'),
            array_map('intval', array_values($rows))
        ));
        $chart->set_labels(array_map(fn($day) => self::day_label((int) $day), array_keys($rows)));
        return $chart;
    }

    /**
     * One row per course and enrolment method.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $filters->course_sql('{alias}.courseid');
        $title = fn(string $name) => new \lang_string('report:enrolmenthealth:col:' . $name, 'local_chronifycompliance');
        $int = fn(string $name) => ['name' => $name, 'title' => $title($name), 'type' => self::INT, 'field' => '{alias}.' . $name];
        return [
            'table' => enrolments::TABLE,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {$where}",
            'params' => $params + ['pass' => dataset::get_complete_pass('enrolments')],
            'columns' => [
                self::course_column('{alias}.courseid', 'lccc'),
                ['name' => 'method', 'title' => $title('method'), 'type' => self::PLUGIN,
                    'field' => $GLOBALS['DB']->sql_concat("'enrol_'", '{alias}.method')],
                $int('total'),
                $int('active'),
                $int('suspended'),
                $int('ended'),
                $int('recent'),
            ],
            'sort' => ['active', SORT_DESC],
        ];
    }
}
