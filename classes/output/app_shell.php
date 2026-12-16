<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_chronifycompliance\output;

use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\sections;
use local_chronifycompliance\score\health_score;
use renderer_base;

/**
 * The plugin's own space: side menu with counts and the frame the page content sits in.
 *
 * Render the opening part before the page content and close it with {@see self::close()}.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class app_shell implements \core\output\named_templatable, \renderable {
    /**
     * Constructor.
     *
     * @param string $active Key of the current page in {@see workspace_nav::PAGES}.
     * @param string|null $tab Current page inside a section, see {@see sections::get_tabs()}.
     */
    public function __construct(
        /** @var string Key of the current page. */
        private string $active,
        /** @var string|null Current page inside a section. */
        private ?string $tab = null
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/app_shell';
    }

    /**
     * Closing markup of the frame.
     *
     * @return string
     */
    public static function close(): string {
        return \html_writer::end_div() . \html_writer::end_div();
    }

    /**
     * Counts shown beside the menu items: open critical problems of the packs each section counts.
     *
     * @return int[] Keyed by page key.
     */
    public static function get_counts(): array {
        $score = health_score::site();
        $packs = (array) ($score->packs ?? []);
        $critical = fn(string $pack) => isset($packs[$pack]) ? (int) $packs[$pack]->critical : 0;
        $counts = [];
        foreach (sections::PACKS as $section => $sectionpacks) {
            $counts[$section] = array_sum(array_map($critical, $sectionpacks));
        }
        return $counts;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $limited = \local_chronifycompliance\local\scope::for_user()->limited();
        // Counts are the whole site's: a limited view shows none.
        $counts = $limited ? [] : self::get_counts();
        $items = [];
        if (!$limited) {
            $counts['notifications'] = \local_chronifycompliance\notify\dashboard::look_count();
        }
        // My plan counts the person's own open tasks, in every view.
        $counts['plan'] = \local_chronifycompliance\plan\tasks::open_count((int) $GLOBALS['USER']->id);
        foreach (workspace_nav::get_pages() as $key => $url) {
            $count = $counts[$key] ?? 0;
            $active = $key === $this->active;
            $subs = $active && sections::is_section($key)
                ? section_tabs::get_items($key, $this->tab ?? 'dashboard') : [];
            if ($active && $key === 'reports') {
                $subs = self::report_items($this->tab ?? 'overview');
            }
            if ($active && $key === 'data') {
                $subs = self::data_items($this->tab ?? 'datasets');
            }
            $items[] = [
                'key' => $key,
                'label' => get_string('nav:' . $key, $component),
                'url' => $url->out(false),
                'active' => $active && !$subs,
                'open' => (bool) $subs,
                'subs' => $subs,
                'mark' => $key === 'chat',
                'count' => $count ?: null,
                'countlabel' => $count ? get_string(
                    $key === 'notifications' ? 'nav:look' : ($key === 'plan' ? 'nav:open' : 'nav:critical'),
                    $component,
                    $count
                ) : null,
                'plain' => $key === 'plan',
            ];
        }
        $lastdata = (int) $DB->get_field_sql('SELECT MAX(timefinished) FROM {' . refresher::TABLE . '}');
        $canrefresh = has_capability('local/chronifycompliance:runscan', \context_system::instance());
        return [
            'items' => $items,
            'version' => \core_plugin_manager::instance()->get_plugin_info($component)->release ?? null,
            'data' => $lastdata ? data_age::format_time($lastdata) : null,
            'nextrefresh' => userdate(data_view::get_next_refresh(), get_string('strftimetime', 'langconfig')),
            'refreshurl' => $canrefresh ? (new \moodle_url('/local/chronifycompliance/data.php'))->out(false) : null,
        ];
    }

    /**
     * Under Data processing in the side menu, for people who manage AI: the datasets, Connect AI and What was sent.
     *
     * @param string $tab The open one: datasets, connectai or ailog.
     * @return array Empty for people who do not manage AI: Data processing then has no sub-items.
     */
    public static function data_items(string $tab): array {
        $context = \context_system::instance();
        $pages = [];
        if (has_capability('local/chronifycompliance:manageai', $context)) {
            $pages = [
                'datasets' => new \moodle_url('/local/chronifycompliance/data.php'),
                'connectai' => new \moodle_url('/local/chronifycompliance/ai.php', ['tab' => 'connect']),
                'ailog' => new \moodle_url('/local/chronifycompliance/ai.php', ['tab' => 'log']),
            ];
        }
        if (has_capability(\local_chronifycompliance\local\features::CAPABILITY, $context)) {
            $pages = ($pages ?: ['datasets' => new \moodle_url('/local/chronifycompliance/data.php')])
                + ['features' => new \moodle_url('/local/chronifycompliance/features.php')];
        }
        $items = [];
        foreach ($pages as $key => $url) {
            $items[] = ['key' => $key, 'label' => get_string('nav:data:' . $key, 'local_chronifycompliance'),
                'url' => $url->out(false), 'active' => $key === $tab];
        }
        return $items;
    }

    /**
     * Under Reports in the side menu: the reports Overview and Dashboards.
     *
     * @param string $tab The open one: overview or dashboards.
     * @return array
     */
    public static function report_items(string $tab): array {
        $pages = [
            'overview' => new \moodle_url('/local/chronifycompliance/reports.php'),
            'dashboards' => new \moodle_url('/local/chronifycompliance/dashboards.php'),
        ];
        if (!\local_chronifycompliance\local\features::on('dashboards')) {
            unset($pages['dashboards']);
        }
        $items = [];
        foreach ($pages as $key => $url) {
            $items[] = ['key' => $key, 'label' => get_string('nav:reports:' . $key, 'local_chronifycompliance'),
                'url' => $url->out(false), 'active' => $key === $tab];
        }
        return $items;
    }
}
