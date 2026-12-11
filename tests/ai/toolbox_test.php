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

namespace local_chronifycompliance\ai;

use local_chronifycompliance\local\scope;
use local_chronifycompliance\tests\demo\seeder;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(toolbox::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tool::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(result::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(context::class)]
/**
 * Tests of the tools Chronify reads the site with.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\toolbox
 * @covers \local_chronifycompliance\ai\tool
 * @covers \local_chronifycompliance\ai\result
 * @covers \local_chronifycompliance\ai\context
 */
final class toolbox_test extends \advanced_testcase {
    /**
     * The demo site: audited demo courses, failing site checks, required training, a renewal and two people.
     *
     * @return array course (id), other (a second course id), learner (\stdClass), teacher (\stdClass)
     */
    private function demo(): array {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $courses = array_values(seeder::seed(['nocriteria', 'trackingoff']));
        foreach ($courses as $courseid) {
            \local_chronifycompliance\check\course_auditor::audit((int) $courseid);
        }
        $gen = $this->getDataGenerator();
        foreach (['cronstale', 'adminmfa'] as $id) {
            site_scenario::get_all()[$id]->fail($gen);
        }
        \local_chronifycompliance\check\site_auditor::audit(true);
        $course = get_course($courses[0]);
        $learner = $gen->create_and_enrol($course, 'student', ['firstname' => 'Maria', 'lastname' => 'Lopez']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher', ['firstname' => 'Sam', 'lastname' => 'Patel']);
        \local_chronifycompliance\local\renewals::set([$course->id => 12]);
        \local_chronifycompliance\local\required::set([$course->id => ['days' => 30, 'date' => 0, 'cohortid' => 0]]);
        foreach (['progress', 'overdue', 'grading'] as $dataset) {
            \local_chronifycompliance\data\refresher::refresh(
                \local_chronifycompliance\data\dataset_registry::get_dataset($dataset),
                ['pace' => 0]
            );
        }
        \local_chronifycompliance\plugins\installed::set_demo([
            ['component' => 'block_configurable_reports', 'name' => 'Configurable Reports', 'version' => 2024051300,
                'release' => '4.1.0'],
        ]);
        return ['course' => (int) $course->id, 'other' => (int) $courses[1], 'learner' => $learner, 'teacher' => $teacher];
    }

    /**
     * A teacher of one course, with the plugin's teacher capability.
     *
     * @param \stdClass $teacher
     * @param int $courseid
     */
    private function as_teacher(\stdClass $teacher, int $courseid): void {
        $role = $this->getDataGenerator()->create_role();
        assign_capability('local/chronifycompliance:viewcoursereport', CAP_ALLOW, $role, \context_system::instance()->id, true);
        role_assign($role, $teacher->id, \context_course::instance($courseid));
        scope::reset();
        $this->setUser($teacher);
    }

    public function test_definitions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $all = toolbox::all();
        $this->assertCount(29, $all);
        foreach ($all as $name => $tool) {
            $def = $tool->definition();
            $this->assertSame($name, $def['name']);
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $name);
            $this->assertGreaterThan(60, strlen($def['description']), $name);
            $this->assertStringNotContainsString("\u{2014}", $def['description'], $name);
            $this->assertStringNotContainsString("\u{2013}", $def['description'], $name);
            $this->assertSame('object', $def['input_schema']['type']);
            // The schema must survive JSON: providers receive it encoded.
            $this->assertNotFalse(json_encode($def));
        }
        $this->assertCount(29, toolbox::definitions(context::current()));
    }

    public function test_clean_arguments(): void {
        $tool = toolbox::all()['course_timeline'];
        $this->assertSame('Missing course.', toolbox::clean($tool, []));
        $this->assertSame('course must be a whole number.', toolbox::clean($tool, ['course' => 'abc']));
        $this->assertSame('course is out of range.', toolbox::clean($tool, ['course' => 0]));
        $this->assertStringStartsWith('days must be one of', toolbox::clean($tool, ['course' => 5, 'days' => 14]));
        $this->assertSame(['course' => 5, 'days' => 30], toolbox::clean($tool, ['course' => '5', 'days' => 30, 'other' => 1]));
        $this->resetAfterTest();
        $this->setAdminUser();
        $result = toolbox::call('no_such_tool', [], context::current());
        $this->assertSame(result::ERROR, $result->status);
        $this->assertSame(result::ERROR, toolbox::call('course_summary', [], context::current())->status);
    }

    public function test_every_tool_reads_the_demo_site(): void {
        $d = $this->demo();
        $context = context::current();
        $findings = toolbox::call('list_findings', [], $context);
        $this->assertSame(result::OK, $findings->status);
        $this->assertNotEmpty($findings->rows);
        $args = [
            'score_history' => ['part' => 'overall'],
            'find_course' => ['words' => ''],
            'find_person' => ['words' => 'Lopez'],
            'person_summary' => ['person' => $d['learner']->id],
            'run_report' => ['report' => 'courseprogress', 'period' => 30],
            'finding_detail' => ['finding' => $findings->rows[0]['finding_id']],
            'search_help' => ['words' => 'undo a fix'],
            'ask_pool' => ['question' => 'who is overdue on required training'],
        ];
        foreach (toolbox::all() as $name => $tool) {
            if (in_array($name, chat::ASKS, true)) {
                // Reads only after the person allows it, in the chat (reads_test).
                continue;
            }
            $call = $args[$name] ?? [];
            if (isset($tool->parameters()['course'])) {
                $call += ['course' => $d['course']];
            }
            $result = toolbox::call($name, $call, $context);
            $this->assertSame(result::OK, $result->status, $name . ': ' . $result->message);
            $json = json_encode($result->to_array());
            $this->assertNotFalse($json, $name);
            $this->assertStringNotContainsString('@example.com', $json, $name . ' must not send emails');
            $this->assertLessThanOrEqual(result::MAX_ROWS, count($result->rows), $name);
        }
        $person = toolbox::call('find_person', ['words' => 'Lopez'], $context);
        $this->assertSame('Maria Lopez', $person->rows[0]['person']);
        $summary = toolbox::call('course_summary', ['course' => $d['course']], $context);
        $this->assertSame($d['course'], $summary->figures['course_id']);
        $this->assertNotEmpty($summary->sources);
    }

    public function test_teacher_sees_only_their_course(): void {
        $d = $this->demo();
        $this->as_teacher($d['teacher'], $d['course']);
        $context = context::current();
        $this->assertSame(result::OK, toolbox::call('course_summary', ['course' => $d['course']], $context)->status);
        $this->assertSame(result::UNAVAILABLE, toolbox::call('course_summary', ['course' => $d['other']], $context)->status);
        $this->assertSame(result::UNAVAILABLE, toolbox::call('site_overview', [], $context)->status);
        $this->assertSame(result::UNAVAILABLE, toolbox::call('frameworks', [], $context)->status);
        $names = array_column(toolbox::definitions($context), 'name');
        $this->assertNotContains('site_overview', $names);
        $this->assertContains('course_learners', $names);
        $courses = toolbox::call('find_course', [], $context);
        $this->assertSame([$d['course']], array_column($courses->rows, 'course_id'));
        $findings = toolbox::call('list_findings', [], $context);
        $this->assertNotContains('Site', array_column($findings->rows, 'course'));
        $outsider = $this->getDataGenerator()->create_user(['firstname' => 'Nora', 'lastname' => 'Outside']);
        $this->assertSame(result::UNAVAILABLE, toolbox::call('person_summary', ['person' => $outsider->id], $context)->status);
        $this->assertSame([], toolbox::call('find_person', ['words' => 'Outside'], $context)->rows);
    }

    public function test_names_withheld(): void {
        $d = $this->demo();
        $context = context::current(null, false);
        $result = toolbox::call('find_person', ['words' => 'Lopez'], $context);
        $this->assertSame('Person 1', $result->rows[0]['person']);
        $this->assertStringNotContainsString('Maria', json_encode($result->to_array()));
        $this->assertSame([(int) $d['learner']->id => 'Person 1'], $context->aliases());
        $again = toolbox::call('person_summary', ['person' => $d['learner']->id], $context);
        $this->assertSame('Person 1', $again->figures['person']);
    }

    public function test_result_paging_and_numbers(): void {
        $this->resetAfterTest();
        $rows = array_map(fn($i) => ['n' => $i], range(1, 120));
        $r = (new result())->page($rows, ['page' => 3, 'limit' => 50]);
        $this->assertSame([120, 3, 3], [$r->total, $r->page, $r->pages]);
        $this->assertCount(20, $r->rows);
        $this->assertSame(101, $r->rows[0]['n']);
        $r = (new result())->page($rows, ['limit' => 1000]);
        $this->assertCount(result::MAX_ROWS > 120 ? 120 : result::MAX_ROWS, $r->rows);
        $r = new result();
        $r->figures = ['learners' => 1284, 'note' => 'Down 4 points, 47% done', 'share' => 0.5];
        $this->assertEqualsCanonicalizing([1284.0, 4.0, 47.0, 0.5, 0.0], $r->numbers());
        $this->assertSame(
            ['status' => result::UNAVAILABLE, 'message' => get_string('ai:unavailable', 'local_chronifycompliance')],
            result::unavailable()->to_array()
        );
    }

    public function test_tools_never_write(): void {
        $writes = '/->(insert_record|insert_records|update_record|set_field|set_field_select|delete_records|delete_records_select|'
            . 'execute|import_record|replace_record)\s*\(|\bset_config\s*\(|\bunset_config\s*\(|\bfixer::/';
        $files = array_merge(
            glob(dirname(__DIR__, 2) . '/classes/ai/tools/*.php'),
            glob(dirname(__DIR__, 2) . '/classes/ai/reads/*.php')
        );
        $this->assertCount(29 + 7, $files);
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression($writes, file_get_contents($file), basename($file));
        }
    }

    public function test_tools_run_as_the_asker(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->expectException(\coding_exception::class);
        new context(12345, time());
    }
}
