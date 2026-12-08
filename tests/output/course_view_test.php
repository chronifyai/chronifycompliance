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

use local_chronifycompliance\course\summary;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\required;

#[\PHPUnit\Framework\Attributes\CoversClass(course_view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(summary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\learners::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\activities::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\assessment::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\engagement::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\timing::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\training::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\course\teachers::class)]
/**
 * Tests for the course report's header and Summary tab.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\output\course_view
 * @covers     \local_chronifycompliance\course\summary
 * @covers     \local_chronifycompliance\course\learners
 * @covers     \local_chronifycompliance\course\activities
 * @covers     \local_chronifycompliance\course\assessment
 * @covers     \local_chronifycompliance\course\engagement
 * @covers     \local_chronifycompliance\course\timing
 * @covers     \local_chronifycompliance\course\training
 * @covers     \local_chronifycompliance\course\teachers
 */
final class course_view_test extends \advanced_testcase {
    /**
     * Refresh datasets to the end.
     *
     * @param string[] $ids
     */
    private function refresh(array $ids): void {
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        foreach ($ids as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            do {
                $outcome = refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === refresher::RESULT_MORE);
            $this->assertSame(refresher::RESULT_DONE, $outcome->result, $id);
        }
    }

    /**
     * Numbers, headline, next steps, comparison and the rendered Summary tab.
     */
    public function test_summary(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category(['name' => 'Health and safety']);
        $now = time();
        $fire = $gen->create_course(['fullname' => 'Fire safety refresher', 'category' => $category->id,
            'enablecompletion' => 1, 'startdate' => $now - 30 * DAYSECS, 'enddate' => $now + 60 * DAYSECS]);
        $other = $gen->create_course(['fullname' => 'Manual handling', 'category' => $category->id, 'enablecompletion' => 1]);
        $teacher = $gen->create_user(['firstname' => 'Tom', 'lastname' => 'Becker']);
        $gen->enrol_user($teacher->id, $fire->id, 'editingteacher');
        $old = $now - 40 * DAYSECS;
        $learners = [];
        for ($i = 0; $i < 4; $i++) {
            $learners[] = $user = $gen->create_user(['firstname' => 'Learner' . $i, 'lastname' => 'Test']);
            $gen->enrol_user($user->id, $fire->id, 'student', 'manual', $old);
            $gen->enrol_user($user->id, $other->id, 'student', 'manual', $old);
            $DB->insert_record('course_completions', ['course' => $other->id, 'userid' => $user->id, 'timeenrolled' => $old,
                'timestarted' => $old, 'timecompleted' => $now - DAYSECS, 'reaggregate' => 0]);
        }
        $DB->insert_record('course_completions', ['course' => $fire->id, 'userid' => $learners[0]->id, 'timeenrolled' => $old,
            'timestarted' => $old, 'timecompleted' => $now - DAYSECS, 'reaggregate' => 0]);
        required::set([$fire->id => ['days' => 30]]);
        $DB->insert_record('local_chronifycompliance_finding', ['courseid' => $fire->id, 'cmid' => 0, 'checkid' => 'nocriteria',
            'component' => 'local_chronifycompliance', 'severity' => 3, 'baseseverity' => 3, 'fingerprint' => 'x',
            'status' => 'open', 'messagekey' => 'check:nocriteria:message', 'messageparams' => '{}', 'details' => '{}',
            'fixable' => 0, 'timecreated' => $now, 'timemodified' => $now, 'lastseen' => $now, 'usermodified' => 2]);
        $this->refresh(['people', 'progress', 'grading', 'overdue']);

        $this->assertSame(
            ['learners' => 4, 'completed' => 1, 'active' => 0, 'percent' => 25],
            summary::learners((int) $fire->id)
        );
        $this->assertSame(3, summary::overdue((int) $fire->id)['count']);
        $compare = summary::compare($fire);
        $this->assertSame([25, 100, 100, 1], [$compare['percent'], $compare['category'], $compare['site'], $compare['peers']]);
        $forecast = summary::forecast($fire, 4, $now);
        $this->assertSame(95, $forecast['target']);
        $this->assertSame(3, $forecast['needed']);
        $this->assertNotNull($forecast['projected']);

        $this->setAdminUser();
        $view = new course_view($fire);
        $this->assertSame(
            'Fire safety refresher is 25% complete. 3 learners are overdue.',
            $view->headline('Fire safety refresher')
        );
        $steps = $view->steps();
        $this->assertSame(['critical', 'critical'], array_column($steps, 'severity'));
        $this->assertSame('1 critical problem in this course', $steps[0]['text']);
        $this->assertSame('3 learners are overdue on required training', $steps[1]['text']);
        $this->assertTrue($steps[0]['primary']);
        $this->assertSame(['Tom Becker'], course_view::teachers($fire));

        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $fire->id]);
        $PAGE->set_context(\context_course::instance($fire->id));
        $html = $PAGE->get_renderer('local_chronifycompliance')->render($view);
        foreach (
            ['data-region="course-view"', 'data-region="course-steps"', 'What to do next, most urgent first',
                'Compared with similar courses', 'Category median', '1 teacher: Tom Becker', 'Health and safety',
                'data-status="running"'] as $text
        ) {
            $this->assertStringContainsString($text, $html);
        }

        // Learners: the teacher is left out, overdue first, completed last.
        $data = new \local_chronifycompliance\course\learners($fire);
        $counts = $data->counts();
        $this->assertSame(3, $counts['overdue']);
        $this->assertSame(1, $counts['completed']);
        $this->assertSame(4, count($data->all()));
        $all = $data->all();
        $this->assertSame('overdue', reset($all)->status);
        $this->assertSame((int) $learners[0]->id, array_key_last($data->all()));
        $this->assertCount(1, $data->with_status('completed'));
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(new course_view($fire, 'learners', 'overdue'));
        $this->assertStringContainsString('data-region="course-learners"', $html);
        $this->assertStringContainsString('Showing 3 of 3.', $html);
        $this->assertStringContainsString(fullname($learners[1]), $html);
        $this->assertStringNotContainsString(fullname($learners[0]), $html);
        $this->assertStringNotContainsString('Tom Becker</a>', $html);

        // Activities: none read yet.
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(new course_view($fire, 'activities'));
        $this->assertStringContainsString('No activities with learners yet.', $html);
    }

    /**
     * The biggest drop between activities next to each other.
     */
    public function test_biggest_drop(): void {
        $a = fn($name, $percent) => (object) ['name' => $name, 'percent' => $percent];
        $list = [$a('Welcome', 98), $a('Module 1', 94), $a('Module 2', 76), $a('Module 3', 61), $a('Final', 70)];
        $drop = \local_chronifycompliance\course\activities::biggest_drop($list);
        $this->assertSame(['Module 1', 'Module 2', 18], [$drop['from']->name, $drop['to']->name, $drop['points']]);
        $this->assertNull(\local_chronifycompliance\course\activities::biggest_drop([$a('Only', 50)]));
    }

    /**
     * Medians, hours and the empty course.
     */
    public function test_small_parts(): void {
        $this->resetAfterTest();
        $this->assertEquals(0, summary::median([]));
        $this->assertEquals(2, summary::median([3, 1, 2]));
        $this->assertEquals(2.5, summary::median([4, 1, 2, 3]));
        $this->assertSame('2.5 h', course_view::hours(9000));
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Empty']);
        $this->setAdminUser();
        $view = new course_view($course);
        $this->assertSame('Empty has no learners yet.', $view->headline('Empty'));
        $this->assertSame([], $view->steps());
        $this->assertSame(['count' => 0, 'steps' => [], 'top' => null], summary::stuck((int) $course->id));
    }

    /**
     * Question suggestions, grade bands, the weekly trend and the Assessment and Engagement tabs of a course.
     */
    public function test_assessment_and_engagement(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $assessment = \local_chronifycompliance\course\assessment::class;
        $this->assertSame('key', $assessment::suggestion(12, 5));
        $this->assertSame('reversed', $assessment::suggestion(60, -10));
        $this->assertSame('easy', $assessment::suggestion(99, 5));
        $this->assertSame('fair', $assessment::suggestion(41, 35));
        $this->assertSame('', $assessment::suggestion(83, 30));
        $this->assertSame('', $assessment::suggestion(12, null));
        $bands = $assessment::bands([5, 72, 79.9, 80, 100]);
        $this->assertSame([1, 2, 2], [$bands[0], $bands[70], $bands[80]]);
        $engagement = \local_chronifycompliance\course\engagement::class;
        $this->assertSame(5, $engagement::trend([0, 82, 118, 96, 88, 71, 66, 64]));
        $this->assertSame(1, $engagement::trend([96, 88, 71, 66, 70, 64]));
        $this->assertSame(-2, $engagement::trend([5, 4, 6, 8]));
        $this->assertSame(0, $engagement::trend([5, 5]));

        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Fire safety']);
        $user = $gen->create_user();
        $gen->enrol_user($user->id, $course->id, 'student');
        $today = (int) date('Ymd');
        $DB->insert_record('local_chronifycompliance_actday', ['day' => $today, 'userid' => $user->id,
            'courseid' => $course->id, 'events' => 3]);
        $weeks = $engagement::weekly_active((int) $course->id);
        $this->assertCount(13, $weeks);
        $this->assertSame(1, end($weeks)['count']);

        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $renderer = $PAGE->get_renderer('local_chronifycompliance');
        $html = $renderer->render(new course_view($course, 'assessment'));
        foreach (['data-region="course-assignments"', 'No final grades in this course yet.', 'Question analysis'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $html = $renderer->render(new course_view($course, 'engagement'));
        foreach (['Active learners per week', 'Every forum question has an answer.', 'Badges issued'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    /**
     * Time spread and bands, required training figures, teachers and changes, and the three tabs.
     */
    public function test_time_training_teachers(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $timing = \local_chronifycompliance\course\timing::class;
        $this->assertSame(0, $timing::percentile([], 0.1));
        $this->assertSame(1, $timing::percentile([5, 1, 9, 3, 7], 0.1));
        $this->assertSame(9, $timing::percentile([5, 1, 9, 3, 7], 0.9));
        $this->assertSame([1, 1, 0, 0, 0, 0, 1], $timing::bands([600, 2700, 5 * HOURSECS]));

        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['fullname' => 'Fire safety', 'enablecompletion' => 1]);
        $teacher = $gen->create_user(['firstname' => 'Ana', 'lastname' => 'Ruiz']);
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $course->id, 'student', 'manual', $now - 40 * DAYSECS);
        \local_chronifycompliance\local\required::set([$course->id => ['days' => 30]]);
        \local_chronifycompliance\local\renewals::set([$course->id => 12]);
        $DB->insert_record('local_chronifycompliance_cchange', ['courseid' => $course->id, 'userid' => $teacher->id,
            'target' => 'module', 'action' => 'created', 'cmid' => 0, 'objectid' => 1, 'modname' => 'page',
            'name' => 'Welcome', 'timecreated' => $now - DAYSECS]);
        $this->refresh(['people', 'progress', 'grading', 'overdue']);

        $t = \local_chronifycompliance\course\training::figures((int) $course->id);
        $this->assertSame([1, 0, 1, 12], [$t['people'], $t['completed'], $t['overdue'], $t['months']]);
        $this->assertCount(6, \local_chronifycompliance\course\training::lapses((int) $course->id));
        $teachers = \local_chronifycompliance\course\teachers::all((int) $course->id);
        $this->assertSame([(int) $teacher->id], array_map(fn($x) => $x->userid, $teachers));
        $this->assertGreaterThan(0, $teachers[0]->lastedit);
        $changes = \local_chronifycompliance\course\teachers::changes((int) $course->id);
        $this->assertSame('Added Welcome', \local_chronifycompliance\course\teachers::describe($changes[0]));

        set_config('timetracking', 1, 'local_chronifycompliance');
        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $renderer = $PAGE->get_renderer('local_chronifycompliance');
        $this->assertContains('time', course_view::visible_tabs());
        $html = $renderer->render(new course_view($course, 'time'));
        $this->assertStringContainsString('Time to complete', $html);
        $html = $renderer->render(new course_view($course, 'training'));
        foreach (['Everyone enrolled, within 30 days', 'Renewals coming up', '1 year'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $html = $renderer->render(new course_view($course, 'teachers'));
        foreach (['Ana Ruiz', 'Added Welcome', 'data-region="course-changes"'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        set_config('timetracking', 0, 'local_chronifycompliance');
        $this->assertNotContains('time', course_view::visible_tabs());
    }
}
