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
use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\data\datasets\enrolments;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Completion rates: per course, enrolled learners, completions in the period and in total, and the share that
 * completed. Completions come from course completed events (activity), enrolments from the enrolments dataset.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completionrates extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'completionrates';
    }

    /**
     * Third in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 30;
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
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'down'];
    }

    /**
     * Filled by the activity dataset (completions).
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'activity';
    }

    /**
     * Period and category.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period', 'category'];
    }

    /**
     * Completions in the period, total, and enrolled in courses with a completion.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        [$where, $params] = $filters->course_sql('c.courseid');
        $period = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {" . activity::TABLE_COMPL . "} c
                                           WHERE c.timecompleted >= :from AND {$where}",
            $params + ['from' => self::from_time($filters)]
        );
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {" . activity::TABLE_COMPL . "} c WHERE {$where}", $params);
        [$ewhere, $eparams] = $filters->course_sql('e.courseid');
        $enrolled = (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(e.active), 0) FROM {" . enrolments::TABLE . "} e
                                               WHERE e.pass = :pass AND {$ewhere}",
            $eparams + ['pass' => dataset::get_complete_pass('enrolments')]
        );
        return [
            ['label' => get_string('report:completionrates:period', $component), 'value' => self::number($period)],
            ['label' => get_string('report:completionrates:total', $component), 'value' => self::number($total)],
            ['label' => get_string('report:completionrates:enrolled', $component), 'value' => self::number($enrolled)],
        ];
    }

    /**
     * Completions per day.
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
            'day, completions'
        );
        if (!$rows) {
            return null;
        }
        $chart = new \core\chart_bar();
        $chart->set_title(get_string('report:completionrates:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(get_string(
            'report:completionrates:col:completionsperiod',
            'local_chronifycompliance'
        ), array_map('intval', array_values($rows))));
        $chart->set_labels(array_map(fn($day) => self::day_label((int) $day), array_keys($rows)));
        return $chart;
    }

    /**
     * One row per course with completion enabled.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $filters->course_sql('{alias}.id');
        $from = (int) self::from_time($filters);
        $pass = (int) dataset::get_complete_pass('enrolments');
        $compl = '{' . activity::TABLE_COMPL . '}';
        $enrol = '{' . enrolments::TABLE . '}';
        $enrolled = "(SELECT COALESCE(SUM(e.active), 0) FROM {$enrol} e WHERE e.courseid = {alias}.id AND e.pass = {$pass})";
        $completed = "(SELECT COUNT(1) FROM {$compl} c WHERE c.courseid = {alias}.id)";
        $title = fn(string $name) => new \lang_string('report:completionrates:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => 'course',
            'where' => "{alias}.id <> :site AND {alias}.enablecompletion = 1 AND {$where}",
            'params' => $params + ['site' => SITEID],
            'columns' => [
                self::course_column('{alias}.id', '{alias}'),
                ['name' => 'enrolled', 'title' => $title('enrolled'), 'type' => self::INT, 'field' => $enrolled],
                ['name' => 'completionsperiod', 'title' => $title('completionsperiod'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(1) FROM {$compl} c WHERE c.courseid = {alias}.id AND c.timecompleted >= {$from})"],
                ['name' => 'completions', 'title' => $title('completions'), 'type' => self::INT, 'field' => $completed],
                ['name' => 'rate', 'title' => $title('rate'), 'type' => self::PERCENT,
                    'field' => "CASE WHEN {$enrolled} > 0 THEN 100.0 * {$completed} / {$enrolled} ELSE NULL END"],
                ['name' => 'time', 'title' => $title('time'), 'type' => self::INT, 'right' => true,
                    'field' => self::usual_sql('mediancompleted'),
                    'format' => fn($v) => (int) $v > 0 ? self::active_time((int) $v) : ''],
            ],
            'sort' => ['completionsperiod', SORT_DESC],
        ];
    }

    /**
     * A usual time of the course, from the usertime dataset.
     *
     * @param string $column mediancompleted or medianstopped.
     * @return string
     */
    public static function usual_sql(string $column): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('usertime');
        return "(SELECT uc.{$column} FROM {" . \local_chronifycompliance\data\datasets\usertime::TABLE_COURSE . "} uc
                  WHERE uc.pass = {$pass} AND uc.courseid = {alias}.id)";
    }
}
