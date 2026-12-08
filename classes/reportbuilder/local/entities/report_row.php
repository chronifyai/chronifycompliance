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
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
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
            $text = in_array($def['type'], [base_report::TEXT, base_report::PLUGIN, base_report::PROFILE], true);
            $type = $text ? column::TYPE_TEXT : ($def['type'] === base_report::PERCENT ? column::TYPE_FLOAT : column::TYPE_INTEGER);
            $column = (new column($def['name'], $def['title'], $this->get_entity_name()))
                ->add_joins($this->get_joins())
                ->set_type($type)
                ->add_field(str_replace('{alias}', $alias, $def['field']), $def['name'])
                ->set_is_sortable($def['sortable'] ?? true, $def['sortfields'] ?? [])
                ->add_callback(static fn($value, \stdClass $row) => self::format($value, $def['type'], $row, $def));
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
     * @param \stdClass|null $row
     * @param array $def Column definition. All fields of the column (for extra fields).
     * @return string
     */
    public static function format($value, string $type, ?\stdClass $row = null, array $def = []): string {
        $download = optional_param('download', '', PARAM_ALPHA) !== '';
        $component = 'local_chronifycompliance';
        if (isset($def['formathtml']) && is_callable($def['formathtml'])) {
            // Columns that build their own markup, such as a time with a pace tag; downloads get the text.
            $html = (string) ($def['formathtml'])($value, $row);
            return $download ? trim(html_entity_decode(strip_tags($html), ENT_QUOTES)) : $html;
        }
        if (isset($def['format']) && is_callable($def['format'])) {
            // Designed reports format some columns themselves, as plain text.
            return s((string) ($def['format'])($value, $row));
        }
        if ($type === base_report::PERSON) {
            $name = fullname((object) ['firstname' => $row->firstname ?? '', 'lastname' => $row->lastname ?? '',
                'firstnamephonetic' => '', 'lastnamephonetic' => '', 'middlename' => '', 'alternatename' => '']);
            if ($download) {
                return $name . ' (' . ($row->email ?? '') . ')';
            }
            return \html_writer::link(
                new \moodle_url('/local/chronifycompliance/person.php', ['id' => (int) $value]),
                s($name),
                ['class' => 'lcc-person-name']
            ) . \html_writer::div(s($row->email ?? ''), 'lcc-person-email');
        }
        if ($type === base_report::PROFILE) {
            return \local_chronifycompliance\report\profile_fields::label_value($def['profilekey'] ?? '', $value);
        }
        if ($type === base_report::PROGRESS) {
            $percent = (int) $value;
            if ($percent >= 100) {
                $label = get_string('report:courseprogress:done', $component);
                return $download ? $label : \html_writer::span($label, 'lcc-progress-done');
            }
            if ($download) {
                return $percent . '%';
            }
            $fill = \html_writer::span('', 'lcc-progress-fill', ['style' => "width: {$percent}%;"]);
            return \html_writer::span(
                \html_writer::span($fill, 'lcc-progress-bar') . \html_writer::span($percent . '%', 'lcc-progress-value'),
                'lcc-progress'
            );
        }
        if ($type === base_report::RISK) {
            if ($value === null || $value === '') {
                return $download ? '' : \html_writer::span('-', 'lcc-risk-none');
            }
            $risk = new \local_chronifycompliance\report\risk_score();
            $band = $risk->band((int) $value);
            $label = get_string('report:risk:' . $band, $component);
            if ($download) {
                return (int) $value . ' ' . $label;
            }
            return \html_writer::span(
                \html_writer::tag('b', (int) $value) . ' ' . \html_writer::span($label, 'lcc-risk-band'),
                'lcc-risk lcc-risk-' . $band
            );
        }
        if ($type === base_report::ACCESS) {
            if (!(int) $value) {
                $never = get_string('report:useraccess:never', $component);
                return $download ? $never : \html_writer::span($never, 'lcc-never');
            }
            return userdate((int) $value, get_string('strftimedate', 'langconfig'));
        }
        if ($type === base_report::STATUS) {
            $atrisk = (int) $value === 1;
            $label = get_string('filters:status:' . ($atrisk ? 'atrisk' : 'notatrisk'), $component);
            return $download ? $label : \html_writer::span($label, 'lcc-status ' . ($atrisk ? 'lcc-status-risk' : 'lcc-status-ok'));
        }
        if ($type === base_report::DATE) {
            return (int) $value ? userdate((int) $value, get_string('strftimedate', 'langconfig')) : ($download ? '' : '-');
        }
        if ($type === base_report::COURSE) {
            $courseid = (int) $value;
            if ($courseid <= 0 || $courseid === (int) SITEID || empty($row->coursename)) {
                return get_string('reports:outsidecourses', 'local_chronifycompliance');
            }
            $name = format_string($row->coursename, true, ['context' => \context_system::instance()]);
            if (optional_param('download', '', PARAM_ALPHA) !== '') {
                return $name;
            }
            return \html_writer::link(new \moodle_url('/local/chronifycompliance/course.php', ['id' => $courseid]), $name);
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
                return base_report::number($value);
            default:
                return format_string((string) $value, true, ['context' => \context_system::instance()]);
        }
    }
}
