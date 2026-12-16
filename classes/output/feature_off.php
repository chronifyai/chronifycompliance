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

use local_chronifycompliance\local\features;
use renderer_base;

/**
 * A page whose section or feature is turned off: who turned it off and when, a way back on for site administrators and
 * a way to a section that is on. Built from the FeatureOff board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feature_off implements \core\output\named_templatable, \renderable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param string $key The section or feature that is off.
     */
    public function __construct(
        /** @var string The section or feature that is off. */
        private string $key
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/feature_off';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $section = features::is_section($this->key);
        $group = $section ? $this->key : features::group_of($this->key);
        $name = features::name($this->key);
        $change = features::last_change($this->key);
        $who = $change && empty($change->on) ? \core_user::get_user((int) $change->userid) : null;
        $date = get_string('strftimedate', 'langconfig');
        $when = $who ? (object) ['name' => fullname($who), 'date' => userdate((int) $change->time, $date)] : null;
        $first = features::sections_on()[0] ?? null;
        $manage = has_capability(features::CAPABILITY, \context_system::instance());
        return [
            'kicker' => $group && $group !== features::EVERYWHERE ? features::name($group) : get_string('features:title', self::C),
            'heading' => $name,
            'note' => get_string('feature:' . $this->key . ':desc', self::C),
            'state' => get_string($section ? 'features:off:section' : 'features:off:feature', self::C),
            'title' => get_string($section ? 'features:off:title:section' : 'features:off:title', self::C, $name),
            'text' => ($when ? get_string('features:off:who', self::C, $when) . ' ' : '')
                . get_string('features:off:kept', self::C),
            'canturnon' => $manage,
            'formurl' => features_view::url()->out(false),
            'sesskey' => sesskey(),
            'key' => $this->key,
            'turnon' => get_string('features:off:turnon', self::C, $name),
            'gourl' => $first ? (new \moodle_url(features::PAGES[$first]))->out(false) : null,
            'go' => $first ? get_string('features:off:go', self::C, features::name($first)) : null,
            'footnote' => get_string($manage ? 'features:off:managers' : 'features:off:others', self::C),
        ];
    }
}
