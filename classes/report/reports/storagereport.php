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

use local_chronifycompliance\data\datasets\storage;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Storage: where file storage goes, by course, component and file area (sizes before Moodle shares identical files).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class storagereport extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'storage';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 60;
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
        return ['index' => 0, 'bad' => 'up'];
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'storage';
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
     * @return \stdClass files, bytes, courses.
     */
    private function totals(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $filters->course_sql('f.courseid');
        if ($filters->categoryid === 0 && $filters->courseid === 0) {
            $where = '1 = 1';
        }
        return $DB->get_record_sql(
            "SELECT COALESCE(SUM(f.files), 0) AS files, COALESCE(SUM(f.bytes), 0) AS bytes,
                                           COUNT(DISTINCT CASE WHEN f.courseid > 0 THEN f.courseid END) AS courses
                                      FROM {" . storage::TABLE . "} f WHERE f.pass = :pass AND {$where}",
            $params + ['pass' => $this->pass()]
        );
    }

    /**
     * Size, files and courses with files.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        $component = 'local_chronifycompliance';
        $totals = $this->totals($filters);
        return [
            ['label' => get_string('report:storage:bytes', $component), 'value' => display_size((int) $totals->bytes)],
            ['label' => get_string('report:storage:files', $component), 'value' => self::number($totals->files)],
            ['label' => get_string('report:storage:courses', $component), 'value' => self::number($totals->courses)],
        ];
    }

    /**
     * Size by component, largest eight.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        [$where, $params] = $filters->course_sql('f.courseid');
        if ($filters->categoryid === 0 && $filters->courseid === 0) {
            $where = '1 = 1';
        }
        $rows = $DB->get_records_sql("SELECT f.component, SUM(f.bytes) AS bytes
                                        FROM {" . storage::TABLE . "} f WHERE f.pass = :pass AND {$where}
                                    GROUP BY f.component ORDER BY SUM(f.bytes) DESC", $params + ['pass' => $this->pass()], 0, 8);
        if (!$rows) {
            return null;
        }
        $chart = new \core\chart_bar();
        $chart->set_horizontal(true);
        $chart->set_title(get_string('report:storage:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(
            get_string('report:storage:mb', 'local_chronifycompliance'),
            array_map(fn($r) => round((int) $r->bytes / 1048576, 1), array_values($rows))
        ));
        $chart->set_labels(array_map(fn($r) => \local_chronifycompliance\reportbuilder\local\entities\report_row::format(
            $r->component,
            self::PLUGIN
        ), array_values($rows)));
        return $chart;
    }

    /**
     * One row per course, component and file area.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $filters->course_sql('{alias}.courseid');
        if ($filters->categoryid === 0 && $filters->courseid === 0) {
            $where = '1 = 1';
        }
        $title = fn(string $name) => new \lang_string('report:storage:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => storage::TABLE,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {$where}",
            'params' => $params + ['pass' => $this->pass()],
            'columns' => [
                self::course_column('{alias}.courseid', 'lccc'),
                ['name' => 'component', 'title' => $title('component'), 'type' => self::PLUGIN, 'field' => '{alias}.component'],
                ['name' => 'filearea', 'title' => $title('filearea'), 'type' => self::TEXT, 'field' => '{alias}.filearea'],
                ['name' => 'files', 'title' => $title('files'), 'type' => self::INT, 'field' => '{alias}.files'],
                ['name' => 'bytes', 'title' => $title('bytes'), 'type' => self::BYTES, 'field' => '{alias}.bytes'],
            ],
            'sort' => ['bytes', SORT_DESC],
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
