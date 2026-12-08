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

/**
 * Chronify.Compliance block: This course this week on the course page, My courses this week on the Dashboard. The
 * figures and the next thing to do come from local_chronifycompliance, read from its own tables.
 *
 * @package    block_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_chronifycompliance extends block_base {
    /**
     * Set the title.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_chronifycompliance');
    }

    /**
     * Where the block can be added: course pages and the Dashboard.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['course-view' => true, 'my' => true, 'site' => false, 'mod' => false];
    }

    /**
     * One block per page.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * No settings of its own.
     *
     * @return bool
     */
    public function has_config() {
        return false;
    }

    /**
     * The block shows its own heading.
     *
     * @return bool
     */
    public function hide_header() {
        return true;
    }

    /**
     * The content: for teachers of the course, or the person's courses on the Dashboard; nothing for anyone else.
     *
     * @return stdClass
     */
    public function get_content() {
        global $OUTPUT;
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object) ['text' => '', 'footer' => ''];
        if (!class_exists(\local_chronifycompliance\teacher\block::class) || !isloggedin() || isguestuser()) {
            return $this->content;
        }
        $course = $this->page->course;
        $data = null;
        if ($course && (int) $course->id !== (int) SITEID) {
            if (\local_chronifycompliance\teacher\block::can_see_course((int) $course->id)) {
                $data = \local_chronifycompliance\teacher\block::for_course($course);
            }
        } else {
            $data = \local_chronifycompliance\teacher\block::for_dashboard();
        }
        if ($data) {
            $this->content->text = $OUTPUT->render_from_template('local_chronifycompliance/teacher_block', $data);
        }
        return $this->content;
    }
}
