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

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\output\course_view;

#[\PHPUnit\Framework\Attributes\CoversClass(launch::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(timeline::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\check\completion\readyenrolment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\check\completion\readyduedates::class)]
/**
 * Tests for the course report's Ready to launch, Health and Timeline, and the self enrolment and due date checks.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\course\launch
 * @covers     \local_chronifycompliance\course\timeline
 * @covers     \local_chronifycompliance\check\completion\readyenrolment
 * @covers     \local_chronifycompliance\check\completion\readyduedates
 */
final class launch_test extends \advanced_testcase {
    /**
     * Create a demo scenario course.
     *
     * @param string $id
     * @return \stdClass
     */
    private function scenario(string $id): \stdClass {
        $class = '\\local_chronifycompliance\\tests\\demo\\scenario\\' . $id;
        $category = $this->getDataGenerator()->create_category();
        return (new $class())->create($this->getDataGenerator(), (int) $category->id);
    }

    /**
     * Ids of the checks with findings in a course.
     *
     * @param \stdClass $course
     * @return string[]
     */
    private function checks(\stdClass $course): array {
        return array_values(array_unique(array_map(
            fn($f) => $f->checkid,
            course_auditor::audit((int) $course->id, false)->findings
        )));
    }

    /**
     * Self enrolment that closes before the start, or opens after it, is reported; a window around the start is not.
     */
    public function test_readyenrolment(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->scenario('readyenrolment');
        $this->assertSame(['readyenrolment'], $this->checks($course));
        $instance = $DB->get_record_select(
            'enrol',
            "courseid = :courseid AND enrol = 'self' AND enrolenddate > 0",
            ['courseid' => $course->id]
        );
        $DB->update_record('enrol', (object) ['id' => $instance->id, 'enrolstartdate' => (int) $course->startdate + DAYSECS,
            'enrolenddate' => 0]);
        $findings = course_auditor::audit((int) $course->id, false)->findings;
        $this->assertSame('check:readyenrolment:opens', reset($findings)->messagekey);
        $DB->update_record('enrol', (object) ['id' => $instance->id, 'enrolstartdate' => 0,
            'enrolenddate' => (int) $course->startdate + 5 * DAYSECS]);
        $this->assertSame([], $this->checks($course));
        // A course that already started is not checked.
        $DB->set_field('course', 'startdate', time() - DAYSECS, ['id' => $course->id]);
        $DB->update_record('enrol', (object) ['id' => $instance->id, 'enrolenddate' => time() - 2 * DAYSECS]);
        $this->assertNotContains('readyenrolment', $this->checks($course));
    }

    /**
     * An assignment due after the end, or a quiz closing before the start, is reported; one inside the dates is not.
     */
    public function test_readyduedates(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->scenario('readyduedates');
        $findings = course_auditor::audit((int) $course->id, false)->findings;
        $this->assertSame(['readyduedates'], array_values(array_unique(array_map(fn($f) => $f->checkid, $findings))));
        $this->assertCount(1, $findings);
        $this->assertSame('check:readyduedates:after', reset($findings)->messagekey);
        $this->assertNotNull(reset($findings)->cmid);
        $DB->set_field('assign', 'duedate', (int) $course->startdate + DAYSECS, ['course' => $course->id]);
        $this->getDataGenerator()->create_module('quiz', ['course' => $course->id,
            'timeclose' => (int) $course->startdate - DAYSECS]);
        rebuild_course_cache((int) $course->id, true);
        $findings = course_auditor::audit((int) $course->id, false)->findings;
        $this->assertCount(1, $findings);
        $this->assertSame('check:readyduedates:before', reset($findings)->messagekey);
    }

    /**
     * Ready to launch lists the not ready items first, with the stored due date finding, and drives the headline.
     */
    public function test_launch(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->scenario('readyduedates');
        course_auditor::audit((int) $course->id);
        $items = launch::items($course);
        $this->assertSame('notready', $items[0]['state']);
        $this->assertSame('readyduedates', $items[0]['item']);
        $this->assertSame(['ready'], array_values(array_unique(array_column(array_slice($items, 1), 'state'))));

        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $view = new course_view($course);
        $this->assertStringEndsWith('1 thing needs fixing before then.', $view->headline('Demo'));
        $html = $PAGE->get_renderer('local_chronifycompliance')->render($view);
        $this->assertStringContainsString('data-region="course-launch"', $html);
        $this->assertStringNotContainsString('data-region="course-steps"', $html);
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(new course_view($course, 'health'));
        $this->assertStringContainsString('data-region="course-problems"', $html);
        $this->assertStringContainsString('Due date outside the dates of a course starting soon', $html);
    }

    /**
     * The timeline groups completions and enrolments by day, keeps the chosen kinds and is newest first.
     */
    public function test_timeline(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1]);
        $now = time();
        foreach ([1, 2, 3] as $i) {
            $user = $gen->create_user();
            $gen->enrol_user($user->id, $course->id, 'student', 'manual', $now - 20 * DAYSECS);
            if ($i === 1) {
                $DB->insert_record('course_completions', ['course' => $course->id, 'userid' => $user->id,
                    'timeenrolled' => $now - 20 * DAYSECS, 'timestarted' => 0, 'timecompleted' => $now - 2 * DAYSECS,
                    'reaggregate' => 0]);
            }
        }
        $DB->insert_record('local_chronifycompliance_cchange', ['courseid' => $course->id, 'userid' => 2,
            'target' => 'module', 'action' => 'updated', 'cmid' => 0, 'objectid' => 1, 'modname' => 'scorm',
            'name' => 'Module 3', 'timecreated' => $now - 5 * DAYSECS]);
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        foreach (['people', 'progress'] as $id) {
            $dataset = \local_chronifycompliance\data\dataset_registry::get_dataset($id);
            \local_chronifycompliance\data\refresher::reset($dataset);
            do {
                $outcome = \local_chronifycompliance\data\refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === \local_chronifycompliance\data\refresher::RESULT_MORE);
        }
        $events = timeline::events($course, 90, timeline::KINDS);
        $this->assertSame(['completed', 'edit', 'enrolled'], array_column($events, 'type'));
        $this->assertSame(3, $events[2]['count']);
        $this->assertSame(['edit'], array_column(timeline::events($course, 90, [timeline::TEACHER]), 'type'));
        $this->assertSame(['completed', 'edit'], array_column(timeline::events($course, 7, timeline::KINDS), 'type'));

        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(new course_view(
            $course,
            'timeline',
            '',
            0,
            30,
            [timeline::TEACHER]
        ));
        $this->assertStringContainsString('Changed Module 3', $html);
        $this->assertStringNotContainsString('learners enrolled', $html);
    }
}
