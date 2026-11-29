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

namespace local_chronifycompliance\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\report\column;
use lang_string;
use local_chronifycompliance\report\base_report;

/**
 * Report builder entity of one row of a ready report's detail table, built from the report's table description.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_row extends base {
    /** @var array Table description from base_report::get_table(). */
    private array $definition = [];

    /**
     * Set the table description, before initialise().
     *
     * @param array $definition
     * @return self
     */
    public function set_definition(array $definition): self {
        $this->definition = $definition;
        return $this;
    }

    /**
     * Database tables used: the report's main table.
     *
     * @return string[]
     */
    protected function get_default_tables(): array {
        return [$this->definition['table'] ?? 'local_chronifycompliance_siteday'];
    }

    /**
     * Entity title.
     *
     * @return lang_string
     */
    protected function get_default_entity_title(): lang_string {
        return new lang_string('reports', 'local_chronifycompliance');
    }

    /**
     * Columns of the description.
     *
     * @return base
     */
    public function initialise(): base {
        $alias = $this->get_table_alias($this->definition['table']);
        foreach ($this->definition['columns'] as $def) {
            $text = in_array($def['type'], [base_report::TEXT, base_report::PLUGIN], true);
            $type = $text ? column::TYPE_TEXT : ($def['type'] === base_report::PERCENT ? column::TYPE_FLOAT : column::TYPE_INTEGER);
            $column = (new column($def['name'], $def['title'], $this->get_entity_name()))
                ->add_joins($this->get_joins())
                ->set_type($type)
                ->add_field(str_replace('{alias}', $alias, $def['field']), $def['name'])
                ->set_is_sortable($def['sortable'] ?? true, $def['sortfields'] ?? [])
                ->add_callback(static fn($value, \stdClass $row) => self::format($value, $def['type'], $row));
            foreach ($def['extra'] ?? [] as $name => $field) {
                $column->add_field(str_replace('{alias}', $alias, $field), $name);
            }
            $this->add_column($column);
        }
        return $this;
    }

    /**
     * Format a value by column type.
     *
     * @param mixed $value
     * @param string $type
     * @param \stdClass|null $row All fields of the column (for extra fields).
     * @return string
     */
    public static function format($value, string $type, ?\stdClass $row = null): string {
        if ($type === base_report::COURSE) {
            $courseid = (int) $value;
            if ($courseid <= 0 || $courseid === (int) SITEID || empty($row->coursename)) {
                return get_string('reports:outsidecourses', 'local_chronifycompliance');
            }
            $name = format_string($row->coursename, true, ['context' => \context_system::instance()]);
            if (optional_param('download', '', PARAM_ALPHA) !== '') {
                return $name;
            }
            return \html_writer::link(new \moodle_url('/course/view.php', ['id' => $courseid]), $name);
        }
        if ($value === null || $value === '') {
            return '';
        }
        switch ($type) {
            case base_report::YESNO:
                return get_string((int) $value ? 'yes' : 'no');
            case base_report::PLUGIN:
                $component = (string) $value;
                return get_string_manager()->string_exists('pluginname', $component)
                    ? get_string('pluginname', $component) : $component;
            case base_report::DAY:
                return base_report::day_label((int) $value);
            case base_report::TIME:
                return (int) $value ? userdate((int) $value, get_string('strftimedatetimeshort', 'langconfig')) : '';
            case base_report::BYTES:
                return display_size((int) $value);
            case base_report::PERCENT:
                return format_float((float) $value, 0) . '%';
            case base_report::SECONDS:
                return format_time((int) $value);
            case base_report::INT:
                return format_float((float) $value, 0, true);
            default:
                return format_string((string) $value);
        }
    }
}
