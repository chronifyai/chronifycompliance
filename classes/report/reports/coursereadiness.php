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

use local_chronifycompliance\data\datasets\readiness as dataset;
use local_chronifycompliance\local\readiness;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Course readiness: courses that start within the next 30 days, and running courses, checked against eight things a
 * course needs before learners arrive. Built from the RepCourseReadiness design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coursereadiness extends designed_report {
    /** @var int Gaps in the card of common gaps. */
    private const GAPS = 5;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'coursereadiness';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 41;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'readiness';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepCourseReadiness';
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
     * The catalog watches courses starting soon that are not ready.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * About today: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Course or category, and courses starting soon or running.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $s = fn($id) => get_string('report:coursereadiness:' . $id, 'local_chronifycompliance');
        $options = [['value' => '', 'label' => $s('state:soon')], ['value' => dataset::RUNNING, 'label' => $s('state:running')]];
        return [design::scope_select($filters),
            ['name' => 'state', 'label' => $s('state'), 'options' => design::mark($options, self::extra($filters, 'state'))]];
    }

    /**
     * Chosen state: soon or running.
     *
     * @param filters $filters
     * @return string
     */
    private static function state(filters $filters): string {
        return self::extra($filters, 'state') === dataset::RUNNING ? dataset::RUNNING : dataset::SOON;
    }

    /**
     * Label of an item, for the list of what is missing.
     *
     * @param string $item
     * @return string
     */
    public static function item_label(string $item): string {
        return get_string('report:coursereadiness:gap:' . $item, 'local_chronifycompliance');
    }

    /**
     * Figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function figures(filters $filters): \stdClass {
        return $this->once('figures', $filters, fn() => $this->compute_figures($filters));
    }

    /**
     * Work out the figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function compute_figures(filters $filters): \stdClass {
        global $DB;
        [$scope, $params] = design::scope_sql($filters, 'r.courseid');
        $params['pass'] = $this->pass();
        $table = '{' . dataset::TABLE . '}';
        $f = $DB->get_record_sql(
            "SELECT COALESCE(SUM(CASE WHEN r.state = :soon1 THEN 1 ELSE 0 END), 0) AS soon,
                    COALESCE(SUM(CASE WHEN r.state = :soon2 AND r.gaps = 0 THEN 1 ELSE 0 END), 0) AS ready,
                    COALESCE(SUM(CASE WHEN r.state = :running1 THEN 1 ELSE 0 END), 0) AS running,
                    COALESCE(SUM(CASE WHEN r.state = :running2 AND r.gaps > 0 THEN 1 ELSE 0 END), 0) AS runningnotready
               FROM {$table} r WHERE r.pass = :pass AND {$scope}",
            $params + ['soon1' => dataset::SOON, 'soon2' => dataset::SOON, 'running1' => dataset::RUNNING,
                'running2' => dataset::RUNNING]
        );
        $f->notready = (int) $f->soon - (int) $f->ready;
        $f->bygaps = array_map('intval', $DB->get_records_sql_menu(
            "SELECT CASE WHEN r.gaps > 3 THEN 3 ELSE r.gaps END, COUNT(1)
               FROM {$table} r WHERE r.pass = :pass AND {$scope} AND r.state = :state
           GROUP BY CASE WHEN r.gaps > 3 THEN 3 ELSE r.gaps END",
            $params + ['state' => self::state($filters)]
        ));
        $f->items = array_fill_keys(readiness::ITEMS, 0);
        $rs = $DB->get_recordset_sql(
            "SELECT r.id, r.items FROM {$table} r WHERE r.pass = :pass AND {$scope} AND r.gaps > 0",
            $params
        );
        foreach ($rs as $r) {
            foreach (explode(',', (string) $r->items) as $item) {
                if (isset($f->items[$item])) {
                    $f->items[$item]++;
                }
            }
        }
        $rs->close();
        return $f;
    }

    /**
     * Headline: courses starting soon that are not ready.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $component = 'local_chronifycompliance';
        $f = $this->figures($filters);
        if (!(int) $f->soon) {
            return get_string('report:coursereadiness:headline:none', $component);
        }
        if (!$f->notready) {
            return get_string('report:coursereadiness:headline:ready', $component, self::number($f->soon));
        }
        return get_string('report:coursereadiness:headline', $component, ['notready' => self::number($f->notready),
            'soon' => self::number($f->soon)]);
    }

    /**
     * Starting soon, ready, not ready, running and not ready.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:coursereadiness:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        return [
            ['label' => $s('soon'), 'value' => self::number($f->soon), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('ready'), 'value' => self::number($f->ready),
                'sub' => (int) $f->soon ? $s('ready:sub', (int) round($f->ready / $f->soon * 100)) : '', 'tone' => 'ok'],
            ['label' => $s('notready'), 'value' => self::number($f->notready), 'sub' => $f->notready ? $s('notready:sub') : '',
                'tone' => 'crit'],
            ['label' => $s('running'), 'value' => self::number($f->runningnotready),
                'sub' => $s('running:sub', self::number($f->running)), 'tone' => 'warn'],
        ];
    }

    /**
     * Courses by gaps, and the most common gaps.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:coursereadiness:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $cols = [];
        foreach ([0 => 'accent', 1 => 'warn', 2 => 'crit', 3 => 'crit'] as $gaps => $tone) {
            $cols[] = [$s('gaps:' . $gaps), $f->bygaps[$gaps] ?? 0, $tone];
        }
        $items = array_filter($f->items);
        arsort($items);
        $rows = [];
        $critical = [readiness::TEACHER, readiness::VISIBLE];
        foreach (array_slice($items, 0, self::GAPS, true) as $item => $count) {
            $rows[] = [\core_text::strtoupper(\core_text::substr(self::item_label($item), 0, 1))
                . \core_text::substr(self::item_label($item), 1), $count, self::number($count),
                in_array($item, $critical, true) ? 'crit' : ($rows ? 'ink' : 'warn')];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $s('card:gaps'), 'sub' => $s('card:gaps:' . self::state($filters)), 'note' => '',
                    'chart' => design::columns($cols, 170)],
                ['title' => $s('card:common'), 'sub' => $s('card:common:sub'), 'note' => $rows ? '' : $s('card:common:none'),
                    'chart' => design::hbars($rows, 150)],
            ],
        ]];
    }

    /**
     * One row per course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:coursereadiness:col:' . $name, $component);
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        return [
            'table' => dataset::TABLE,
            'joins' => ['JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {alias}.state = :state AND {$scope}",
            'params' => $params + ['pass' => $this->pass(), 'state' => self::state($filters)],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
                ['name' => 'starts', 'title' => $title('starts'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.startdate', 'format' => fn($v) => self::short_date((int) $v)],
                ['name' => 'teachers', 'title' => $title('teachers'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.teachers'],
                ['name' => 'learners', 'title' => $title('learners'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.learners'],
                ['name' => 'gaps', 'title' => $title('gaps'), 'type' => self::INT, 'right' => true, 'field' => '{alias}.gaps'],
                ['name' => 'missing', 'title' => $title('missing'), 'type' => self::TEXT, 'field' => '{alias}.items',
                    'format' => function ($v) {
                        $labels = array_map(fn($i) => self::item_label($i), array_filter(explode(',', (string) $v)));
                        $text = implode(', ', $labels);
                        return $text === '' ? '' : \core_text::strtoupper(\core_text::substr($text, 0, 1))
                            . \core_text::substr($text, 1);
                    }],
            ],
            'sort' => ['starts', SORT_ASC],
        ];
    }
}
