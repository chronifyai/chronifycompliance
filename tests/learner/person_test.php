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

namespace local_chronifycompliance\learner;

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\required;

#[\PHPUnit\Framework\Attributes\CoversClass(person::class)]
/**
 * Tests for one person across every course (learner report data).
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\learner\person
 */
final class person_test extends \advanced_testcase {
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
     * Learning and teaching courses, statuses, numbers, headline, where they stand and problems.
     */
    public function test_person(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $fire = $gen->create_course(['fullname' => 'Fire safety', 'enablecompletion' => 1]);
        $safe = $gen->create_course(['fullname' => 'Safeguarding', 'enablecompletion' => 1]);
        $done = $gen->create_course(['fullname' => 'Induction', 'enablecompletion' => 1]);
        $teach = $gen->create_course(['fullname' => 'Moving and handling', 'enablecompletion' => 1]);
        $field = $gen->create_custom_profile_field(['datatype' => 'text', 'shortname' => 'jobtitle', 'name' => 'Job title']);
        $user = $gen->create_user(['firstname' => 'Maria', 'lastname' => 'Lopez', 'department' => 'Care services',
            'profile_field_jobtitle' => 'Care assistant']);
        \local_chronifycompliance\report\profile_fields::reset();
        $old = time() - 40 * DAYSECS;
        $gen->enrol_user($user->id, $fire->id, 'student', 'manual', $old);
        $gen->enrol_user($user->id, $safe->id, 'student');
        $gen->enrol_user($user->id, $done->id, 'student');
        $gen->enrol_user($user->id, $teach->id, 'editingteacher');
        $gen->create_and_enrol($teach, 'student');
        $DB->insert_record('course_completions', ['course' => $done->id, 'userid' => $user->id, 'timeenrolled' => $old,
            'timestarted' => $old, 'timecompleted' => time() - DAYSECS, 'reaggregate' => 0]);
        required::set([$fire->id => ['days' => 30]]);
        $DB->insert_record('local_chronifycompliance_finding', ['courseid' => $fire->id, 'cmid' => 0, 'checkid' => 'nocriteria',
            'component' => 'local_chronifycompliance', 'severity' => 3, 'baseseverity' => 3, 'fingerprint' => 'x',
            'status' => 'open', 'messagekey' => 'check:nocriteria:message', 'messageparams' => '{}', 'details' => '{}',
            'fixable' => 0, 'timecreated' => time(), 'timemodified' => time(), 'lastseen' => time(), 'usermodified' => 2]);
        $this->refresh(['people', 'progress', 'grading', 'overdue']);

        $person = new person((int) $user->id);
        $learning = $person->learning();
        $this->assertSame([(int) $fire->id, (int) $safe->id, (int) $done->id], array_keys($learning));
        $this->assertSame(person::OVERDUE, $learning[$fire->id]->status);
        $this->assertTrue($learning[$fire->id]->required);
        $this->assertSame(10, $learning[$fire->id]->overdue);
        $this->assertSame(person::COMPLETED, $learning[$done->id]->status);
        $this->assertSame([(int) $teach->id], array_keys($person->teaching()));
        $this->assertSame(person::UP_TO_DATE, $person->teaching()[$teach->id]->status);
        $this->assertSame(1, $person->teaching()[$teach->id]->learners);

        $n = $person->numbers();
        $this->assertSame([3, 1, 1, 1], [$n->learning, $n->teaching, $n->completed, $n->overdue]);
        $this->assertSame('Maria Lopez has completed 1 of 3 courses. 1 required course is overdue.', $person->headline());
        $this->assertStringStartsWith('Fire safety is 10 days overdue and is required.', $person->standing());
        $this->assertNotSame('', $person->help());

        $profile = $person->profile();
        $values = array_column($profile->fields, 'value', 'label');
        $this->assertSame('Care services', $values['Department']);
        $this->assertSame('Care assistant', $values['Job title']);

        $problems = $person->problems();
        $this->assertCount(1, $problems);
        $this->assertSame('nocriteria', $problems[0]->checkid);

        // The Summary tab renders with the courses, roles, statuses and problems.
        global $PAGE;
        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/person.php');
        $PAGE->set_context(\context_system::instance());
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(
            new \local_chronifycompliance\output\learner_person((int) $user->id, 'summary')
        );
        foreach (
            ['data-region="learner-learning"', 'data-region="learner-teaching"', 'data-status="overdue"',
                'data-role="teacher"', 'Fire safety', 'Moving and handling', 'No completion conditions', 'Care assistant'] as $text
        ) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('[[', $html);
        $search = \local_chronifycompliance\output\learner_person::matches('Lopez');
        $this->assertSame('Maria Lopez', $search[0]['name']);
        $this->assertSame('overdue', $search[0]['status']);

        // Someone who only teaches.
        $teacher = $gen->create_user(['firstname' => 'Tom', 'lastname' => 'Becker']);
        $gen->enrol_user($teacher->id, $teach->id, 'teacher');
        $this->refresh(['progress', 'grading']);
        $headline = (new person((int) $teacher->id))->headline();
        $this->assertSame('Tom Becker teaches 1 course and is not enrolled as a learner.', $headline);
    }
}
