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

use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\plugins\upgrade;

/**
 * The two Overview panels of Stage T: Upgrade readiness (to the newest known version) and Plugins.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugins_overview {
    /**
     * Context of the template local_chronifycompliance/plugins_overview.
     *
     * @param \renderer_base $output
     * @param array|null $server See upgrade::server(), for tests.
     * @return array
     */
    public static function export(\renderer_base $output, ?array $server = null): array {
        return ['upgrade' => self::export_upgrade($output, $server), 'plugins' => self::export_plugins()];
    }

    /**
     * The Upgrade readiness panel, or null on a site that runs the newest known version.
     *
     * @param \renderer_base $output
     * @param array|null $server
     * @return array|null
     */
    private static function export_upgrade(\renderer_base $output, ?array $server): ?array {
        $component = 'local_chronifycompliance';
        $targets = upgrade::targets();
        if (!$targets) {
            return null;
        }
        $target = max($targets);
        $view = new upgrade_view($target, 'look', $server);
        $plan = $view->plan();
        $data = $view->export_for_template($output);
        $t = installed::branch_name($target);
        $steps = count($plan->steps);
        $first = $data['steps'][0] ?? null;
        return [
            'meta' => get_string('upgrade:ov:to', $component, $t),
            'url' => upgrade_view::url()->out(false),
            'tiles' => [
                ['label' => get_string('upgrade:ov:steps', $component), 'value' => (string) $steps,
                    'note' => get_string($plan->blocking ? 'upgrade:ov:notready' : 'upgrade:ov:ready', $component),
                    'tone' => $plan->blocking ? 'crit' : 'good'],
                ['label' => get_string('upgrade:ov:pluginsready', $component), 'value' => (string) $plan->ready,
                    'of' => get_string('upgrade:tile:of', $component, $plan->total), 'note' => '', 'tone' => ''],
                ['label' => get_string('upgrade:ov:norelease', $component, $t),
                    'value' => (string) count($plan->byverdict[upgrade::NORELEASE]),
                    'note' => count($plan->byverdict[upgrade::NORELEASE]) ? get_string('upgrade:ov:decide', $component) : '',
                    'tone' => 'warn'],
            ],
            'item' => $first ? ['level' => 'warning', 'label' => get_string('upgrade:ov:next', $component),
                'title' => $first['title'], 'detail' => $first['text']] : null,
            'checked' => get_string('upgrade:ov:checked', $component, plugins_view::update_check_time()),
        ];
    }

    /**
     * The Plugins panel.
     *
     * @return array
     */
    private static function export_plugins(): array {
        $component = 'local_chronifycompliance';
        $rows = plugins_view::rows();
        $security = array_values(array_filter($rows, fn($r) => $r->risk === 'security'));
        $look = count(array_filter($rows, fn($r) => $r->risk !== ''));
        $updates = count(array_filter($rows, fn($r) => (bool) $r->newer));
        $replaced = array_values(array_map(fn($r) => $r->name, array_filter($rows, fn($r) => $r->risk && $r->replacement)));
        $item = null;
        if ($security) {
            $item = ['level' => 'critical', 'label' => get_string('severity:critical', $component),
                'title' => get_string('plugins:ov:security', $component, $security[0]->name),
                'detail' => get_string('plugins:ov:fixed', $component, $security[0]->fixed)];
        }
        return [
            'meta' => get_string('plugins:ov:count', $component, count($rows)),
            'url' => plugins_view::url()->out(false),
            'tiles' => [
                ['label' => get_string('plugins:ov:tile:security', $component), 'value' => (string) count($security),
                    'note' => $security ? get_string('severity:critical', $component) : '', 'tone' => 'crit'],
                ['label' => get_string('plugins:ov:tile:look', $component), 'value' => (string) $look, 'note' => '', 'tone' => ''],
                ['label' => get_string('plugins:ov:tile:updates', $component), 'value' => (string) $updates, 'note' => '',
                    'tone' => ''],
            ],
            'item' => $item,
            'replacements' => $replaced ? get_string(
                count($replaced) === 1 ? 'plugins:ov:replace:one' : 'plugins:ov:replace',
                $component,
                implode(', ', $replaced)
            ) : '',
        ];
    }
}
