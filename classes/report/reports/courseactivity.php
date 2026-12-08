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
 * Course activity: which courses people use, by active users and events in the period.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courseactivity extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'courseactivity';
    }

    /**
     * Second in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 20;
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
        return ['index' => 2, 'bad' => 'up'];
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
     * Active users and events per course in the period (course filter applied), read once per request.
     *
     * @param filters $filters
     * @return array Course id => [users, events].
     */
    public static function per_course(filters $filters): array {
        global $DB;
        static $cache = [];
        $key = json_encode($filters->to_array());
        if (isset($cache[$key]) && !PHPUNIT_TEST) {
            return $cache[$key];
        }
        [$where, $params] = $filters->course_sql('a.courseid');
        $params += ['from' => $filters->get_from_day(), 'site' => SITEID];
        return $cache[$key] = $DB->get_records_sql("SELECT a.courseid, COUNT(DISTINCT a.userid) AS users, SUM(a.events) AS events
                                       FROM {" . activity::TABLE_ACTDAY . "} a
                                      WHERE a.day >= :from AND a.courseid <> :site AND {$where}
                                   GROUP BY a.courseid", $params);
    }

    /**
     * Courses used, events, and courses with no activity.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $courses = self::per_course($filters);
        [$where, $params] = $filters->course_sql('c.id');
        $all = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {course} c WHERE c.id <> :site AND {$where}",
            $params + ['site' => SITEID]
        );
        return [
            ['label' => get_string('report:courseactivity:active', $component), 'value' => self::number(count($courses))],
            ['label' => get_string('report:courseactivity:events', $component),
                'value' => self::number(array_sum(array_column($courses, 'events')))],
            ['label' => get_string('report:courseactivity:quiet', $component), 'value' => self::number($all - count($courses))],
        ];
    }

    /**
     * The ten courses with most active users.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        $courses = self::per_course($filters);
        if (!$courses) {
            return null;
        }
        uasort($courses, fn($a, $b) => (int) $b->users <=> (int) $a->users);
        $top = array_slice($courses, 0, 10, true);
        $names = $DB->get_records_list('course', 'id', array_keys($top), '', 'id, fullname');
        $chart = new \core\chart_bar();
        $chart->set_horizontal(true);
        $chart->set_title(get_string('report:courseactivity:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(
            get_string('report:courseactivity:col:activeusers', 'local_chronifycompliance'),
            array_map(fn($c) => (int) $c->users, array_values($top))
        ));
        $chart->set_labels(array_map(fn($id) => self::course_label((int) $id, $names[$id]->fullname ?? null), array_keys($top)));
        return $chart;
    }

    /**
     * One row per course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $filters->course_sql('{alias}.id');
        $from = (int) $filters->get_from_day();
        $act = '{' . activity::TABLE_ACTDAY . '}';
        $title = fn(string $name) => new \lang_string('report:courseactivity:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => 'course',
            'joins' => ['JOIN {course_categories} lcccat ON lcccat.id = {alias}.category'],
            'where' => "{alias}.id <> :site AND {$where}",
            'params' => $params + ['site' => SITEID],
            'columns' => [
                self::course_column('{alias}.id', '{alias}'),
                ['name' => 'category', 'title' => new \lang_string('category'), 'field' => 'lcccat.name', 'type' => self::TEXT],
                ['name' => 'activeusers', 'title' => $title('activeusers'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(DISTINCT a.userid) FROM {$act} a
                                  WHERE a.courseid = {alias}.id AND a.day >= {$from})"],
                ['name' => 'hours', 'title' => $title('hours'), 'type' => self::INT, 'field' => self::hours_sql($filters),
                    'format' => fn($v) => $v === null ? '' : self::number(round((int) $v / HOURSECS))],
                ['name' => 'events', 'title' => $title('events'), 'type' => self::INT,
                    'field' => "(SELECT COALESCE(SUM(a.events), 0) FROM {$act} a
                                  WHERE a.courseid = {alias}.id AND a.day >= {$from})"],
                ['name' => 'lastday', 'title' => $title('lastday'), 'type' => self::DAY,
                    'field' => "(SELECT MAX(a.day) FROM {$act} a WHERE a.courseid = {alias}.id)"],
            ],
            'sort' => ['activeusers', SORT_DESC],
        ];
    }

    /**
     * Active seconds of the course's learners in the period, from the timespent dataset (empty for other periods).
     *
     * @param filters $filters
     * @return string
     */
    private static function hours_sql(filters $filters): string {
        $period = (int) $filters->period;
        if (!in_array($period, \local_chronifycompliance\data\datasets\timespent::PERIODS, true)) {
            return 'NULL';
        }
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('timespent');
        return "(SELECT ts.seconds FROM {" . \local_chronifycompliance\data\datasets\timespent::TABLE . "} ts
                  WHERE ts.pass = {$pass} AND ts.courseid = {alias}.id AND ts.period = {$period})";
    }
}
