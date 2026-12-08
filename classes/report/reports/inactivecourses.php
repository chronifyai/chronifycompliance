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
 * Inactive courses: courses nobody used in the period, with their enrolments and last activity, to tidy up or
 * archive.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inactivecourses extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'inactivecourses';
    }

    /**
     * Fourth in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 40;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_COURSES;
    }

    /**
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'up'];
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
     * Period and category.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period', 'category'];
    }

    /**
     * Courses with no activity in the period, as SQL condition on a course alias.
     *
     * @param string $alias
     * @param filters $filters
     * @return string
     */
    private static function inactive_sql(string $alias, filters $filters): string {
        return "NOT EXISTS (SELECT 1 FROM {" . activity::TABLE_ACTDAY . "} a WHERE a.courseid = {$alias}.id
                                AND a.day >= " . (int) $filters->get_from_day() . ")";
    }

    /**
     * Counts of inactive courses.
     *
     * @param filters $filters
     * @return array [inactive, visible inactive, with enrolled learners, all]
     */
    public static function counts(filters $filters): array {
        global $DB;
        [$where, $params] = $filters->course_sql('c.id');
        $params += ['site' => SITEID, 'pass' => dataset::get_complete_pass('enrolments')];
        $inactive = self::inactive_sql('c', $filters);
        $row = $DB->get_record_sql("SELECT COUNT(1) AS allcourses,
                                           SUM(CASE WHEN {$inactive} THEN 1 ELSE 0 END) AS inactive,
                                           SUM(CASE WHEN {$inactive} AND c.visible = 1 THEN 1 ELSE 0 END) AS visible,
                                           SUM(CASE WHEN {$inactive} AND EXISTS (SELECT 1 FROM {" . enrolments::TABLE . "} e
                                               WHERE e.courseid = c.id AND e.pass = :pass AND e.active > 0)
                                               THEN 1 ELSE 0 END) AS enrolled
                                      FROM {course} c
                                     WHERE c.id <> :site AND {$where}", $params);
        return [(int) $row->inactive, (int) $row->visible, (int) $row->enrolled, (int) $row->allcourses];
    }

    /**
     * Inactive courses, visible ones, and ones with enrolled learners.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        $component = 'local_chronifycompliance';
        [$inactive, $visible, $enrolled] = self::counts($filters);
        return [
            ['label' => get_string('report:inactivecourses:inactive', $component), 'value' => self::number($inactive)],
            ['label' => get_string('report:inactivecourses:visible', $component), 'value' => self::number($visible)],
            ['label' => get_string('report:inactivecourses:enrolled', $component), 'value' => self::number($enrolled)],
        ];
    }

    /**
     * Active and inactive courses.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        $component = 'local_chronifycompliance';
        [$inactive, , , $all] = self::counts($filters);
        if (!$all) {
            return null;
        }
        $chart = new \core\chart_pie();
        $chart->set_doughnut(true);
        $chart->set_title(get_string('report:inactivecourses:chart', $component));
        $chart->add_series(new \core\chart_series(get_string('courses'), [$all - $inactive, $inactive]));
        $chart->set_labels([get_string('report:inactivecourses:activecourses', $component),
            get_string('report:inactivecourses:inactive', $component)]);
        return $chart;
    }

    /**
     * One row per inactive course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $filters->course_sql('{alias}.id');
        $pass = (int) dataset::get_complete_pass('enrolments');
        $title = fn(string $name) => new \lang_string('report:inactivecourses:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => 'course',
            'joins' => ['JOIN {course_categories} lcccat ON lcccat.id = {alias}.category'],
            'where' => "{alias}.id <> :site AND " . self::inactive_sql('{alias}', $filters) . " AND {$where}",
            'params' => $params + ['site' => SITEID],
            'columns' => [
                self::course_column('{alias}.id', '{alias}'),
                ['name' => 'category', 'title' => new \lang_string('category'), 'field' => 'lcccat.name', 'type' => self::TEXT],
                ['name' => 'visible', 'title' => $title('visible'), 'type' => self::YESNO, 'field' => '{alias}.visible'],
                ['name' => 'enrolled', 'title' => $title('enrolled'), 'type' => self::INT,
                    'field' => "(SELECT COALESCE(SUM(e.active), 0) FROM {" . enrolments::TABLE . "} e
                                  WHERE e.courseid = {alias}.id AND e.pass = {$pass})"],
                ['name' => 'lastday', 'title' => $title('lastday'), 'type' => self::DAY,
                    'field' => "(SELECT MAX(a.day) FROM {" . activity::TABLE_ACTDAY . "} a WHERE a.courseid = {alias}.id)"],
                ['name' => 'created', 'title' => $title('created'), 'type' => self::TIME, 'field' => '{alias}.timecreated'],
            ],
            'sort' => ['enrolled', SORT_DESC],
        ];
    }
}
