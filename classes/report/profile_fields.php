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

namespace local_chronifycompliance\report;

use local_chronifycompliance\data\datasets\people;

/**
 * Profile fields the reports about people can filter by: the standard fields department, institution, city and country,
 * and every custom profile field of the site, including fields created later.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_fields {
    /** @var string Standard fields. */
    public const STANDARD = 'standard';
    /** @var string Custom fields. */
    public const CUSTOM = 'custom';
    /** @var int Most values listed for a field without fixed choices. */
    public const MAX_LISTED = 500;

    /** @var array|null Fields of this request. */
    private static ?array $fields = null;

    /**
     * Fields that can be filtered by, keyed by the key stored in the people dataset.
     *
     * @return array key => ['key', 'label', 'group' (STANDARD or CUSTOM), 'choices' (value => label, or null)]
     */
    public static function get_fields(): array {
        global $DB;
        if (self::$fields !== null) {
            return self::$fields;
        }
        $fields = [];
        foreach (people::STANDARD_FIELDS as $name) {
            $fields[$name] = ['key' => $name, 'label' => get_string($name), 'group' => self::STANDARD,
                'choices' => $name === 'country' ? get_string_manager()->get_list_of_countries() : null];
        }
        // Pages and the report table's AJAX paging both call this, so the context is given rather than taken from $PAGE.
        $options = ['context' => \context_system::instance()];
        $custom = $DB->get_records('user_info_field', null, 'sortorder, id', 'id, shortname, name, datatype, param1');
        foreach ($custom as $f) {
            $key = people::CUSTOM_PREFIX . $f->shortname;
            $choices = null;
            if ($f->datatype === 'menu') {
                $choices = [];
                foreach (preg_split('/\R/', (string) $f->param1) as $choice) {
                    $choice = trim($choice);
                    if ($choice !== '') {
                        $choices[$choice] = format_string($choice, true, $options);
                    }
                }
            } else if ($f->datatype === 'checkbox') {
                $choices = ['1' => get_string('yes'), '0' => get_string('no')];
            }
            $fields[$key] = ['key' => $key, 'label' => format_string($f->name, true, $options), 'group' => self::CUSTOM,
                'choices' => $choices];
        }
        self::$fields = $fields;
        return $fields;
    }

    /**
     * Forget the fields of this request (after a field was created, in tests).
     */
    public static function reset(): void {
        self::$fields = null;
    }

    /**
     * Values to choose from: the fixed choices, or the values people have, most common first.
     *
     * @param string $key
     * @param int $pass Complete pass of the people dataset.
     * @return array value => label
     */
    public static function get_values(string $key, int $pass): array {
        global $DB;
        $field = self::get_fields()[$key] ?? null;
        if (!$field) {
            return [];
        }
        if ($field['choices'] !== null && $key !== 'country') {
            return $field['choices'];
        }
        $values = $DB->get_records_sql_menu(
            "SELECT value, COUNT(1) AS people FROM {" . people::TABLE_FIELDS . "}
              WHERE pass = :pass AND field = :field
           GROUP BY value
           ORDER BY COUNT(1) DESC, value",
            ['pass' => $pass, 'field' => $key],
            0,
            self::MAX_LISTED
        );
        $list = [];
        foreach (array_keys($values) as $value) {
            $list[(string) $value] = self::label_value($key, (string) $value);
        }
        \core_collator::asort($list);
        return $list;
    }

    /**
     * A stored value as people read it: country names, Yes and No.
     *
     * @param string $key
     * @param string|null $value
     * @return string
     */
    public static function label_value(string $key, ?string $value): string {
        if ($value === null || $value === '') {
            return '';
        }
        $choices = self::get_fields()[$key]['choices'] ?? null;
        return $choices[$value] ?? s($value);
    }
}
