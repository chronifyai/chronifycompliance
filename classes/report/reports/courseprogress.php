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
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\risk_score;

/**
 * Course progress: where each learner stands in each course, with the risk score of stalling. One row per active
 * enrolment, from the progress dataset; filtered by course or category, profile fields and search.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courseprogress extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'courseprogress';
    }

    /**
     * Second in the list, after Active users.
     *
     * @return int
     */
    public function get_order(): int {
        return 12;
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
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Filled by the progress dataset.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'progress';
    }

    /**
     * People filters with the course list; no period.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['people', 'courses'];
    }

    /**
     * Condition on the progress table for the filters.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$courses, $cparams] = $filters->courses_sql("{$alias}.courseid");
        [$people, $pparams] = $filters->people_sql("{$alias}.userid", dataset::get_complete_pass('people'));
        return ["{$alias}.pass = :ppass AND {$courses} AND {$people}",
            ['ppass' => $this->pass()] + $cparams + $pparams];
    }

    /**
     * Counts of the filtered enrolments.
     *
     * @param filters $filters
     * @return \stdClass total, completed, inprogress, notstarted, highrisk
     */
    private function counts(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $this->where($filters, 'p');
        $high = (new risk_score())->get('risk_band_high');
        return $DB->get_record_sql(
            "SELECT COUNT(1) AS total,
                    COALESCE(SUM(CASE WHEN p.timecompleted > 0 THEN 1 ELSE 0 END), 0) AS completed,
                    COALESCE(SUM(CASE WHEN p.timecompleted = 0 AND (p.lastaccess > 0 OR p.done > 0) THEN 1 ELSE 0 END), 0)
                        AS inprogress,
                    COALESCE(SUM(CASE WHEN p.timecompleted = 0 AND p.lastaccess = 0 AND p.done = 0 THEN 1 ELSE 0 END), 0)
                        AS notstarted,
                    COALESCE(SUM(CASE WHEN p.risk >= :high THEN 1 ELSE 0 END), 0) AS highrisk
               FROM {" . progress::TABLE . "} p
              WHERE {$where}",
            $params + ['high' => $high]
        );
    }

    /**
     * Completed, in progress, not started, high risk.
     *
     * @param filters $filters
     * @return array
     */
    public function get_headlines(filters $filters): array {
        $c = $this->counts($filters);
        $label = fn($key) => get_string('report:courseprogress:' . $key, 'local_chronifycompliance');
        return [
            ['label' => $label('completed'), 'value' => self::number($c->completed), 'tone' => 'good'],
            ['label' => $label('inprogress'), 'value' => self::number($c->inprogress)],
            ['label' => $label('notstarted'), 'value' => self::number($c->notstarted)],
            ['label' => $label('highrisk'), 'value' => self::number($c->highrisk), 'tone' => 'bad'],
        ];
    }

    /**
     * Headline: how many enrolments are at high risk.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $c = $this->counts($filters);
        if (!(int) $c->total) {
            return null;
        }
        return get_string(
            'report:courseprogress:headline',
            'local_chronifycompliance',
            (object) ['high' => self::number($c->highrisk), 'total' => self::number($c->total)]
        );
    }

    /**
     * No chart: the table is the report.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        return null;
    }

    /**
     * One row per enrolment: person, profile fields filtered by, course, progress, risk, dates.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $title = fn(string $name) => new \lang_string('report:courseprogress:col:' . $name, 'local_chronifycompliance');
        $high = (new risk_score())->get('risk_band_high');
        $columns = array_merge(
            [self::person_column('{alias}.userid')],
            self::profile_columns($filters, '{alias}.userid'),
            [
                self::course_column('{alias}.courseid', 'lccc'),
                ['name' => 'progress', 'title' => $title('progress'), 'type' => self::PROGRESS, 'field' => '{alias}.progress'],
                ['name' => 'risk', 'title' => $title('risk'), 'type' => self::RISK, 'field' => '{alias}.risk'],
                ['name' => 'enrolled', 'title' => $title('enrolled'), 'type' => self::DATE, 'field' => '{alias}.timeenrolled'],
                ['name' => 'completed', 'title' => $title('completed'), 'type' => self::DATE,
                    'field' => '{alias}.timecompleted'],
            ]
        );
        return [
            'table' => progress::TABLE,
            'joins' => ['JOIN {user} lccu ON lccu.id = {alias}.userid', 'JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => $where,
            'params' => $params,
            'columns' => $columns,
            'sort' => ['person', SORT_ASC],
            'rowclass' => "CASE WHEN {alias}.timecompleted > 0 THEN 'lcc-row-done'
                                WHEN {alias}.risk >= {$high} THEN 'lcc-row-risk' ELSE '' END",
        ];
    }
}
