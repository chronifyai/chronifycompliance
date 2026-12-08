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
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugins_overview {
    /**
     * The Upgrade readiness and Plugins panels of the Overview.
     *
     * @param \renderer_base $output
     * @param array|null $server See upgrade::server(), for tests.
     * @return array With upgrade and plugins, each a panel (section_dashboard::panel()).
     */
    public static function export(\renderer_base $output, ?array $server = null): array {
        return ['upgrade' => self::export_upgrade($output, $server), 'plugins' => self::export_plugins()];
    }

    /**
     * The Upgrade readiness panel: steps before the newest release, plugins ready and plugins without a release for it.
     *
     * @param \renderer_base $output
     * @param array|null $server
     * @return array
     */
    private static function export_upgrade(\renderer_base $output, ?array $server): array {
        $component = 'local_chronifycompliance';
        $kicker = get_string('section:tab:upgrade', $component);
        $url = upgrade_view::url()->out(false);
        $link = get_string('upgrade:ov:open', $component);
        $checked = get_string('upgrade:ov:checked', $component, plugins_view::update_check_time());
        $targets = upgrade::targets();
        if (!$targets) {
            return section_dashboard::panel(
                'upgrade',
                get_string('overview:upgrade:title:newest', $component),
                $checked,
                [],
                $kicker,
                $url,
                $link
            );
        }
        $target = max($targets);
        $plan = (new upgrade_view($target, 'look', $server))->plan();
        $t = installed::branch_name($target);
        $steps = count($plan->steps);
        $norelease = count($plan->byverdict[upgrade::NORELEASE]);
        $rows = [
            ['label' => get_string('upgrade:ov:steps', $component), 'value' => (string) $steps, 'critical' => $plan->blocking],
            ['label' => get_string('upgrade:ov:pluginsready', $component),
                'value' => get_string('overview:security:controls:value', $component, ['met' => $plan->ready,
                    'total' => $plan->total])],
            ['label' => get_string('upgrade:ov:norelease', $component, $t), 'value' => (string) $norelease],
        ];
        $title = $plan->blocking
            ? get_string(
                $steps === 1 ? 'overview:upgrade:title:one' : 'overview:upgrade:title',
                $component,
                (object) ['steps' => $steps, 'version' => $t]
            )
            : get_string('overview:upgrade:title:ready', $component, $t);
        return section_dashboard::panel('upgrade', $title, $checked, $rows, $kicker, $url, $link);
    }

    /**
     * The Plugins panel: known security problems, plugins that need a look and updates available.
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
        if (count($security) === 1) {
            $title = get_string('plugins:ov:security', $component, $security[0]->name);
        } else if ($security) {
            $title = get_string('overview:plugins:title:security', $component, count($security));
        } else if ($look) {
            $title = get_string($look === 1 ? 'overview:plugins:title:one' : 'overview:plugins:title', $component, $look);
        } else {
            $title = get_string('overview:plugins:title:none', $component);
        }
        $note = get_string('overview:plugins:note', $component, count($rows));
        if ($replaced) {
            $note .= ' ' . get_string(
                count($replaced) === 1 ? 'plugins:ov:replace:one' : 'plugins:ov:replace',
                $component,
                implode(', ', $replaced)
            );
        }
        $panelrows = [
            ['label' => get_string('plugins:ov:tile:security', $component), 'value' => (string) count($security),
                'critical' => (bool) $security],
            ['label' => get_string('plugins:ov:tile:look', $component), 'value' => (string) $look],
            ['label' => get_string('plugins:ov:tile:updates', $component), 'value' => (string) $updates],
        ];
        return section_dashboard::panel(
            'plugins',
            $title,
            $note,
            $panelrows,
            get_string('section:tab:plugins', $component),
            plugins_view::url()->out(false),
            get_string('plugins:ov:open', $component)
        );
    }
}
