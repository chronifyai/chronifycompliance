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

use local_chronifycompliance\content\finder;
use local_chronifycompliance\fix\fixer;
use local_chronifycompliance\notify\registry;

#[\PHPUnit\Framework\Attributes\CoversClass(suggest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\fix\activity_reset::class)]
/**
 * Tests for Suggested for learners (an activity changed after an overdue learner's result: reset it, with undo), the
 * content notifications and the timeline's content and nudge events.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\course\suggest
 * @covers     \local_chronifycompliance\fix\activity_reset
 */
final class suggest_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $learner;
    /** @var \stdClass */
    private \stdClass $quiz;
    /** @var int */
    private int $now;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        registry::reset();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['fullname' => 'Fire safety', 'enablecompletion' => 1]);
        $this->learner = $gen->create_user(['firstname' => 'Omar', 'lastname' => 'Haddad']);
        $gen->enrol_user($this->learner->id, $this->course->id, 'student');
        $this->quiz = $gen->create_module('quiz', ['course' => $this->course->id, 'name' => 'Module 2 check',
            'completion' => COMPLETION_TRACKING_MANUAL]);
        foreach (['overdue', 'progress', 'grading', 'certifications'] as $dataset) {
            set_config('pass_' . $dataset, 1, 'local_chronifycompliance');
        }
        $this->now = make_timestamp(2026, 12, 7, 9);
        $DB->insert_record('local_chronifycompliance_odue', ['pass' => 1, 'courseid' => $this->course->id,
            'userid' => $this->learner->id, 'kind' => 'required', 'name' => 'Fire safety', 'due' => $this->now - 16 * DAYSECS,
            'timecompleted' => 0, 'progress' => 88, 'lastaccess' => 0]);
        $DB->insert_record('local_chronifycompliance_progress', ['pass' => 1, 'userid' => $this->learner->id,
            'courseid' => $this->course->id, 'timeenrolled' => $this->now - 60 * DAYSECS, 'timecompleted' => 0, 'done' => 7,
            'total' => 8, 'progress' => 88, 'lastaccess' => $this->now - DAYSECS, 'lastactivity' => 0]);
        // A failed result, then the activity changed.
        $DB->insert_record('course_modules_completion', ['coursemoduleid' => $this->quiz->cmid,
            'userid' => $this->learner->id, 'completionstate' => COMPLETION_COMPLETE_FAIL,
            'timemodified' => $this->now - 10 * DAYSECS]);
        $DB->insert_record('local_chronifycompliance_cchange', ['courseid' => $this->course->id, 'userid' => 2,
            'target' => 'module', 'action' => 'updated', 'cmid' => $this->quiz->cmid, 'objectid' => $this->quiz->id,
            'modname' => 'quiz', 'name' => 'Module 2 check', 'timecreated' => $this->now - 6 * DAYSECS]);
    }

    public function test_activity_suggestion_reset_and_undo(): void {
        global $DB;
        $list = suggest::for_course((int) $this->course->id, $this->now);
        $this->assertCount(1, $list);
        $s = $list[0];
        $this->assertSame(suggest::ACTIVITY, $s->kind);
        $this->assertSame((int) $this->quiz->cmid, $s->cmid);
        $this->assertSame(88, $s->done);
        $words = suggest::words($s, $this->learner);
        $this->assertSame('Reset Module 2 check so they can take the new version', $words['what']);
        $this->assertStringContainsString('7 of 8 activities done', $words['why'][0]);
        $this->assertCount(1, suggest::for_user((int) $this->learner->id, $this->now));

        // A result after the change is not suggested.
        $DB->set_field('course_modules_completion', 'timemodified', $this->now - DAYSECS);
        $this->assertSame([], suggest::for_course((int) $this->course->id, $this->now));
        $DB->set_field('course_modules_completion', 'timemodified', $this->now - 10 * DAYSECS);

        $fixlogid = suggest::apply($s, 2);
        $this->assertNotNull($fixlogid);
        $this->assertFalse($DB->record_exists('course_modules_completion', ['coursemoduleid' => $this->quiz->cmid,
            'userid' => $this->learner->id]));
        $result = fixer::undo($fixlogid, 2);
        $this->assertTrue($result->success);
        $this->assertEquals(COMPLETION_COMPLETE_FAIL, $DB->get_field(
            'course_modules_completion',
            'completionstate',
            ['coursemoduleid' => $this->quiz->cmid, 'userid' => $this->learner->id]
        ));
    }

    public function test_content_notifications_and_timeline(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_chronifycompliance_gteacher', ['pass' => 1, 'courseid' => $this->course->id,
            'teacherid' => $teacher->id, 'learners' => 1, 'lastaccess' => 0]);
        $DB->insert_record(finder::TABLE, ['courseid' => $this->course->id, 'cmid' => $this->quiz->cmid,
            'kind' => finder::TROUBLE, 'itemid' => $this->quiz->cmid, 'name' => 'Module 2 check', 'value' => 31, 'base' => 12,
            'learners' => 40, 'facts' => json_encode(['then' => 12]), 'timecreated' => $this->now - HOURSECS]);
        $n = registry::get('contentteacher');
        $items = $n->find(registry::rule($n)->settings, $this->now);
        $this->assertCount(1, $items);
        $this->assertSame([(int) $teacher->id], $items[0]->userids);
        $this->assertStringContainsString('Module 2 check: learners leave here', $items[0]->a['finding']);
        $admin = registry::get('contentadmin');
        $items = $admin->find(registry::rule($admin)->settings, $this->now);
        $this->assertSame(1, $items[0]->a['count']);

        $DB->insert_record('local_chronifycompliance_seqin', ['seqkey' => 'stuck', 'courseid' => $this->course->id,
            'userid' => $this->learner->id, 'anchor' => 0, 'step' => 1, 'facts' => '{}', 'timejoined' => $this->now - DAYSECS,
            'timestep' => $this->now - DAYSECS, 'timestopped' => $this->now - HOURSECS, 'reason' => 'moved']);
        $events = timeline::events($this->course, 7, [timeline::MESSAGES], $this->now);
        $this->assertSame(['content', 'nudge'], array_column($events, 'type'));
        $this->assertSame(1, $events[1]['extra']['moved']);
    }
}
