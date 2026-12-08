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
 * Supported ways out for add-on plugins that sites still depend on, kept by hand in data/plugin-replacements.json.
 * A replacement is a feature of this plugin (feature) or another plugin (plugin). The words are language strings:
 * replace:feature:<feature>:name, :carries and :misses, or replace:plugin:carries and :misses for another plugin.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class replacements {
    /** @var int Format version of the file. */
    public const FORMAT = 1;

    /** @var array|null Loaded list, keyed by component. */
    private static ?array $list = null;

    /**
     * The shipped list, keyed by the component it replaces.
     *
     * @return array[] Keys component, kind (feature or plugin), feature or with.
     */
    public static function load(): array {
        if (self::$list === null) {
            $path = dirname(__DIR__, 2) . '/data/plugin-replacements.json';
            $data = json_decode((string) file_get_contents($path), true);
            if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT || !isset($data['replacements'])) {
                throw new \coding_exception('Invalid plugin replacement list ' . $path);
            }
            self::$list = array_column($data['replacements'], null, 'component');
        }
        return self::$list;
    }

    /**
     * The replacement of a component, with its words.
     *
     * @param string $component
     * @return \stdClass|null Keys component, kind, name, carries, misses, installed (the other plugin is installed).
     */
    public static function for(string $component): ?\stdClass {
        $entry = self::load()[$component] ?? null;
        if (!$entry) {
            return null;
        }
        $sm = get_string_manager();
        if ($entry['kind'] === 'feature') {
            $key = 'replace:feature:' . $entry['feature'];
            return (object) [
                'component' => $component,
                'kind' => 'feature',
                'name' => get_string($key . ':name', 'local_chronifycompliance'),
                'carries' => get_string($key . ':carries', 'local_chronifycompliance'),
                'misses' => get_string($key . ':misses', 'local_chronifycompliance'),
                'installed' => true,
            ];
        }
        $with = $entry['with'];
        $name = $sm->string_exists('pluginname', $with) ? get_string('pluginname', $with) : $with;
        return (object) [
            'component' => $component,
            'kind' => 'plugin',
            'name' => $name,
            'carries' => get_string('replace:plugin:carries', 'local_chronifycompliance', $name),
            'misses' => get_string('replace:plugin:misses', 'local_chronifycompliance'),
            'installed' => \core_plugin_manager::instance()->get_plugin_info($with) !== null,
        ];
    }
}
