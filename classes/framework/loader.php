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

namespace local_chronifycompliance\framework;

use local_chronifycompliance\check\check_registry;

/**
 * Loads and validates the framework files (data/frameworks/<id>.json).
 *
 * A file that does not validate is skipped, with a developer message: a broken file never shows results.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class loader {
    /** @var string Schema name every file declares. */
    public const SCHEMA = 'local_chronifycompliance/framework/1';

    /** @var string[]|null Folders to read, for tests. Null means the folder shipped with the plugin. */
    public static ?array $paths = null;

    /** @var framework[]|null Loaded frameworks by id. */
    private static ?array $frameworks = null;

    /**
     * All valid frameworks, by id.
     *
     * @return framework[]
     */
    public static function get_all(): array {
        if (self::$frameworks !== null) {
            return self::$frameworks;
        }
        global $CFG;
        self::$frameworks = [];
        $checkids = array_keys(check_registry::get_checks());
        foreach (self::$paths ?? [$CFG->dirroot . '/local/chronifycompliance/data/frameworks'] as $path) {
            foreach (glob($path . '/*.json') ?: [] as $file) {
                $data = json_decode((string) file_get_contents($file), true);
                $errors = is_array($data) ? self::validate($data, $checkids) : ['The file is not valid JSON.'];
                if (!$errors && $data['id'] !== basename($file, '.json')) {
                    $errors[] = 'The id must match the file name.';
                }
                if ($errors) {
                    debugging('Framework file ' . basename($file) . ' skipped: ' . implode(' ', $errors), DEBUG_DEVELOPER);
                    continue;
                }
                self::$frameworks[$data['id']] = framework::from_array($data);
            }
        }
        return self::$frameworks;
    }

    /**
     * One framework.
     *
     * @param string $id
     * @return framework|null
     */
    public static function get(string $id): ?framework {
        return self::get_all()[$id] ?? null;
    }

    /**
     * Forget loaded frameworks (tests, or after changing paths).
     */
    public static function reset(): void {
        self::$frameworks = null;
    }

    /**
     * Problems in a decoded framework file, in plain words. Empty when the file is valid.
     *
     * @param array $data Decoded JSON.
     * @param string[] $checkids Ids of the checks that exist.
     * @return string[]
     */
    public static function validate(array $data, array $checkids): array {
        $errors = [];
        if (($data['schema'] ?? '') !== self::SCHEMA) {
            $errors[] = 'schema must be ' . self::SCHEMA . '.';
        }
        if (!is_string($data['id'] ?? null) || !preg_match('/^[a-z0-9]{2,32}$/', $data['id'])) {
            $errors[] = 'id must be 2 to 32 lowercase letters or digits.';
        }
        foreach (['name', 'version', 'revision', 'scope'] as $key) {
            if (!is_scalar($data[$key] ?? null) || trim((string) $data[$key]) === '') {
                $errors[] = "{$key} is required.";
            }
        }
        if (
            !is_array($data['prepared'] ?? null) || empty($data['prepared']['by']) || empty($data['prepared']['date'])
            || array_diff(array_keys($data['prepared']), ['by', 'date'])
        ) {
            $errors[] = 'prepared needs by and date, and nothing else.';
        }
        if (isset($data['changes'])) {
            $ids = array_column(array_filter($data['controls'] ?? [], 'is_array'), 'id');
            if (!is_array($data['changes'])) {
                $errors[] = 'changes must list control ids per revision.';
            } else {
                foreach ($data['changes'] as $revision => $changed) {
                    if (!is_array($changed) || array_diff($changed, $ids)) {
                        $errors[] = "changes of revision {$revision} must list control ids of this file.";
                    }
                }
            }
        }
        if (isset($data['clauseprefix']) && !is_string($data['clauseprefix'])) {
            $errors[] = 'clauseprefix must be text.';
        }
        $groups = [];
        foreach ($data['groups'] ?? [] as $i => $group) {
            if (!is_array($group) || empty($group['id']) || empty($group['name'])) {
                $errors[] = "groups[{$i}] needs an id and a name.";
                continue;
            }
            if (isset($groups[$group['id']])) {
                $errors[] = "Group {$group['id']} is listed twice.";
            }
            $groups[$group['id']] = true;
        }
        if (empty($data['controls']) || !is_array($data['controls'])) {
            $errors[] = 'controls must list at least one control.';
            return $errors;
        }
        $seen = [];
        $known = array_flip($checkids);
        foreach ($data['controls'] as $i => $c) {
            $where = is_array($c) && is_string($c['id'] ?? null) && $c['id'] !== '' ? "Control {$c['id']}" : "controls[{$i}]";
            if (!is_array($c) || !is_string($c['id'] ?? null) || $c['id'] === '') {
                $errors[] = "{$where} needs an id.";
                continue;
            }
            if (isset($seen[$c['id']])) {
                $errors[] = "{$where} is listed twice.";
            }
            $seen[$c['id']] = true;
            if (!is_string($c['title'] ?? null) || trim($c['title']) === '') {
                $errors[] = "{$where} needs a title.";
            }
            if ($groups && !isset($groups[$c['group'] ?? ''])) {
                $errors[] = "{$where} belongs to a group that is not listed.";
            }
            $checks = $c['checks'] ?? [];
            $outside = $c['outside'] ?? '';
            if (!is_array($checks) || !is_string($outside)) {
                $errors[] = "{$where}: checks must be a list and outside a sentence.";
                continue;
            }
            if (!$checks && trim($outside) === '') {
                $errors[] = "{$where} needs linked checks, or outside with the reason the plugin cannot judge it.";
            }
            if ($checks && trim($outside) !== '') {
                $errors[] = "{$where} has both checks and outside.";
            }
            foreach ($checks as $checkid) {
                if (!isset($known[$checkid])) {
                    $errors[] = "{$where} links to the check {$checkid}, which does not exist.";
                }
            }
            if (count($checks) !== count(array_unique($checks))) {
                $errors[] = "{$where} links to a check twice.";
            }
            if (!in_array($c['rule'] ?? control::RULE_ALL, [control::RULE_ALL, control::RULE_ANY], true)) {
                $errors[] = "{$where}: rule must be all or any.";
            }
            $extra = array_diff(array_keys($c), ['id', 'group', 'title', 'text', 'checks', 'rule', 'outside', 'note', 'clause']);
            if (isset($c['clause']) && !preg_match('#^https://#', (string) $c['clause'])) {
                $errors[] = "{$where}: clause must be an https link.";
            }
            if ($extra) {
                $errors[] = "{$where} has unknown keys: " . implode(', ', $extra) . '.';
            }
        }
        return $errors;
    }
}
