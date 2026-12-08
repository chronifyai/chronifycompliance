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

use local_chronifycompliance\local\sections;
use renderer_base;

/**
 * Tabs under the header of a section page: its dashboard and the pages inside it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_tabs implements \core\output\named_templatable, \renderable {
    /**
     * Constructor.
     *
     * @param string $section One of the sections constants.
     * @param string $active Key of the current tab.
     */
    public function __construct(
        /** @var string Section. */
        private string $section,
        /** @var string Current tab. */
        private string $active
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/section_tabs';
    }

    /**
     * Tabs of a section with the current one marked, for the side menu and the tab bar.
     *
     * @param string $section
     * @param string $active
     * @return array
     */
    public static function get_items(string $section, string $active): array {
        $items = [];
        foreach (sections::get_tabs($section) as $key => $url) {
            $items[] = [
                'key' => $key,
                'label' => sections::get_tab_name($key),
                'url' => $url->out(false),
                'active' => $key === $active,
            ];
        }
        return $items;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return [
            'label' => get_string('nav:' . $this->section, 'local_chronifycompliance'),
            'items' => self::get_items($this->section, $this->active),
        ];
    }
}
