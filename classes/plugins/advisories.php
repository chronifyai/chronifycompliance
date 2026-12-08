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

use local_chronifycompliance\security\vulnerability_list;

/**
 * Known security problems in add-on plugins, kept by hand in data/plugin-advisories.json and updated with each
 * release. An installed plugin is affected when its release is older than the advisory's fixed release.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class advisories {
    /** @var int Format version of the file. */
    public const FORMAT = 1;

    /** @var array|null Loaded list. */
    private static ?array $list = null;

    /**
     * Path of the shipped file.
     *
     * @return string
     */
    public static function path(): string {
        return dirname(__DIR__, 2) . '/data/plugin-advisories.json';
    }

    /**
     * The shipped list.
     *
     * @return array Keys format, generated, advisories (id, component, title, severity, fixed, url).
     */
    public static function load(): array {
        if (self::$list === null) {
            $data = json_decode((string) file_get_contents(self::path()), true);
            if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT || !isset($data['advisories'])) {
                throw new \coding_exception('Invalid plugin advisory list ' . self::path());
            }
            self::$list = $data;
        }
        return self::$list;
    }

    /**
     * Use another list (tests), or null to go back to the shipped file.
     *
     * @param array|null $list
     */
    public static function set(?array $list): void {
        self::$list = $list;
    }

    /**
     * Advisories that affect an installed plugin.
     *
     * @param \stdClass $plugin A record from installed::describe().
     * @return array[] Advisories with an extra key unknown: true when the installed release could not be read, so the
     *                 plugin may or may not be affected.
     */
    public static function affecting(\stdClass $plugin): array {
        $installed = vulnerability_list::parse_version($plugin->release);
        $found = [];
        foreach (self::load()['advisories'] as $advisory) {
            if ($advisory['component'] !== $plugin->component) {
                continue;
            }
            $fixed = vulnerability_list::parse_version($advisory['fixed']);
            if ($installed === null || $fixed === null) {
                $found[] = $advisory + ['unknown' => true];
            } else if (vulnerability_list::compare($installed, $fixed) < 0) {
                $found[] = $advisory + ['unknown' => false];
            }
        }
        return $found;
    }

    /**
     * The release that fixes every advisory found, the highest of their fixed releases.
     *
     * @param array[] $advisories From affecting().
     * @return string
     */
    public static function fixed_in(array $advisories): string {
        $best = '';
        foreach ($advisories as $advisory) {
            $fixed = vulnerability_list::parse_version($advisory['fixed']) ?? [0, 0, 0];
            if ($best === '' || vulnerability_list::compare($fixed, vulnerability_list::parse_version($best) ?? [0, 0, 0]) > 0) {
                $best = $advisory['fixed'];
            }
        }
        return $best;
    }
}
