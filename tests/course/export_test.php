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

namespace local_chronifycompliance\course;

use local_chronifycompliance\output\course_view;

#[\PHPUnit\Framework\Attributes\CoversClass(report_export::class)]
/**
 * Tests for the course report's export and Find a course.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\course\report_export
 */
final class export_test extends \advanced_testcase {
    /**
     * The PDF with every tab, the three CSV files, the export choices and the course search.
     */
    public function test_export_and_find(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category(['name' => 'Health and safety']);
        $course = $gen->create_course(['fullname' => 'Fire safety refresher', 'shortname' => 'FSR', 'category' => $category->id]);
        $gen->create_course(['fullname' => 'Fire warden training', 'category' => $category->id]);
        $gen->create_course(['fullname' => 'Food hygiene']);
        $gen->enrol_user($gen->create_user()->id, $course->id, 'student');
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $output = $PAGE->get_renderer('local_chronifycompliance');

        $export = new report_export($course, $output);
        $this->assertStringStartsWith('course-report-fsr-report-', $export->filename('report'));
        $html = $export->html(course_view::visible_tabs(), true);
        $this->assertStringContainsString('Fire safety refresher', $html);
        $this->assertStringContainsString('What to do next', $html);
        $this->assertStringStartsWith('%PDF', $export->pdf(course_view::visible_tabs(), true));
        [$columns] = $export->learners_csv();
        $this->assertSame('Learner', $columns[0]);
        $this->assertCount(6, $export->activities_csv()[0]);
        $this->assertCount(5, $export->questions_csv()[0]);

        $html = $output->render((new course_view($course))->with_export(true));
        $this->assertStringContainsString('data-region="course-export"', $html);
        $this->assertStringContainsString('CSV of the quiz questions', $html);
        $this->assertStringNotContainsString('data-region="course-steps"', $html);

        $matches = course_view::matches('fire');
        $this->assertSame(['Fire safety refresher', 'Fire warden training'], array_column($matches, 'name'));
        $this->assertSame('Health and safety · 0 learners', $matches[1]['detail']);
        $this->assertSame(['Fire safety refresher'], array_column(course_view::matches('FSR'), 'name'));
        $this->assertSame([], course_view::matches(''));
    }
}
