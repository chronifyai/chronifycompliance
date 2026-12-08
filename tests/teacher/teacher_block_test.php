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

namespace local_chronifycompliance\teacher;

#[\PHPUnit\Framework\Attributes\CoversClass(block::class)]
/**
 * Tests of This course this week for teachers: who sees it, its figures and what it says to do next.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\teacher\block
 */
final class teacher_block_test extends \advanced_testcase {
    /**
     * A teacher with the course report capability sees their course and their courses on the Dashboard.
     */
    public function test_block(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Fire safety refresher']);
        $other = $gen->create_course();
        $teacher = $gen->create_user();
        $learner = $gen->create_user();
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance()->id, true);
        assign_capability('local/chronifycompliance:sendcoursemessage', CAP_ALLOW, $role, \context_system::instance()->id, true);
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->enrol_user($learner->id, $course->id, 'student');
        accesslib_clear_all_caches_for_unit_testing();
        set_config('pass_progress', 1000, 'local_chronifycompliance');
        $DB->insert_record(\local_chronifycompliance\data\datasets\progress::TABLE, ['pass' => 1000, 'userid' => $learner->id,
            'courseid' => $course->id, 'timeenrolled' => time(), 'timecompleted' => 0, 'done' => 0, 'total' => 3,
            'progress' => 0, 'lastaccess' => 0, 'lastactivity' => 0, 'risk' => 10]);

        $this->setUser($teacher);
        $this->assertTrue(block::can_see_course((int) $course->id));
        $this->assertFalse(block::can_see_course((int) $other->id));
        $this->assertFalse(block::can_see_course((int) SITEID));
        $data = block::for_course($course);
        $this->assertSame(['0', '0', '1', '0'], array_column($data['tiles'], 'value'));
        $this->assertSame('Not started yet: 1.', $data['next']);
        $this->assertSame((int) $course->id, $data['courseid']);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $html = $PAGE->get_renderer('core')->render_from_template('local_chronifycompliance/teacher_block', $data);
        $this->assertStringContainsString('name="c" value="' . $course->id . '"', $html);

        $my = block::for_dashboard();
        $this->assertSame(get_string('teacherblock:title:my', 'local_chronifycompliance'), $my['title']);
        $this->assertSame('1', $my['tiles'][2]['value']);
        $this->assertNull($my['courseid']);

        $this->setAdminUser();
        $this->assertNull(block::for_dashboard());
        $this->setUser($learner);
        $this->assertFalse(block::can_see_course((int) $course->id));
    }

    /**
     * The panel without the block shows only where the administrator turned it on: course pages and the Dashboard apart.
     */
    public function test_panel_settings(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_user();
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance()->id, true);
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);
        $panel = function (string $pagetype) use ($course): bool {
            global $PAGE;
            $PAGE = new \moodle_page();
            $PAGE->set_url($pagetype === 'my-index' ? '/my/' : '/course/view.php', ['id' => $course->id]);
            if ($pagetype === 'my-index') {
                $PAGE->set_context(\context_system::instance());
            } else {
                $PAGE->set_course($course);
            }
            $PAGE->set_pagetype($pagetype);
            $hook = new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core'));
            \local_chronifycompliance\hook_callbacks::before_footer_html_generation($hook);
            return str_contains($hook->get_output(), 'lcc-teacher-panel');
        };
        $this->assertFalse($panel('course-view-topics'));
        $this->assertFalse($panel('my-index'));
        set_config(block::SETTING, 1, 'local_chronifycompliance');
        $this->assertTrue($panel('course-view-topics'));
        $this->assertFalse($panel('my-index'));
        set_config(block::SETTING_MY, 1, 'local_chronifycompliance');
        set_config(block::SETTING, 0, 'local_chronifycompliance');
        $this->assertFalse($panel('course-view-topics'));
        $this->assertTrue($panel('my-index'));
    }
}
