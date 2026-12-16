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

use local_chronifycompliance\fixhelp\expert;
use local_chronifycompliance\local\sections;
use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\plugins\upgrade;
use renderer_base;

/**
 * Upgrade readiness, a tab of Security and Compliance: one answer for a target version, the plan in order, the add-on
 * plugins that need a look and the server items, with Download plan and Ask an expert.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upgrade_view implements \core\output\named_templatable, \renderable {
    /** @var string[] Plugin filters, in display order. */
    public const FILTERS = ['', upgrade::UPDATE, upgrade::NORELEASE, upgrade::UNDECLARED, upgrade::WAITING, 'look',
        upgrade::READY];
    /** @var int Ready plugins listed under the ones that need a look. */
    public const READY_SHOWN = 1;

    /** @var int Target branch. */
    private int $target;

    /**
     * Constructor.
     *
     * @param int $target A branch from upgrade::targets(), or 0 for the newest.
     * @param string $filter One of FILTERS.
     * @param array|null $server See upgrade::server(), for tests.
     */
    public function __construct(
        int $target = 0,
        /** @var string Active plugin filter. */
        private string $filter = 'look',
        /** @var array|null Server values for tests. */
        private ?array $server = null
    ) {
        $targets = upgrade::targets();
        $this->target = in_array($target, $targets, true) ? $target : ($targets ? max($targets) : 0);
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'look';
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/upgrade_view';
    }

    /**
     * Page address.
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function url(array $params = []): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/security.php', ['tab' => 'upgrade'] + $params);
    }

    /**
     * The plan for the chosen target, or null when this site runs the newest known version.
     *
     * @return \stdClass|null
     */
    public function plan(): ?\stdClass {
        return $this->target ? upgrade::plan($this->target, $this->server) : null;
    }

    /**
     * Template context.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $CFG;
        $component = 'local_chronifycompliance';
        $data = [
            'kicker' => get_string('nav:security', $component),
            'tabs' => (new section_tabs(sections::SECURITY, 'upgrade'))->export_for_template($output),
        ];
        $plan = $this->plan();
        if (!$plan) {
            return $data + [
                'heading' => get_string('upgrade:title:newest', $component, installed::branch_name(installed::current_branch())),
                'note' => get_string('upgrade:note', $component),
                'newest' => true,
                'footnote' => get_string('upgrade:footnote', $component, plugins_view::update_check_time()),
            ];
        }
        $t = installed::branch_name($this->target);
        $steps = count($plan->steps);
        $heading = !$steps ? get_string('upgrade:title:ready', $component, $t)
            : get_string(
                $plan->blocking ? 'upgrade:title:notready' : 'upgrade:title:after',
                $component,
                ['moodle' => $t, 'count' => $steps]
            );
        $targets = [];
        $next = installed::next_branch(installed::current_branch());
        foreach (upgrade::targets() as $branch) {
            $key = $branch === $next ? 'upgrade:target:next' : 'upgrade:target:latest';
            $targets[] = ['label' => get_string($key, $component, installed::branch_name($branch)),
                'url' => self::url(['target' => $branch])->out(false), 'active' => $branch === $this->target];
        }
        $count = fn(string $verdict) => count($plan->byverdict[$verdict]);
        $server = array_values(array_filter($plan->server, fn($i) => !$i['ok']));
        // When something blocks the upgrade, one line offers to walk through it.
        $data['offerline'] = $plan->blocking ? \local_chronifycompliance\review\offer::line('upgrade') : null;
        return $data + [
            'heading' => $heading,
            'note' => get_string('upgrade:note', $component),
            'from' => get_string('upgrade:from', $component, $this->release_name()),
            'targets' => $targets,
            'checkurl' => self::url(['target' => $this->target])->out(false),
            'csvurl' => self::url(['target' => $this->target, 'download' => 'csv'])->out(false),
            'pdfurl' => self::url(['target' => $this->target, 'download' => 'pdf'])->out(false),
            'tiles' => [
                ['label' => get_string('upgrade:tile:ready', $component), 'value' => $plan->ready,
                    'of' => get_string('upgrade:tile:of', $component, $plan->total),
                    'sub' => get_string('upgrade:tile:readysub', $component, $t), 'kind' => 'green'],
                ['label' => get_string('upgrade:tile:update', $component), 'value' => $count(upgrade::UPDATE), 'of' => '',
                    'sub' => get_string('upgrade:tile:updatesub', $component), 'kind' => 'amber'],
                ['label' => get_string('upgrade:tile:norelease', $component, $t), 'value' => $count(upgrade::NORELEASE),
                    'of' => '', 'sub' => get_string('upgrade:tile:noreleasesub', $component), 'kind' => 'red'],
                ['label' => get_string('upgrade:tile:server', $component), 'value' => count($server), 'of' => '',
                    'sub' => $server ? get_string('upgrade:tile:serversub', $component) : get_string(
                        'upgrade:tile:serverok',
                        $component
                    ), 'kind' => $server ? 'red' : 'green'],
            ],
            'stepscount' => get_string('upgrade:steps:count', $component, $steps),
            'steps' => array_map(fn($s, $i) => $this->export_step($s, $i + 1), $plan->steps, array_keys($plan->steps)),
            'hassteps' => (bool) $steps,
            'expertname' => expert::name(expert::TEAM_CHRONIFY),
            'experturl' => $this->expert_mailto($plan),
            'filters' => $this->export_filters($plan),
            'moodle' => $t,
            'rows' => $this->export_rows($plan),
            'tablenote' => $this->table_note($plan),
            'pluginsurl' => plugins_view::url()->out(false),
            'serverrows' => array_map(fn($i) => $this->export_server($i), $plan->server),
            'hasserver' => (bool) $plan->server,
            'themerow' => $plan->theme ? $this->export_theme($plan->theme) : null,
            'folderrow' => upgrade::moves_folder($this->target) ? [
                'item' => get_string('upgrade:server:folder', $component),
                'now' => get_string('upgrade:server:folder:now', $component),
                'needs' => get_string('upgrade:server:folder:needs', $component),
                'badge' => get_string('upgrade:verdict:move', $component), 'kind' => 'amber'] : null,
            'footnote' => get_string('upgrade:footnote', $component, plugins_view::update_check_time()),
            'total' => $plan->total,
            'currentname' => $CFG->release ?? '',
        ];
    }

    /**
     * This site's Moodle release, short: 4.5.8.
     *
     * @return string
     */
    private function release_name(): string {
        global $CFG;
        return preg_match('/^\d+\.\d+(\.\d+)?/', (string) $CFG->release, $m) ? $m[0] : (string) $CFG->release;
    }

    /**
     * One step of the plan.
     *
     * @param array $step
     * @param int $number
     * @return array
     */
    private function export_step(array $step, int $number): array {
        $component = 'local_chronifycompliance';
        $t = installed::branch_name($this->target);
        $names = $this->names($step['names']);
        $a = ['moodle' => $t, 'count' => $step['count'], 'names' => $names, 'name' => $step['names'][0] ?? ''];
        $key = $step['key'];
        $badge = 'upgrade:badge:before';
        $kind = 'amber';
        $url = plugins_view::url()->out(false);
        if (str_starts_with($key, 'server:')) {
            $item = $step['item'];
            $a += ['now' => $item['now'], 'needs' => $item['needs'], 'db' => get_string('upgrade:db:' . $item['key'], $component)];
            $title = get_string('upgrade:step:' . $item['key'], $component, $a);
            $text = get_string('upgrade:step:' . $item['key'] . ':text', $component, $a);
            $badge = 'upgrade:badge:server';
            $kind = 'gray';
            $url = (new \moodle_url('/admin/environment.php'))->out(false);
        } else {
            $one = $step['count'] === 1 && $key !== 'folder' ? ':one' : '';
            $title = get_string('upgrade:step:' . $key . $one, $component, $a);
            $text = get_string('upgrade:step:' . $key . ':text' . $one, $component, $a);
            if ($key === upgrade::NORELEASE) {
                $replace = array_filter(array_map(fn($r) => $r->replacement ? get_string(
                    'upgrade:step:replace',
                    $component,
                    ['name' => $r->name, 'with' => $r->replacement->name]
                ) : null, $step['rows']));
                $text .= $replace ? ' ' . implode(' ', $replace) : '';
                $badge = 'upgrade:badge:decide';
                $kind = 'red';
            } else if ($key === upgrade::UNDECLARED) {
                $badge = 'upgrade:badge:maker';
                $kind = 'gray';
            } else if ($key === upgrade::WAITING) {
                $url = (new \moodle_url('/admin/index.php'))->out(false);
            } else if ($key === 'folder') {
                $badge = 'upgrade:badge:during';
                $kind = 'gray';
                $url = (new \moodle_url('/local/chronifycompliance/help.php', null, 'upgrade'))->out(false);
            }
        }
        return [
            'number' => $number,
            'title' => $title,
            'text' => $text,
            'badge' => get_string($badge, $component),
            'kind' => $kind,
            'link' => get_string('upgrade:step:link:' . (str_starts_with($key, 'server:') ? 'server' : $key), $component, $a),
            'url' => $url,
        ];
    }

    /**
     * Up to three names and how many more.
     *
     * @param string[] $names
     * @return string
     */
    private function names(array $names): string {
        if (count($names) <= 3) {
            $last = array_pop($names);
            return $names ? get_string('and', 'local_chronifycompliance', ['one' => implode(', ', $names), 'two' => $last])
                : (string) $last;
        }
        return get_string('upgrade:names:more', 'local_chronifycompliance', ['names' => implode(', ', array_slice($names, 0, 3)),
            'count' => count($names) - 3]);
    }

    /**
     * Filters over the plugin table.
     *
     * @param \stdClass $plan
     * @return array[]
     */
    private function export_filters(\stdClass $plan): array {
        $component = 'local_chronifycompliance';
        $t = installed::branch_name($this->target);
        $filters = [];
        foreach (self::FILTERS as $filter) {
            $n = $this->count($plan, $filter);
            if ($filter !== '' && $filter !== 'look' && !$n) {
                continue;
            }
            $filters[] = ['label' => get_string('upgrade:filter:' . ($filter ?: 'all'), $component, ['count' => $n,
                'moodle' => $t]), 'url' => self::url(['target' => $this->target, 'filter' => $filter ?: 'all'])->out(false),
                'active' => $filter === $this->filter];
        }
        return $filters;
    }

    /**
     * How many plugins a filter shows.
     *
     * @param \stdClass $plan
     * @param string $filter
     * @return int
     */
    private function count(\stdClass $plan, string $filter): int {
        if ($filter === '') {
            return $plan->total;
        }
        if ($filter === 'look') {
            return $plan->total - $plan->ready;
        }
        return count($plan->byverdict[$filter]);
    }

    /**
     * Rows of the plugin table: the ones the filter shows, and under "needs a look" the first ready ones too.
     *
     * @param \stdClass $plan
     * @return array[]
     */
    private function export_rows(\stdClass $plan): array {
        $rows = [];
        $ready = 0;
        foreach ($plan->plugins as $plugin) {
            $look = $plugin->verdict !== upgrade::READY;
            $show = match ($this->filter) {
                '' => true,
                'look' => $look || $ready++ < self::READY_SHOWN,
                default => $plugin->verdict === $this->filter,
            };
            if ($show) {
                $rows[] = $this->export_plugin($plugin);
            }
        }
        return $rows;
    }

    /**
     * The note under the plugin table.
     *
     * @param \stdClass $plan
     * @return string
     */
    private function table_note(\stdClass $plan): string {
        $component = 'local_chronifycompliance';
        $look = $plan->total - $plan->ready;
        if ($this->filter === 'look') {
            $shownready = min(self::READY_SHOWN, $plan->ready);
            return get_string('upgrade:tablenote:look', $component, ['look' => $look, 'ready' => $shownready,
                'more' => $plan->ready - $shownready, 'moodle' => installed::branch_name($this->target)]);
        }
        return get_string('upgrade:tablenote', $component, ['shown' => $this->count($plan, $this->filter),
            'total' => $plan->total]);
    }

    /**
     * One plugin row.
     *
     * @param \stdClass $plugin
     * @return array
     */
    private function export_plugin(\stdClass $plugin): array {
        $component = 'local_chronifycompliance';
        $date = fn(?int $time) => $time ? userdate($time, get_string('strftimedate', 'langconfig')) : '';
        $kind = match ($plugin->verdict) {
            upgrade::READY => 'green',
            upgrade::UPDATE, upgrade::WAITING => 'amber',
            upgrade::NORELEASE => 'red',
            default => 'gray',
        };
        $extra = '';
        $extralink = null;
        if ($plugin->advisories) {
            $extra = get_string('upgrade:alsofixes', $component);
        } else if ($plugin->verdict === upgrade::NORELEASE && $plugin->replacement) {
            $extralink = ['text' => get_string('upgrade:replacewith', $component, $plugin->replacement->name),
                'url' => plugins_view::url()->out(false) . '#lcc-replace-' . $plugin->component];
        }
        return [
            'name' => $plugin->name,
            'component' => $plugin->component,
            'installed' => $date($plugin->released) ?: (string) $plugin->version,
            'newest' => $plugin->newer ? ($date($plugin->newer->released) ?: $plugin->newer->release) : '',
            'nonewer' => !$plugin->newer,
            'declares' => $plugin->supported ? get_string('upgrade:declares', $component, [
                'from' => installed::branch_name($plugin->supported[0]), 'to' => installed::branch_name($plugin->supported[1])])
                : get_string('plugins:notdeclared', $component),
            'badge' => get_string('upgrade:verdict:' . $plugin->verdict, $component, installed::branch_name($this->target)),
            'kind' => $kind,
            'extra' => $extra,
            'extralink' => $extralink,
            'look' => $plugin->verdict !== upgrade::READY,
            'detailsurl' => plugins_view::url()->out(false),
        ];
    }

    /**
     * One server row.
     *
     * @param array $item
     * @return array
     */
    private function export_server(array $item): array {
        $component = 'local_chronifycompliance';
        $value = fn(string $v) => in_array($v, ['on', 'off'], true) ? get_string('upgrade:server:' . $v, $component) : $v;
        $needs = $item['key'] === 'sodium' ? get_string('upgrade:server:on', $component)
            : get_string('upgrade:server:orlater', $component, $item['needs']);
        return [
            'item' => get_string('upgrade:db:' . $item['key'], $component),
            'now' => $value($item['now']) ?: get_string('upgrade:server:unknown', $component),
            'needs' => $needs,
            'badge' => get_string($item['ok'] ? 'upgrade:verdict:ready' : 'upgrade:verdict:raise', $component),
            'kind' => $item['ok'] ? 'green' : 'red',
        ];
    }

    /**
     * The theme row.
     *
     * @param \stdClass $theme
     * @return array
     */
    private function export_theme(\stdClass $theme): array {
        $component = 'local_chronifycompliance';
        $row = $this->export_plugin($theme);
        return [
            'item' => get_string('upgrade:server:theme', $component),
            'now' => $theme->name . ($row['installed'] ? ', ' . $row['installed'] : ''),
            'needs' => get_string('upgrade:server:themeneeds', $component, installed::branch_name($this->target)),
            'badge' => $row['badge'],
            'kind' => $row['kind'],
        ];
    }

    /**
     * A message to ChronifyAI Experts with the plan, opened in the administrator's own mail app.
     *
     * @param \stdClass $plan
     * @return string
     */
    private function expert_mailto(\stdClass $plan): string {
        $component = 'local_chronifycompliance';
        $t = installed::branch_name($this->target);
        $lines = [get_string('upgrade:email:intro', $component, ['from' => $this->release_name(), 'to' => $t,
            'site' => format_string(get_site()->fullname)])];
        foreach ($plan->steps as $i => $step) {
            $lines[] = ($i + 1) . '. ' . $this->export_step($step, $i + 1)['title'];
        }
        $lines[] = expert::site_line();
        return 'mailto:' . expert::address(expert::TEAM_CHRONIFY) . '?subject='
            . rawurlencode(get_string('upgrade:email:subject', $component, $t)) . '&body=' . rawurlencode(implode("\n", $lines));
    }

    /**
     * Lines of the CSV download: the steps, then every plugin.
     *
     * @return array[]
     */
    public function csv(): array {
        global $PAGE;
        $component = 'local_chronifycompliance';
        $plan = $this->plan();
        if (!$plan) {
            return [[get_string('upgrade:title:newest', $component, installed::branch_name(installed::current_branch()))]];
        }
        $lines = [[get_string('upgrade:csv:step', $component), get_string('upgrade:csv:what', $component),
            get_string('upgrade:csv:detail', $component)]];
        foreach ($plan->steps as $i => $step) {
            $s = $this->export_step($step, $i + 1);
            $lines[] = [$s['number'], $s['title'], $s['text']];
        }
        $lines[] = [];
        $lines[] = [get_string('plugins:csv:name', $component), get_string('plugins:csv:component', $component),
            get_string('plugins:csv:release', $component), get_string('upgrade:csv:declares', $component),
            get_string('plugins:csv:newest', $component), get_string(
                'upgrade:csv:verdict',
                $component,
                installed::branch_name($this->target)
            )];
        foreach ($plan->plugins as $plugin) {
            $row = $this->export_plugin($plugin);
            $lines[] = [$plugin->name, $plugin->component, $plugin->release, $row['declares'], $plugin->newer->release ?? '',
                $row['badge']];
        }
        return $lines;
    }

    /**
     * The plan as a PDF for the server team.
     *
     * @return string PDF bytes.
     */
    public function pdf(): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $component = 'local_chronifycompliance';
        $lines = $this->csv();
        $pdf = new \pdf('P', 'mm', 'A4');
        $pdf->SetTitle(get_string('upgrade:pdf:title', $component));
        $pdf->SetCreator('Chronify.Compliance');
        $pdf->setPrintHeader(false);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->AddPage();
        $plan = $this->plan();
        $title = $plan ? get_string('upgrade:pdf:heading', $component, ['from' => $this->release_name(),
            'to' => installed::branch_name($this->target)]) : $lines[0][0];
        $html = '<h1 style="font-size:16pt">' . s($title) . '</h1><p>' . s(format_string(get_site()->fullname)) . ', '
            . s(userdate(time(), get_string('strftimedatetimeshort', 'langconfig'))) . '</p>';
        $html .= '<table cellpadding="4" border="1">';
        foreach ($lines as $line) {
            $html .= $line ? '<tr><td>' . implode('</td><td>', array_map('s', $line)) . '</td></tr>' : '</table><br><table '
                . 'cellpadding="4" border="1">';
        }
        $pdf->writeHTML($html . '</table>');
        return $pdf->Output('', 'S');
    }
}
