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

namespace local_chronifycompliance\plan;

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\local\scope;
use local_chronifycompliance\output\plan_view;
use local_chronifycompliance\tests\demo\seeder;

/**
 * Tests of My plan: adding tasks from problems, answers and by hand, tasks that close when their problems are gone,
 * who may change a task, the tabs and keeping tasks.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\plan\tasks
 * @covers \local_chronifycompliance\output\plan_view
 */
final class tasks_test extends \advanced_testcase {
    /**
     * A demo course with an open problem Fix it for me can fix.
     *
     * @return finding
     */
    private function problem(): finding {
        $this->resetAfterTest();
        $this->setAdminUser();
        $courseid = seeder::seed(['requireddeleted'])['requireddeleted'];
        course_auditor::audit($courseid, true);
        foreach (finding_store::get_course_findings($courseid) as $f) {
            if ($f->fixable) {
                return $f;
            }
        }
        $this->fail('The demo course has no problem Fix it for me can fix.');
    }

    public function test_task_from_a_problem_closes_when_it_is_gone(): void {
        global $DB, $USER;
        $f = $this->problem();
        $scope = scope::for_user();
        $now = time();
        [$id, $new] = tasks::add(tasks::from_finding((int) $f->id, $scope), (int) $USER->id, $now);
        $this->assertTrue($new);
        // The same problem is not added twice while its task is open.
        $this->assertSame([$id, false], tasks::add(tasks::from_finding((int) $f->id, $scope), (int) $USER->id, $now));
        $task = $DB->get_record(tasks::TABLE, ['id' => $id]);
        $this->assertSame(
            [(int) $f->courseid, tasks::FROM_FINDING, (string) $f->id, tasks::TODO],
            [(int) $task->courseid, $task->source, $task->findings, $task->status]
        );
        $this->assertSame($now + tasks::DUE_DAYS * DAYSECS, (int) $task->duedate);
        $this->assertSame(1, tasks::open_count((int) $USER->id));

        // While the problem is open nothing closes.
        $this->assertSame(0, tasks::close_gone(tasks::BY_SCAN, $now));
        // Fix it for me fixes it: the task closes, saying so, and stays on the Open tab for a week.
        \local_chronifycompliance\fix\fixer::apply((int) $f->id, [], (int) $USER->id);
        $task = $DB->get_record(tasks::TABLE, ['id' => $id]);
        $this->assertSame([tasks::DONE, tasks::BY_FIX], [$task->status, $task->closedhow]);
        $this->assertSame(0, tasks::open_count((int) $USER->id));
        $this->assertSame([$id], array_map(fn($t) => (int) $t->id, tasks::list('open', (int) $USER->id, $scope)));
        $this->assertSame([], tasks::list('open', (int) $USER->id, $scope, time() + 8 * DAYSECS));
        $this->assertCount(1, tasks::list('done', (int) $USER->id, $scope));

        // The course timeline shows it.
        $events = \local_chronifycompliance\course\timeline::events(
            get_course((int) $f->courseid),
            30,
            [\local_chronifycompliance\course\timeline::MESSAGES]
        );
        $this->assertContains('task', array_column($events, 'type'));

        // Closed tasks are kept for a year.
        $this->assertSame(0, tasks::cleanup(time()));
        $this->assertSame(1, tasks::cleanup(time() + (tasks::KEEP_DAYS + 1) * DAYSECS));
    }

    public function test_status_and_who_may_change_it(): void {
        global $USER;
        $f = $this->problem();
        $admin = (int) $USER->id;
        $gen = $this->getDataGenerator();
        $other = $gen->create_course();
        $teacher = $gen->create_and_enrol($other, 'editingteacher');
        [$id] = tasks::add(['title' => 'Check the quiz', 'userid' => (int) $teacher->id, 'courseid' => $other->id], $admin);
        [$mine] = tasks::add(['title' => 'Mine'], $admin);

        tasks::set_status($id, tasks::DOING, $admin, scope::for_user());
        // A teacher may change their own task, not another person's.
        $role = $gen->create_role();
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance()->id, true);
        role_assign($role, $teacher->id, \context_course::instance($other->id));
        scope::reset();
        $this->setUser($teacher);
        $scope = scope::for_user();
        tasks::set_status($id, tasks::DONE, (int) $teacher->id, $scope);
        try {
            tasks::set_status($mine, tasks::DONE, (int) $teacher->id, $scope);
            $this->fail('A task of someone else was changed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('plan:notfound', $e->errorcode);
        }
        // Closed by the person: Done tab, not the Open tab.
        $this->assertSame([], tasks::list('open', (int) $teacher->id, $scope));
        $this->assertCount(1, tasks::list('done', (int) $teacher->id, $scope));
        // A teacher cannot add a task from a problem outside their courses.
        try {
            tasks::from_finding((int) $f->id, $scope);
            $this->fail('A problem outside the teacher\'s courses was added.');
        } catch (\moodle_exception $e) {
            $this->assertSame('plan:notfound', $e->errorcode);
        }

        // The administrator sees the teacher's task under My team.
        $this->setAdminUser();
        scope::reset();
        $counts = tasks::counts($admin, scope::for_user());
        $this->assertSame([1, 0, 0], [$counts['open'], $counts['team'], $counts['done']]);
        $this->assertCount(1, tasks::list('team', $admin, scope::for_user()));

        // The page shows the tabs and rows.
        $data = (new plan_view($admin, 'open', scope::for_user()))->export_for_template(
            new \renderer_base(new \moodle_page(), null)
        );
        $this->assertSame(['Mine'], array_column($data['rows'], 'title'));
        $this->assertSame(get_string('plan:from:you', 'local_chronifycompliance'), $data['rows'][0]['from']);
        $this->assertSame('1 thing to do this week', $data['heading']);
        $this->assertCount(3, $data['tabs']);
    }

    public function test_task_from_a_fix_plan_of_chronify(): void {
        global $DB, $USER;
        $f = $this->problem();
        $conv = $DB->insert_record(\local_chronifycompliance\ai\chat::CONV, ['userid' => $USER->id, 'title' => 'x',
            'timecreated' => time(), 'timemodified' => time()]);
        $msg = $DB->insert_record(\local_chronifycompliance\ai\chat::MSG, ['convid' => $conv, 'userid' => $USER->id,
            'role' => 'assistant', 'text' => 'Plan', 'status' => 'ok', 'timecreated' => time(),
            'blocks' => json_encode(['plan' => ['title' => 'Fix the deleted activity', 'fix' => [(int) $f->id],
                'finding' => (int) $f->id, 'check' => $f->checkid, 'steps' => ['Fix it.']]])]);
        $data = tasks::from_message($msg, (int) $USER->id);
        $this->assertSame(
            [tasks::FROM_PLAN, [(int) $f->id], (int) $f->courseid],
            [$data['source'], $data['findings'], $data['courseid']]
        );
        $this->assertNotEmpty($data['sourcename']);
        // Someone else's chat is not theirs to add from.
        $this->expectException(\moodle_exception::class);
        tasks::from_message($msg, (int) $USER->id + 1000);
    }
}
