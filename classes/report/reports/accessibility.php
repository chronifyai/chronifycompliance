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

use local_chronifycompliance\data\datasets\accessibility as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Accessibility: results of the Accessibility toolkit (tool_brickfield): errors in course content by kind and by
 * course, and the activity types that fail most. Shown when the toolkit is installed. Built from the RepAccessibility
 * design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class accessibility extends designed_report {
    /** @var int Rows in the course and activity cards. */
    private const ROWS = 4;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'accessibility';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 44;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'accessibility';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepAccessibility';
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
     * Shown when the toolkit is installed.
     *
     * @return bool
     */
    public function is_available(): bool {
        return dataset::is_installed();
    }

    /**
     * The catalog watches errors.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * Results are about today: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Course or category.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        return [design::scope_select($filters)];
    }

    /**
     * Name of an error kind.
     *
     * @param string $kind
     * @return string
     */
    public static function kind_name(string $kind): string {
        return get_string('report:accessibility:kind:' . $kind, 'local_chronifycompliance');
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
        [$scope, $params] = design::scope_sql($filters, 's.courseid');
        $params['pass'] = $this->pass();
        $sums = implode(', ', array_map(fn($k) => "COALESCE(SUM(s.e{$k}), 0) AS e{$k}", dataset::KINDS));
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS courses, COALESCE(SUM(CASE WHEN s.errors > 0 THEN 1 ELSE 0 END), 0) AS witherrors,
                    COALESCE(SUM(s.errors), 0) AS errors, COALESCE(SUM(s.activities), 0) AS activities,
                    COALESCE(SUM(s.failed), 0) AS failed, {$sums}
               FROM {" . dataset::TABLE . "} s WHERE s.pass = :pass AND {$scope}",
            $params
        );
        $f->courselist = $DB->get_records_sql(
            "SELECT s.courseid, c.fullname, s.errors FROM {" . dataset::TABLE . "} s JOIN {course} c ON c.id = s.courseid
              WHERE s.pass = :pass AND {$scope} AND s.errors > 0 ORDER BY s.errors DESC, c.fullname",
            $params,
            0,
            self::ROWS
        );
        [$ascope, $aparams] = design::scope_sql($filters, 'a.courseid');
        $f->types = $DB->get_records_sql(
            "SELECT a.component, SUM(a.total) AS total, SUM(a.failed) AS failed
               FROM {" . dataset::TABLE_ACTS . "} a WHERE a.pass = :pass AND {$ascope}
           GROUP BY a.component HAVING SUM(a.total) > 0",
            $aparams + ['pass' => $this->pass()]
        );
        $f->scoped = self::extra($filters, 'scope') !== '';
        return $f;
    }

    /**
     * Headline: errors and courses with errors.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $component = 'local_chronifycompliance';
        $f = $this->figures($filters);
        if (!(int) $f->courses) {
            return get_string(dataset::is_enabled() ? 'report:accessibility:headline:none'
                : 'report:accessibility:headline:off', $component);
        }
        if (!(int) $f->errors) {
            return get_string('report:accessibility:headline:clean', $component, self::number($f->courses));
        }
        return get_string('report:accessibility:headline', $component, ['errors' => self::number($f->errors),
            'courses' => self::number($f->witherrors)]);
    }

    /**
     * Courses checked, with errors, errors, activities that fail.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:accessibility:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $change = '';
        $tone = 'info';
        if (!$f->scoped && ($before = self::totals_before('accessibility', 7)['errors'] ?? null) !== null && $before > 0) {
            $pct = (int) round(((int) $f->errors - $before) / $before * 100);
            $change = $pct === 0 ? $s('errors:same') : $s($pct > 0 ? 'errors:up' : 'errors:down', abs($pct));
            $tone = $pct > 0 ? 'warn' : 'ok';
        }
        return [
            ['label' => $s('courses'), 'value' => self::number($f->courses), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('witherrors'), 'value' => self::number($f->witherrors),
                'sub' => (int) $f->courses ? $s('witherrors:sub', (int) round($f->witherrors / $f->courses * 100)) : '',
                'tone' => 'warn'],
            ['label' => $s('errors'), 'value' => self::number($f->errors), 'sub' => $change, 'tone' => $tone],
            ['label' => $s('failing'), 'value' => (int) $f->activities ? round($f->failed / $f->activities * 100) . '%' : '-',
                'sub' => (int) $f->activities ? $s('failing:sub', self::number($f->activities)) : '', 'tone' => 'info'],
        ];
    }

    /**
     * Errors by kind; courses with the most errors and activity types that fail most.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:accessibility:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $kinds = [];
        foreach (dataset::KINDS as $kind) {
            if ((int) $f->{'e' . $kind}) {
                $kinds[$kind] = (int) $f->{'e' . $kind};
            }
        }
        arsort($kinds);
        $rows = [];
        foreach ($kinds as $kind => $n) {
            $rows[] = [self::kind_name($kind), $n, self::number($n), [0 => 'crit', 1 => 'warn'][count($rows)] ?? 'ink'];
        }
        $courses = [];
        foreach (array_values($f->courselist) as $i => $c) {
            $courses[] = [self::course_text($c->fullname), (int) $c->errors, self::number($c->errors), $i === 0 ? 'crit' : 'ink'];
        }
        $types = [];
        foreach ($f->types as $t) {
            $name = get_string_manager()->string_exists('pluginname', $t->component)
                ? get_string('pluginname', $t->component) : $t->component;
            $types[] = [$name, (int) $t->failed / (int) $t->total * 100];
        }
        usort($types, fn($a, $b) => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
        $typerows = [];
        foreach (array_slice($types, 0, self::ROWS) as $i => [$name, $share]) {
            $typerows[] = [$name, (int) round($share), round($share) . '%', $i === 0 ? 'warn' : 'ink'];
        }
        $top = array_key_first($kinds);
        return [
            ['ratio' => null, 'cards' => [[
                'title' => $s('card:kinds'), 'sub' => $s('card:kinds:sub'),
                'note' => $rows ? ($top === 'image' ? $s('card:kinds:image') : '') : $s('card:empty'),
                'chart' => design::hbars($rows, 120),
            ]]],
            ['ratio' => '3fr 2fr', 'cards' => [
                ['title' => $s('card:courses'), 'sub' => $s('card:courses:sub'), 'note' => $courses ? '' : $s('card:empty'),
                    'chart' => design::hbars($courses, 160)],
                ['title' => $s('card:types'), 'sub' => $s('card:types:sub'), 'note' => $typerows ? '' : $s('card:empty'),
                    'chart' => design::hbars($typerows, 120)],
            ]],
        ];
    }

    /**
     * One row per checked course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:accessibility:col:' . $name, $component);
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        // The kind with the most errors: the first of the largest counts.
        $top = 'CASE';
        foreach (dataset::KINDS as $kind) {
            $others = implode(' AND ', array_map(fn($k) => "{alias}.e{$kind} >= {alias}.e{$k}", dataset::KINDS));
            $top .= " WHEN {alias}.e{$kind} > 0 AND {$others} THEN '{$kind}'";
        }
        $top .= " ELSE '' END";
        return [
            'table' => dataset::TABLE,
            'joins' => ['JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => "{alias}.pass = :pass AND {$scope}",
            'params' => $params + ['pass' => $this->pass()],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.courseid']],
                ['name' => 'checked', 'title' => $title('checked'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.checked', 'format' => fn($v) => (int) $v ? self::short_date((int) $v) : '-'],
                ['name' => 'activities', 'title' => $title('activities'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.activities'],
                ['name' => 'failing', 'title' => $title('failing'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.failed'],
                ['name' => 'errors', 'title' => $title('errors'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.errors'],
                ['name' => 'top', 'title' => $title('top'), 'type' => self::TEXT, 'field' => $top,
                    'format' => fn($v) => (string) $v === '' ? '' : self::kind_name((string) $v)],
            ],
            'sort' => ['errors', SORT_DESC],
        ];
    }
}
