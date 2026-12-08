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

use local_chronifycompliance\data\datasets\patterns;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\whatworks as works;

/**
 * What works: course design patterns across the site against completion and week one drop off, and the courses that
 * could use the strongest ones. Built from the RepWhatWorks design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatworks extends designed_report {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Courses listed as missing the strongest patterns. */
    private const MISSING_ROWS = 3;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'whatworks';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 130;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'patterns';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepWhatWorks';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_DESIGN;
    }

    /**
     * About courses as they are: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * The page has its own tables instead of the standard one.
     *
     * @return bool
     */
    public function has_table(): bool {
        return false;
    }

    /**
     * Category, format and which courses.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $s = fn($id) => get_string('report:whatworks:' . $id, self::C);
        $categories = [['value' => '', 'label' => $s('allcategories')]];
        foreach (
            \local_chronifycompliance\local\scope::for_user()->filter_categories(
                \core_course_category::make_categories_list()
            ) as $id => $name
        ) {
            $categories[] = ['value' => (string) $id, 'label' => $name];
        }
        $formats = [['value' => '', 'label' => $s('allformats')]];
        foreach (\core_component::get_plugin_list('format') as $name => $dir) {
            $formats[] = ['value' => $name, 'label' => get_string('pluginname', 'format_' . $name)];
        }
        $periods = [['value' => works::ENDED, 'label' => $s('period:ended')], ['value' => works::ALL, 'label' => $s('period:all')]];
        return [
            ['name' => 'cat', 'label' => $s('category'), 'options' => design::mark($categories, self::extra($filters, 'cat'))],
            ['name' => 'format', 'label' => $s('format'), 'options' => design::mark($formats, self::extra($filters, 'format'))],
            ['name' => 'period', 'label' => $s('period'), 'options' => design::mark($periods, self::extra($filters, 'period'))],
        ];
    }

    /**
     * Courses and stats for the filters, once per page.
     *
     * @param filters $filters
     * @return \stdClass courses, stats, strongest, period
     */
    private function figures(filters $filters): \stdClass {
        return $this->once('figures', $filters, function () use ($filters) {
            $period = self::extra($filters, 'period') === works::ALL ? works::ALL : works::ENDED;
            $courses = works::courses((int) self::extra($filters, 'cat'), (string) self::extra($filters, 'format'), $period);
            $stats = works::stats($courses);
            return (object) ['courses' => $courses, 'stats' => $stats, 'strongest' => works::strongest($stats),
                'period' => $period];
        });
    }

    /**
     * A pattern's label.
     *
     * @param string $pattern
     * @param string $form '' for the table, short for the tile, missing for a list, hint for the course report.
     * @return string
     */
    public static function label(string $pattern, string $form = ''): string {
        return get_string('report:whatworks:p:' . $pattern . ($form === '' ? '' : ':' . $form), self::C);
    }

    /**
     * The strongest pattern as a sentence, or that there is not enough to compare.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        if (!$f->strongest) {
            return get_string('report:whatworks:headline:none', self::C);
        }
        $top = $f->strongest[0];
        return get_string('report:whatworks:p:' . $top['pattern'] . ':hint', self::C, $top['diff']);
    }

    /**
     * Courses compared, patterns shown, the strongest and the courses missing it.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:whatworks:' . $id, self::C, $a);
        $f = $this->figures($filters);
        $top = $f->strongest[0] ?? null;
        $missing = $top ? count(array_filter($f->courses, fn($c) => !in_array($top['pattern'], $c->flags, true))) : 0;
        $hidden = count($f->stats['hidden']);
        return [
            ['label' => $s('num:courses'), 'value' => self::number(count($f->courses)),
                'sub' => $s($f->period === works::ALL ? 'num:courses:all' : 'num:courses:ended'), 'tone' => 'info'],
            ['label' => $s('num:shown'), 'value' => self::number(count($f->stats['shown'])),
                'sub' => $hidden ? $s('num:hidden', $hidden) : '', 'tone' => ''],
            ['label' => $s('num:strongest'), 'value' => $top ? self::label($top['pattern'], 'short') : '-',
                'sub' => $top ? $s('num:points', $top['diff']) : '', 'tone' => 'ok'],
            ['label' => $s('num:missing'), 'value' => self::number($missing),
                'sub' => $top ? $s('num:of', self::number(count($f->courses))) : '', 'tone' => ''],
        ];
    }

    /**
     * No standard cards: the patterns and the courses missing them are the lead panel.
     *
     * @param filters $filters
     * @return array
     */
    public function get_cards(filters $filters): array {
        return [];
    }

    /**
     * The table of patterns, the courses that could use the strongest ones, and how it is worked out.
     *
     * @param filters $filters
     * @return array|null
     */
    public function get_lead_panel(filters $filters): ?array {
        global $DB;
        $f = $this->figures($filters);
        $max = max(array_merge([1], array_map(fn($s) => abs($s['diff']), $f->stats['shown'])));
        $rows = [];
        foreach ($f->stats['shown'] as $s) {
            $rows[] = ['label' => self::label($s['pattern']), 'courses' => $s['with'] . ' / ' . $s['without'],
                'with' => $s['completionwith'] . '%', 'without' => $s['completionwithout'] . '%',
                'width' => (int) round(abs($s['diff']) / $max * 100), 'up' => $s['diff'] >= 0,
                'diff' => ($s['diff'] > 0 ? '+' : '') . $s['diff'], 'drop' => $s['dropwith'] . '% / ' . $s['dropwithout'] . '%',
                'url' => (new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'whatworks',
                    'x[pattern]' => $s['pattern']]))->out(false) . '#lcc-ww-courses'];
        }
        $hidden = array_map(fn($h) => get_string('report:whatworks:hiddenone', self::C, (object) [
            'pattern' => self::label($h['pattern'], 'missing'), 'courses' => $h['courses']]), $f->stats['hidden']);
        // Courses missing at least one of the strongest patterns, or the one chosen with Courses, lowest completion first.
        $chosen = (string) self::extra($filters, 'pattern');
        $wanted = in_array($chosen, patterns::PATTERNS, true) ? [$chosen] : array_column($f->strongest, 'pattern');
        $missing = [];
        foreach ($f->courses as $c) {
            $lacks = array_values(array_diff($wanted, $c->flags));
            if ($lacks) {
                $missing[] = [$c, $lacks];
            }
        }
        usort($missing, fn($a, $b) => (float) $a[0]->completion <=> (float) $b[0]->completion);
        $names = $DB->get_records_menu('course_categories', null, '', 'id, name');
        $list = [];
        foreach (array_slice($missing, 0, self::MISSING_ROWS) as [$c, $lacks]) {
            $text = implode(', ', array_map(fn($p) => self::label($p, 'missing'), $lacks));
            $list[] = ['name' => format_string($c->fullname), 'category' => format_string($names[$c->category] ?? ''),
                'missing' => \core_text::strtoupper(\core_text::substr($text, 0, 1)) . \core_text::substr($text, 1),
                'completion' => (int) round((float) $c->completion) . '%',
                'url' => (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $c->courseid]))->out(false)];
        }
        return ['local_chronifycompliance/whatworks_panel', [
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'hidden' => $hidden ? get_string('report:whatworks:hidden', self::C, implode(', ', $hidden)) : '',
            'courses' => $list,
            'hascourses' => (bool) $list,
            'showing' => $list ? get_string('report:whatworks:showing', self::C, (object) ['shown' => count($list),
                'count' => count($missing)]) : '',
            'note' => get_string('report:whatworks:note', self::C),
        ]];
    }

    /**
     * One row per course compared (for downloads).
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $title = fn(string $name) => new \lang_string('report:whatworks:col:' . $name, self::C);
        return [
            'table' => patterns::TABLE,
            'joins' => ['JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => '{alias}.pass = :pass AND {alias}.learners >= :min',
            'params' => ['pass' => $this->pass(), 'min' => works::MIN_LEARNERS],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'completion', 'title' => $title('completion'), 'type' => self::INT, 'field' => '{alias}.completion',
                    'format' => fn($v) => (int) round((float) $v) . '%'],
                ['name' => 'dropoff', 'title' => $title('dropoff'), 'type' => self::INT, 'field' => '{alias}.dropoff',
                    'format' => fn($v) => (int) round((float) $v) . '%'],
                ['name' => 'patterns', 'title' => $title('patterns'), 'type' => self::TEXT, 'field' => '{alias}.flags',
                    'sortable' => false, 'format' => fn($v) => implode(', ', array_map(
                        fn($p) => self::label($p),
                        array_filter(explode(',', (string) $v))
                    ))],
            ],
            'sort' => ['completion', SORT_ASC],
        ];
    }

    /**
     * Administrators and program managers, each cut to what they cover.
     *
     * @return array
     */
    public function get_roles(): array {
        return [\local_chronifycompliance\local\scope::COURSES];
    }
}
