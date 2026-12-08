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

namespace local_chronifycompliance\event;

/**
 * The course report exported as a PDF or a CSV.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_report_exported extends \core\event\base {
    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:coursereportexported', 'local_chronifycompliance');
    }

    /**
     * Description of the event.
     *
     * @return string
     */
    public function get_description() {
        $format = $this->other['format'] ?? '';
        return "The user with id '{$this->userid}' exported the course report of the course with id '{$this->courseid}' "
            . "as {$format}.";
    }

    /**
     * Link to the related page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/local/chronifycompliance/course.php', ['id' => $this->courseid]);
    }
}
