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

namespace local_chronifycompliance\plugins;

/**
 * Upgrade readiness: what stands between this site and a later Moodle version. Each add-on plugin and the theme by what
 * it declares in its version.php and the newer releases Moodle's update check stored, the PHP and database versions
 * against the target's minimums (kept here and updated with the plugin), plugins waiting for their upgrade, and the
 * public folder from 5.1. It reads only; the administrator and the server team run the upgrade.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upgrade {
    /** @var array[] Minimum versions per branch, from the release notes: php, postgres, mysql, mariadb, inputvars, sodium. */
    public const REQUIREMENTS = [
        500 => ['php' => '8.2.0', 'postgres' => '14', 'mysql' => '8.4', 'mariadb' => '10.11.0', 'inputvars' => 0,
            'sodium' => false],
        501 => ['php' => '8.2.0', 'postgres' => '14', 'mysql' => '8.4', 'mariadb' => '10.11.0', 'inputvars' => 0,
            'sodium' => false],
        502 => ['php' => '8.3.0', 'postgres' => '16', 'mysql' => '8.4', 'mariadb' => '10.11.0', 'inputvars' => 5000,
            'sodium' => true],
        503 => ['php' => '8.3.0', 'postgres' => '17', 'mysql' => '8.4', 'mariadb' => '11.4.0', 'inputvars' => 5000,
            'sodium' => true],
    ];
    /** @var int The branch from which add-on plugins live under the public folder. */
    public const PUBLIC_FROM = 501;

    /** @var string Plugin is ready for the target. */
    public const READY = 'ready';
    /** @var string A newer release exists: update first, then it is checked again. */
    public const UPDATE = 'update';
    /** @var string The plugin does not declare the target and nothing newer is known. */
    public const NORELEASE = 'norelease';
    /** @var string The plugin declares no versions at all. */
    public const UNDECLARED = 'undeclared';
    /** @var string The plugin waits for its upgrade, or is missing from the disk. */
    public const WAITING = 'waiting';

    /** @var string[] Verdict order, most blocking first. */
    public const ORDER = [self::NORELEASE, self::WAITING, self::UPDATE, self::UNDECLARED, self::READY];

    /**
     * Versions this site can move to: the next one and the newest one, when they differ.
     *
     * @return int[]
     */
    public static function targets(): array {
        $current = installed::current_branch();
        $next = installed::next_branch($current);
        if (!$next) {
            return [];
        }
        $latest = max(installed::BRANCHES);
        return array_values(array_unique([$next, $latest]));
    }

    /**
     * The verdict of one plugin for a target.
     *
     * @param \stdClass $plugin A record from installed::describe().
     * @param int $target
     * @return string One of the verdict constants.
     */
    public static function verdict(\stdClass $plugin, int $target): string {
        $waiting = [\core_plugin_manager::PLUGIN_STATUS_UPGRADE, \core_plugin_manager::PLUGIN_STATUS_MISSING,
            \core_plugin_manager::PLUGIN_STATUS_DOWNGRADE, \core_plugin_manager::PLUGIN_STATUS_NEW];
        if (in_array($plugin->status, $waiting, true)) {
            return self::WAITING;
        }
        $declares = installed::declares($plugin, $target);
        if ($declares) {
            return self::READY;
        }
        if ($plugin->newer) {
            return self::UPDATE;
        }
        return $declares === null ? self::UNDECLARED : self::NORELEASE;
    }

    /**
     * Server and site items for a target.
     *
     * @param int $target
     * @param array|null $server For tests: php, dbfamily (postgres, mysql or mariadb), dbversion, inputvars, sodium.
     * @return array[] Each with keys key, now, needs, ok, blocking.
     */
    public static function server(int $target, ?array $server = null): array {
        global $DB, $CFG;
        $needs = self::REQUIREMENTS[$target] ?? null;
        $server = $server ?? [
            'php' => PHP_VERSION,
            'dbfamily' => self::db_family(),
            'dbversion' => (string) ($DB->get_server_info()['version'] ?? ''),
            'inputvars' => (int) ini_get('max_input_vars'),
            'sodium' => extension_loaded('sodium'),
        ];
        $items = [];
        if ($needs) {
            $items[] = ['key' => 'php', 'now' => $server['php'], 'needs' => $needs['php'],
                'ok' => version_compare($server['php'], $needs['php'], '>='), 'blocking' => true];
            $family = $server['dbfamily'];
            if (isset($needs[$family])) {
                $items[] = ['key' => $family, 'now' => $server['dbversion'], 'needs' => $needs[$family],
                    'ok' => $server['dbversion'] === '' || version_compare($server['dbversion'], $needs[$family], '>='),
                    'blocking' => true];
            }
            if ($needs['inputvars']) {
                $items[] = ['key' => 'inputvars', 'now' => (string) $server['inputvars'], 'needs' => (string) $needs['inputvars'],
                    'ok' => $server['inputvars'] >= $needs['inputvars'], 'blocking' => true];
            }
            if ($needs['sodium']) {
                $items[] = ['key' => 'sodium', 'now' => $server['sodium'] ? 'on' : 'off', 'needs' => 'on',
                    'ok' => (bool) $server['sodium'], 'blocking' => true];
            }
        }
        return $items;
    }

    /**
     * The database family of this site.
     *
     * @return string postgres, mysql, mariadb or the driver family.
     */
    public static function db_family(): string {
        global $DB;
        $family = $DB->get_dbfamily();
        if ($family === 'mysql') {
            return $DB->get_dbvendor() === 'mariadb' ? 'mariadb' : 'mysql';
        }
        return $family;
    }

    /**
     * Whether the move to the target crosses into the public folder layout.
     *
     * @param int $target
     * @return bool
     */
    public static function moves_folder(int $target): bool {
        return installed::current_branch() < self::PUBLIC_FROM && $target >= self::PUBLIC_FROM;
    }

    /**
     * Everything about one target.
     *
     * @param int $target
     * @param array|null $server See server().
     * @return \stdClass Keys target, plugins (records with verdict), byverdict (verdict => records), theme (record or null),
     *                   server, steps (key, count, names, blocking), blocking (bool), ready (count), total.
     */
    public static function plan(int $target, ?array $server = null): \stdClass {
        global $CFG;
        $plugins = [];
        $byverdict = array_fill_keys(self::ORDER, []);
        $theme = null;
        foreach (installed::addons() as $plugin) {
            $row = clone $plugin;
            $row->verdict = self::verdict($plugin, $target);
            $row->advisories = array_filter(advisories::affecting($plugin), fn($a) => empty($a['unknown']));
            $row->replacement = replacements::for($plugin->component);
            $plugins[$plugin->component] = $row;
            $byverdict[$row->verdict][] = $row;
            if ($plugin->component === 'theme_' . ($CFG->theme ?? '')) {
                $theme = $row;
            }
        }
        $rank = fn($r) => (int) array_search($r->verdict, self::ORDER, true);
        uasort($plugins, fn($a, $b) => $rank($a) <=> $rank($b) ?: strcasecmp($a->name, $b->name));

        $server = self::server($target, $server);
        $steps = [];
        foreach ($server as $item) {
            if (!$item['ok']) {
                $steps[] = ['key' => 'server:' . $item['key'], 'count' => 1, 'names' => [], 'blocking' => $item['blocking'],
                    'item' => $item];
            }
        }
        $names = fn(array $rows) => array_map(fn($r) => $r->name, $rows);
        $kinds = [self::WAITING => true, self::UPDATE => false, self::NORELEASE => true, self::UNDECLARED => false];
        foreach ($kinds as $verdict => $blocking) {
            if ($byverdict[$verdict]) {
                $steps[] = ['key' => $verdict, 'count' => count($byverdict[$verdict]), 'names' => $names($byverdict[$verdict]),
                    'blocking' => $blocking, 'rows' => $byverdict[$verdict]];
            }
        }
        if (self::moves_folder($target)) {
            $steps[] = ['key' => 'folder', 'count' => count($plugins), 'names' => [], 'blocking' => false];
        }
        return (object) [
            'target' => $target,
            'plugins' => $plugins,
            'byverdict' => $byverdict,
            'theme' => $theme,
            'server' => $server,
            'steps' => $steps,
            'blocking' => (bool) array_filter($steps, fn($s) => $s['blocking']),
            'ready' => count($byverdict[self::READY]),
            'total' => count($plugins),
        ];
    }
}
