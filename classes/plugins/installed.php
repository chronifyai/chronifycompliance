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
 * The plugins installed on this site, as Moodle itself knows them: version, release, the Moodle versions each
 * declares in its version.php, the date its version number gives, and the newer releases Moodle's own update check
 * has already stored. Nothing here makes a web request, and nothing from the plugins directory ships with the plugin.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class installed {
    /** @var int[] Moodle branches in release order, from the oldest this plugin supports. */
    public const BRANCHES = [405, 500, 501, 502, 503];
    /** @var int Years without a newer release after which an add-on counts as no longer kept up to date. */
    public const ABANDONED_YEARS = 3;

    /** @var string Setting with plugin records that tests and demo scenarios use in place of the site's own. */
    public const DEMO_SETTING = 'demoplugins';

    /** @var \stdClass[]|null Plugins for tests, or null to read the site. */
    private static ?array $override = null;

    /**
     * Use these plugins (tests), or null to go back to the site's own.
     *
     * @param \stdClass[]|null $plugins Records as describe() returns them.
     */
    public static function set(?array $plugins): void {
        self::$override = $plugins;
    }

    /**
     * Every add-on plugin, sorted by name.
     *
     * @return \stdClass[] Keyed by component (see describe()).
     */
    public static function addons(): array {
        return array_filter(self::all(), fn($plugin) => !$plugin->standard);
    }

    /**
     * Every installed plugin, standard and add-on, sorted by name.
     *
     * @return \stdClass[] Keyed by component (see describe()).
     */
    public static function all(): array {
        $override = self::$override ?? self::demo();
        if ($override !== null) {
            $plugins = [];
            foreach ($override as $plugin) {
                $plugins[$plugin->component] = $plugin;
            }
            return $plugins;
        }
        $checker = \core\update\checker::instance();
        $plugins = [];
        foreach (\core_plugin_manager::instance()->get_plugins() as $type => $list) {
            foreach ($list as $plugin) {
                if ($plugin->versiondb === null && $plugin->versiondisk === null) {
                    continue;
                }
                $plugins[$plugin->component] = self::describe($plugin, $checker);
            }
        }
        uasort($plugins, fn($a, $b) => strcasecmp($a->name, $b->name));
        return $plugins;
    }

    /**
     * Plugin records a demo scenario stored, read only on PHPUnit and Behat test sites.
     *
     * @return \stdClass[]|null
     */
    private static function demo(): ?array {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST) && !defined('BEHAT_SITE_RUNNING')) {
            return null;
        }
        $json = get_config('local_chronifycompliance', self::DEMO_SETTING);
        $records = $json ? json_decode($json) : null;
        return is_array($records) ? $records : null;
    }

    /**
     * Store plugin records for a demo scenario (test sites only), or none to go back to the site's own.
     *
     * @param array[] $records Values as describe() returns them; missing keys take the defaults of a current add-on.
     */
    public static function set_demo(array $records): void {
        $full = [];
        foreach ($records as $record) {
            $version = (int) ($record['version'] ?? 2026010100);
            $full[] = $record + ['type' => strtok($record['component'], '_'), 'name' => $record['component'], 'version' => $version,
                'release' => '1.0.0', 'released' => self::release_date($version), 'supported' => null, 'standard' => false,
                'status' => \core_plugin_manager::PLUGIN_STATUS_UPTODATE, 'newer' => null];
        }
        set_config(self::DEMO_SETTING, $full ? json_encode($full) : null, 'local_chronifycompliance');
    }

    /**
     * What we know about one plugin.
     *
     * @param \core\plugininfo\base $plugin
     * @param \core\update\checker|null $checker Moodle's update check, null to skip it.
     * @return \stdClass Keys component, type, name, version (int), release, released (timestamp or null), supported
     *                   ([from, to] branches or null), standard, status, newer (see newest()).
     */
    public static function describe(\core\plugininfo\base $plugin, ?\core\update\checker $checker = null): \stdClass {
        $version = (int) ($plugin->versiondb ?? $plugin->versiondisk);
        $supported = $plugin->pluginsupported ?? null;
        $newer = null;
        if ($checker && !$plugin->is_standard()) {
            $infos = $checker->get_update_info($plugin->component, ['minmaturity' => MATURITY_STABLE]) ?? [];
            $newer = self::newest($infos, $version);
        }
        return (object) [
            'component' => $plugin->component,
            'type' => $plugin->type,
            'name' => (string) $plugin->displayname,
            'version' => $version,
            'release' => (string) ($plugin->release ?? ''),
            'released' => self::release_date($version),
            'supported' => is_array($supported) && count($supported) === 2 ? [(int) $supported[0], (int) $supported[1]] : null,
            'standard' => (bool) $plugin->is_standard(),
            'status' => $plugin->get_status(),
            'newer' => $newer,
        ];
    }

    /**
     * The newest stored update that is newer than the installed version.
     *
     * @param array $infos \core\update\info objects (or records with version, release, url).
     * @param int $version Installed version.
     * @return \stdClass|null Keys version, release, released, url.
     */
    public static function newest(array $infos, int $version): ?\stdClass {
        $best = null;
        foreach ($infos as $info) {
            if ((int) ($info->version ?? 0) > $version && (!$best || (int) $info->version > (int) $best->version)) {
                $best = $info;
            }
        }
        if (!$best) {
            return null;
        }
        return (object) [
            'version' => (int) $best->version,
            'release' => (string) ($best->release ?? ''),
            'released' => self::release_date((int) $best->version),
            'url' => (string) ($best->url ?? ''),
        ];
    }

    /**
     * The date a version number gives: 2023020200 is 2 February 2023.
     *
     * @param int|null $version
     * @return int|null Timestamp at noon of that day, or null when the number is not a date.
     */
    public static function release_date(?int $version): ?int {
        if (!$version || $version < 2000010100 || $version > 2999123199) {
            return null;
        }
        $digits = (string) $version;
        $year = (int) substr($digits, 0, 4);
        $month = (int) substr($digits, 4, 2);
        $day = (int) substr($digits, 6, 2);
        if (!checkdate($month, $day, $year) || $year > (int) date('Y') + 1) {
            return null;
        }
        return make_timestamp($year, $month, $day, 12);
    }

    /**
     * The branch number of a Moodle version: "4.5" is 405, "5.0" is 500.
     *
     * @param string $major
     * @return int
     */
    public static function branch(string $major): int {
        return preg_match('/^(\d+)\.(\d+)/', $major, $m) ? (int) $m[1] * 100 + (int) $m[2] : 0;
    }

    /**
     * The branch of this site.
     *
     * @return int
     */
    public static function current_branch(): int {
        return self::branch(moodle_major_version());
    }

    /**
     * The branch after this one, or null when this is the newest known.
     *
     * @param int $branch
     * @return int|null
     */
    public static function next_branch(int $branch): ?int {
        foreach (self::BRANCHES as $known) {
            if ($known > $branch) {
                return $known;
            }
        }
        return null;
    }

    /**
     * The newest known branch.
     *
     * @return int
     */
    public static function latest_branch(): int {
        return max(max(self::BRANCHES), self::current_branch());
    }

    /**
     * The branch as people write it: 405 is "4.5".
     *
     * @param int $branch
     * @return string
     */
    public static function branch_name(int $branch): string {
        return intdiv($branch, 100) . '.' . ($branch % 100);
    }

    /**
     * Whether a plugin declares support for a branch.
     *
     * @param \stdClass $plugin A record from describe().
     * @param int $branch
     * @return bool|null Null when the plugin declares no supported range.
     */
    public static function declares(\stdClass $plugin, int $branch): ?bool {
        if (!$plugin->supported) {
            return null;
        }
        return $branch >= $plugin->supported[0] && $branch <= $plugin->supported[1];
    }

    /**
     * Whether an add-on is no longer kept up to date: its installed release is older than ABANDONED_YEARS and Moodle's
     * update check knows nothing newer.
     *
     * @param \stdClass $plugin A record from describe().
     * @param int|null $now
     * @return bool
     */
    public static function abandoned(\stdClass $plugin, ?int $now = null): bool {
        $now = $now ?? time();
        return !$plugin->standard && $plugin->released && !$plugin->newer &&
            $plugin->released < $now - self::ABANDONED_YEARS * 365 * DAYSECS;
    }
}
