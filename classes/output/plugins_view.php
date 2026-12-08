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

namespace local_chronifycompliance\output;

use local_chronifycompliance\local\sections;
use local_chronifycompliance\plugins\advisories;
use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\plugins\replacements;
use renderer_base;

/**
 * Plugins, a tab of Security and Compliance: every add-on plugin with its known security problems, whether it declares
 * this Moodle version and the next, the newest release Moodle's update check knows, and supported replacements.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugins_view implements \core\output\named_templatable, \renderable {
    /** @var string[] Filters, in display order. */
    public const FILTERS = ['', 'look', 'security', 'abandoned', 'unsupported', 'updates', 'undeclared'];
    /** @var string[] Risks: what a row can show, most serious first. */
    public const RISKS = ['security', 'abandoned', 'unsupported'];

    /**
     * Constructor.
     *
     * @param string $filter One of FILTERS.
     */
    public function __construct(
        /** @var string Active filter. */
        private string $filter = ''
    ) {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : '';
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/plugins_view';
    }

    /**
     * Page address.
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function url(array $params = []): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/security.php', ['tab' => 'plugins'] + $params);
    }

    /**
     * Every add-on plugin with what we know of it.
     *
     * @return \stdClass[] Each a record from installed::describe() with advisories, fixed, abandoned, unsupported,
     *                     undeclared, next (declares the next version), risk (first of RISKS or ''), replacement.
     */
    public static function rows(): array {
        $branch = installed::current_branch();
        $next = installed::next_branch($branch);
        $rows = [];
        foreach (installed::addons() as $plugin) {
            $row = clone $plugin;
            $row->advisories = array_filter(advisories::affecting($plugin), fn($a) => empty($a['unknown']));
            $row->fixed = advisories::fixed_in($row->advisories);
            $row->abandoned = $plugin->component !== 'local_chronifycompliance' && installed::abandoned($plugin);
            $row->declares = installed::declares($plugin, $branch);
            $row->declaresnext = $next ? installed::declares($plugin, $next) : null;
            $row->unsupported = $row->declares === false;
            $row->undeclared = $row->declares === null;
            $row->risk = $row->advisories ? 'security' : ($row->abandoned ? 'abandoned' : ($row->unsupported ? 'unsupported' : ''));
            $row->replacement = replacements::for($plugin->component);
            $rows[$plugin->component] = $row;
        }
        $rank = fn($r) => $r->risk === '' ? count(self::RISKS) : (int) array_search($r->risk, self::RISKS, true);
        uasort($rows, fn($a, $b) => $rank($a) <=> $rank($b) ?: strcasecmp($a->name, $b->name));
        return $rows;
    }

    /**
     * Whether a row belongs to a filter.
     *
     * @param \stdClass $row
     * @param string $filter
     * @return bool
     */
    public static function matches(\stdClass $row, string $filter): bool {
        return match ($filter) {
            'look' => $row->risk !== '',
            'security' => $row->risk === 'security',
            'abandoned' => (bool) $row->abandoned,
            'unsupported' => (bool) $row->unsupported,
            'updates' => (bool) $row->newer,
            'undeclared' => (bool) $row->undeclared,
            default => true,
        };
    }

    /**
     * Template context.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_chronifycompliance';
        $rows = self::rows();
        $branch = installed::current_branch();
        $next = installed::next_branch($branch);
        $count = fn(string $filter) => count(array_filter($rows, fn($r) => self::matches($r, $filter)));
        $look = $count('look');
        $filters = [];
        foreach (self::FILTERS as $filter) {
            $n = $count($filter);
            if ($filter !== '' && !$n && $filter !== $this->filter) {
                continue;
            }
            $label = get_string('plugins:filter:' . ($filter ?: 'all'), $component, ['count' => $n,
                'moodle' => installed::branch_name($branch)]);
            $filters[] = ['label' => $label, 'url' => self::url($filter ? ['filter' => $filter] : [])->out(false),
                'active' => $filter === $this->filter];
        }
        $shown = array_filter($rows, fn($r) => self::matches($r, $this->filter));
        $replacements = [];
        foreach ($rows as $row) {
            if ($row->replacement) {
                $replacements[] = [
                    'anchor' => 'lcc-replace-' . $row->component,
                    'old' => $row->name,
                    'component' => $row->component,
                    'new' => $row->replacement->name,
                    'carries' => $row->replacement->carries,
                    'misses' => $row->replacement->misses,
                    'helpurl' => (new \moodle_url('/local/chronifycompliance/help.php', null, 'plugins'))->out(false),
                ];
            }
        }
        $total = count($rows);
        return [
            'kicker' => get_string('nav:security', $component),
            'heading' => $look ? get_string($look === 1 ? 'plugins:title:one' : 'plugins:title', $component, $look)
                : get_string('plugins:title:none', $component),
            'note' => get_string('plugins:note', $component),
            'tabs' => (new section_tabs(sections::SECURITY, 'plugins'))->export_for_template($output),
            'downloadurl' => self::url(['download' => 'csv'])->out(false),
            'tiles' => [
                ['label' => get_string('plugins:tile:security', $component), 'value' => $count('security'),
                    'sub' => get_string('severity:critical', $component), 'kind' => 'red'],
                ['label' => get_string('plugins:tile:abandoned', $component), 'value' => $count('abandoned'),
                    'sub' => get_string('severity:warning', $component), 'kind' => 'amber'],
                ['label' => get_string('plugins:tile:unsupported', $component, installed::branch_name($branch)),
                    'value' => $count('unsupported'), 'sub' => get_string('severity:warning', $component), 'kind' => 'amber'],
                ['label' => get_string('plugins:tile:all', $component), 'value' => $total,
                    'sub' => get_string('plugins:tile:fine', $component, $total - $look), 'kind' => 'green'],
            ],
            'filters' => $filters,
            'moodle' => installed::branch_name($branch),
            'next' => $next ? installed::branch_name($next) : '',
            'hasnext' => (bool) $next,
            'rows' => array_values(array_map(fn($r) => $this->export_row($r), $shown)),
            'hasrows' => (bool) $shown,
            'tablenote' => get_string('plugins:tablenote', $component, ['shown' => count($shown), 'total' => $total,
                'checked' => self::update_check_time()]),
            'replacements' => $replacements,
            'hasreplacements' => (bool) $replacements,
            'footnote' => get_string('plugins:footnote', $component),
        ];
    }

    /**
     * When Moodle's update check last ran, as words.
     *
     * @return string
     */
    public static function update_check_time(): string {
        $last = (int) \core\update\checker::instance()->get_last_timefetched();
        if (!$last) {
            return get_string('plugins:checked:never', 'local_chronifycompliance');
        }
        return get_string('plugins:checked', 'local_chronifycompliance', userdate($last, get_string(
            'strftimedatetimeshort',
            'langconfig'
        )));
    }

    /**
     * One row of the table.
     *
     * @param \stdClass $row
     * @return array
     */
    private function export_row(\stdClass $row): array {
        $component = 'local_chronifycompliance';
        $date = fn(?int $time) => $time ? userdate($time, get_string('strftimedate', 'langconfig')) : '';
        $declares = fn(?bool $value) => match ($value) {
            true => ['kind' => 'green', 'text' => get_string('yes')],
            false => ['kind' => 'red', 'text' => get_string('no')],
            default => ['kind' => '', 'text' => get_string('plugins:notdeclared', $component)],
        };
        $risk = null;
        if ($row->risk === 'security') {
            $risk = ['badge' => get_string('severity:critical', $component), 'kind' => 'red',
                'detail' => get_string('plugins:risk:security', $component, $row->fixed)];
        } else if ($row->risk === 'abandoned') {
            $risk = ['badge' => get_string('severity:warning', $component), 'kind' => 'amber',
                'detail' => get_string('plugins:risk:abandoned', $component, installed::ABANDONED_YEARS)];
        } else if ($row->risk === 'unsupported') {
            $risk = ['badge' => get_string('severity:warning', $component), 'kind' => 'amber',
                'detail' => get_string('plugins:risk:unsupported', $component, [
                    'from' => installed::branch_name($row->supported[0]), 'to' => installed::branch_name($row->supported[1])])];
        }
        $state = '';
        if (!$risk) {
            $state = $row->newer ? get_string('plugins:state:update', $component)
                : ($row->undeclared ? get_string('plugins:notdeclared', $component) : get_string('plugins:state:fine', $component));
        }
        $action = null;
        if ($row->risk === 'security' || $row->newer) {
            $action = ['text' => get_string('plugins:action:update', $component),
                'url' => (new \moodle_url('/admin/plugins.php', ['updatesonly' => 1, 'contribonly' => 1]))->out(false)];
        } else if ($row->replacement && $row->risk) {
            $action = ['text' => get_string('plugins:action:replace', $component), 'url' => '#lcc-replace-' . $row->component];
        }
        $installed = trim($row->release . ($row->released ? ' · ' . $date($row->released) : ''));
        return [
            'name' => $row->name,
            'component' => $row->component,
            'type' => self::type_name($row->type),
            'installed' => $installed !== '' ? $installed : (string) $row->version,
            'newest' => $row->newer
                ? trim($row->newer->release . ($row->newer->released ? ' · ' . $date($row->newer->released) : '')) : '',
            'nonewer' => !$row->newer,
            'declares' => $declares($row->declares),
            'declaresnext' => $declares($row->declaresnext),
            'risk' => $risk,
            'state' => $state,
            'statefine' => $state === get_string('plugins:state:fine', $component),
            'action' => $action,
        ];
    }

    /**
     * The name of a plugin type, as Moodle shows it.
     *
     * @param string $type
     * @return string
     */
    public static function type_name(string $type): string {
        $sm = get_string_manager();
        return $sm->string_exists('type_' . $type, 'core_plugin') ? get_string('type_' . $type, 'core_plugin') : $type;
    }

    /**
     * Rows of the CSV download.
     *
     * @return array[] Header first.
     */
    public static function csv(): array {
        $component = 'local_chronifycompliance';
        $branch = installed::current_branch();
        $next = installed::next_branch($branch);
        $lines = [[get_string('plugins:csv:name', $component), get_string('plugins:csv:component', $component),
            get_string('plugins:csv:type', $component), get_string('plugins:csv:release', $component),
            get_string('plugins:csv:version', $component), get_string('plugins:csv:released', $component),
            get_string('plugins:csv:newest', $component),
            get_string('plugins:csv:declares', $component, installed::branch_name($branch)),
            get_string('plugins:csv:declares', $component, $next ? installed::branch_name($next) : '-'),
            get_string('plugins:csv:risk', $component), get_string('plugins:csv:replacement', $component)]];
        $yesno = fn(?bool $v) => $v === null ? get_string('plugins:notdeclared', $component) : ($v ? get_string('yes')
            : get_string('no'));
        foreach (self::rows() as $row) {
            $lines[] = [$row->name, $row->component, self::type_name($row->type), $row->release, $row->version,
                $row->released ? date('Y-m-d', $row->released) : '', $row->newer->release ?? '', $yesno($row->declares),
                $yesno($row->declaresnext), $row->risk ? get_string('plugins:csv:risk:' . $row->risk, $component) : '',
                $row->replacement->name ?? ''];
        }
        return $lines;
    }
}
