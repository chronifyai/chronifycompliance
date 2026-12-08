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

use local_chronifycompliance\data\datasets\scorm;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * SCORM overview: per SCORM activity, learners, attempts and outcomes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scormoverview extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'scormoverview';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 80;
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
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'scorm';
    }

    /**
     * Filters offered.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['category'];
    }
    /**
     * Totals of the last pass.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function totals(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $filters->course_sql('s.courseid');
        return $DB->get_record_sql(
            "SELECT COUNT(1) AS packages, COALESCE(SUM(s.learners), 0) AS learners,
                                           COALESCE(SUM(s.completed), 0) AS completed, COALESCE(SUM(s.failed), 0) AS failed
                                      FROM {" . scorm::TABLE . "} s WHERE s.pass = :pass AND {$where}",
            $params + ['pass' => $this->pass()]
        );
    }

    /**
     * Packages, learners, completion rate, learners who failed.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        $component = 'local_chronifycompliance';
        $t = $this->totals($filters);
        $rate = (int) $t->learners ? round(100 * (int) $t->completed / (int) $t->learners) : 0;
        return [
            ['label' => get_string('report:scormoverview:packages', $component), 'value' => self::number($t->packages)],
            ['label' => get_string('report:scormoverview:learners', $component), 'value' => self::number($t->learners)],
            ['label' => get_string('report:scormoverview:rate', $component), 'value' => $rate . '%'],
            ['label' => get_string('report:scormoverview:failed', $component), 'value' => self::number($t->failed)],
        ];
    }

    /**
     * The ten packages with most learners: completed and not yet.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        [$where, $params] = $filters->course_sql('s.courseid');
        $rows = $DB->get_records_sql("SELECT s.scormid, sc.name, s.learners, s.completed
                                        FROM {" . scorm::TABLE . "} s JOIN {scorm} sc ON sc.id = s.scormid
                                       WHERE s.pass = :pass AND s.learners > 0 AND {$where}
                                    ORDER BY s.learners DESC", $params + ['pass' => $this->pass()], 0, 10);
        if (!$rows) {
            return null;
        }
        $component = 'local_chronifycompliance';
        $chart = new \core\chart_bar();
        $chart->set_stacked(true);
        $chart->set_horizontal(true);
        $chart->set_title(get_string('report:scormoverview:chart', $component));
        $chart->add_series(new \core\chart_series(
            get_string('report:scormoverview:col:completed', $component),
            array_map(fn($r) => (int) $r->completed, array_values($rows))
        ));
        $chart->add_series(new \core\chart_series(
            get_string('report:scormoverview:notcompleted', $component),
            array_map(fn($r) => (int) $r->learners - (int) $r->completed, array_values($rows))
        ));
        $chart->set_labels(array_map(
            fn($r) => format_string($r->name, true, ['context' => \context_system::instance()]),
            array_values($rows)
        ));
        return $chart;
    }

    /**
     * One row per SCORM activity.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $filters->course_sql('{alias}.courseid');
        $title = fn(string $name) => new \lang_string('report:scormoverview:col:' . $name, 'local_chronifycompliance');
        $int = fn(string $name) => ['name' => $name, 'title' => $title($name), 'type' => self::INT, 'field' => '{alias}.' . $name];
        return [
            'table' => scorm::TABLE,
            'joins' => ['JOIN {scorm} lccs ON lccs.id = {alias}.scormid', 'LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {$where}",
            'params' => $params + ['pass' => $this->pass()],
            'columns' => [
                ['name' => 'package', 'title' => $title('package'), 'type' => self::TEXT, 'field' => 'lccs.name'],
                self::course_column('{alias}.courseid', 'lccc'),
                $int('learners'),
                $int('attempts'),
                $int('completed'),
                $int('passed'),
                $int('failed'),
                ['name' => 'rate', 'title' => $title('rate'), 'type' => self::PERCENT,
                    'field' => 'CASE WHEN {alias}.learners > 0 THEN 100.0 * {alias}.completed / {alias}.learners ELSE NULL END'],
                self::time_column('time', 'report:scormoverview:col:time', self::scorm_time_sql()),
                ['name' => 'lastactivity', 'title' => $title('lastactivity'), 'type' => self::TIME,
                    'field' => '{alias}.lastactivity'],
            ],
            'sort' => ['learners', SORT_DESC],
        ];
    }

    /**
     * Median measured time per person in the package, from the cmtime dataset.
     *
     * @return string
     */
    private static function scorm_time_sql(): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('cmtime');
        return "(SELECT MAX(tc.median) FROM {" . \local_chronifycompliance\data\datasets\cmtime::TABLE . "} tc
                  WHERE tc.pass = {$pass} AND tc.modname = 'scorm' AND tc.instance = {alias}.scormid)";
    }
}
