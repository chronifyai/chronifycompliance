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

namespace local_chronifycompliance\data;

use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\data\datasets\progress;

#[\PHPUnit\Framework\Attributes\CoversClass(progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(people::class)]
/**
 * Tests of the progress and people datasets behind the Course progress and User access reports.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\data\datasets\progress
 * @covers \local_chronifycompliance\data\datasets\people
 */
final class learner_datasets_test extends \advanced_testcase {
    /**
     * Rows of the last complete pass, keyed by user id (and course id).
     *
     * @param string $table
     * @param string $datasetid
     * @return array
     */
    private function rows(string $table, string $datasetid): array {
        global $DB;
        $rows = [];
        foreach ($DB->get_records($table, ['pass' => dataset::get_complete_pass($datasetid)]) as $row) {
            $key = $row->userid . (isset($row->courseid) ? '/' . $row->courseid : '');
            $rows[$key . (isset($row->field) ? '/' . $row->field : '')] = $row;
        }
        return $rows;
    }

    /**
     * Progress: one row per learner and course, activities done, completion, access and risk; suspended, ended and
     * deleted enrolments are left out; a learner enrolled twice keeps one row with the earlier date.
     */
    public function test_progress(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $now = time();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'startdate' => $now - 40 * DAYSECS,
            'enddate' => $now + 20 * DAYSECS]);
        $pages = [];
        foreach ([1, 2, 3, 4] as $i) {
            $pages[] = $this->getDataGenerator()->create_module(
                'page',
                ['course' => $course->id],
                ['completion' => COMPLETION_TRACKING_MANUAL]
            );
        }
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $active = $this->getDataGenerator()->create_user();
        $done = $this->getDataGenerator()->create_user();
        $idle = $this->getDataGenerator()->create_user();
        $suspended = $this->getDataGenerator()->create_user();
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $course->id, 'enrol' => 'self']);
        $this->getDataGenerator()->enrol_user($active->id, $course->id, 'student', 'manual', $now - 30 * DAYSECS);
        $this->getDataGenerator()->enrol_user($active->id, $course->id, 'student', 'self', $now - 35 * DAYSECS);
        $this->getDataGenerator()->enrol_user($done->id, $course->id, 'student', 'manual', $now - 30 * DAYSECS);
        $this->getDataGenerator()->enrol_user($idle->id, $course->id, 'student', 'manual', $now - 30 * DAYSECS);
        $this->getDataGenerator()->enrol_user($suspended->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);

        foreach ([0, 1] as $i) {
            $DB->insert_record('course_modules_completion', ['coursemoduleid' => $pages[$i]->cmid, 'userid' => $active->id,
                'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $now - DAYSECS]);
        }
        $DB->insert_record('course_modules_completion', ['coursemoduleid' => $pages[2]->cmid, 'userid' => $active->id,
            'completionstate' => COMPLETION_INCOMPLETE, 'timemodified' => $now - 2 * DAYSECS]);
        foreach ([[$active, 1], [$done, 5]] as [$user, $days]) {
            $DB->insert_record('user_lastaccess', ['userid' => $user->id, 'courseid' => $course->id,
                'timeaccess' => $now - $days * DAYSECS]);
        }
        $DB->insert_record('course_completions', ['userid' => $done->id, 'course' => $course->id,
            'timeenrolled' => $now - 30 * DAYSECS, 'timecompleted' => $now - 5 * DAYSECS, 'reaggregate' => 0]);

        // Small batches: the two enrolments of one learner fall into different batches.
        $outcome = refresher::refresh(new progress(), ['pace' => 0, 'batchsize' => 1]);
        $this->assertSame(refresher::RESULT_DONE, $outcome->result);
        $rows = $this->rows(progress::TABLE, 'progress');
        $this->assertCount(3, $rows, 'The suspended enrolment is left out');

        $a = $rows[$active->id . '/' . $course->id];
        $this->assertEquals($now - 35 * DAYSECS, $a->timeenrolled, 'The earlier of the two enrolments');
        $this->assertSame([2, 4, 50], [(int) $a->done, (int) $a->total, (int) $a->progress]);
        $this->assertEquals($now - DAYSECS, $a->lastaccess);
        $this->assertEquals($now - DAYSECS, $a->lastactivity, 'Latest completion change, done or not');
        $this->assertNotNull($a->risk);

        $d = $rows[$done->id . '/' . $course->id];
        $this->assertSame(100, (int) $d->progress);
        $this->assertNull($d->risk, 'Completed enrolments have no risk score');

        $i = $rows[$idle->id . '/' . $course->id];
        $this->assertSame([0, 0], [(int) $i->progress, (int) $i->lastaccess]);
        $this->assertGreaterThan((int) $a->risk, (int) $i->risk, 'Never started scores higher than an active learner');
        $this->assertGreaterThanOrEqual(70, (int) $i->risk);

        // Course and user deletion remove rows.
        (new progress())->delete_user($idle->id);
        $this->assertCount(2, $this->rows(progress::TABLE, 'progress'));
        delete_course($course, false);
        $this->assertCount(0, $this->rows(progress::TABLE, 'progress'), 'Removed with the course');
    }

    /**
     * People: accounts with access dates and courses, standard and custom profile field values; the guest and deleted
     * accounts are left out; a second pass replaces the first.
     */
    public function test_people(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $now = time();
        $course = $this->getDataGenerator()->create_course();
        $category = $DB->insert_record('user_info_category', ['name' => 'Membership', 'sortorder' => 1]);
        $menu = $DB->insert_record('user_info_field', ['shortname' => 'chapter', 'name' => 'Chapter', 'datatype' => 'menu',
            'categoryid' => $category, 'param1' => "Germany Chapter\nParis Chapter", 'description' => '']);
        $area = $DB->insert_record('user_info_field', ['shortname' => 'notes', 'name' => 'Notes', 'datatype' => 'textarea',
            'categoryid' => $category, 'description' => '']);
        $box = $DB->insert_record('user_info_field', ['shortname' => 'mentor', 'name' => 'Mentor', 'datatype' => 'checkbox',
            'categoryid' => $category, 'description' => '']);

        $anna = $this->getDataGenerator()->create_user(['city' => 'Berlin', 'country' => 'DE', 'department' => '',
            'lastaccess' => $now - DAYSECS]);
        $ben = $this->getDataGenerator()->create_user(['city' => ' ', 'country' => 'FR', 'lastaccess' => 0]);
        $gone = $this->getDataGenerator()->create_user();
        delete_user($gone);
        $this->getDataGenerator()->enrol_user($anna->id, $course->id);
        $DB->insert_record('user_info_data', ['userid' => $anna->id, 'fieldid' => $menu, 'data' => 'Germany Chapter']);
        $DB->insert_record('user_info_data', ['userid' => $anna->id, 'fieldid' => $area,
            'data' => '<p>Leads the <b>spring</b>  cohort</p>']);
        $DB->insert_record('user_info_data', ['userid' => $anna->id, 'fieldid' => $box, 'data' => '1']);
        $DB->insert_record('user_info_data', ['userid' => $ben->id, 'fieldid' => $menu, 'data' => 'Paris Chapter']);

        refresher::refresh(new people(), ['pace' => 0, 'batchsize' => 2]);
        $people = $this->rows(people::TABLE, 'people');
        $this->assertArrayHasKey($anna->id, $people);
        $this->assertArrayHasKey($ben->id, $people);
        $this->assertArrayNotHasKey($gone->id, $people, 'Deleted accounts are left out');
        $this->assertArrayNotHasKey($CFG->siteguest, $people, 'The guest is left out');
        $this->assertSame(1, (int) $people[$anna->id]->courses);
        $this->assertEquals($now - DAYSECS, $people[$anna->id]->lastaccess);
        $this->assertSame(0, (int) $people[$ben->id]->lastaccess);

        $fields = $this->rows(people::TABLE_FIELDS, 'people');
        $this->assertSame('Berlin', $fields[$anna->id . '/city']->value);
        $this->assertSame('DE', $fields[$anna->id . '/country']->value);
        $this->assertArrayNotHasKey($anna->id . '/department', $fields, 'Empty values are not stored');
        $this->assertArrayNotHasKey($ben->id . '/city', $fields, 'Blank values are not stored');
        $this->assertSame('Germany Chapter', $fields[$anna->id . '/profile_field_chapter']->value);
        $this->assertSame('Leads the spring cohort', $fields[$anna->id . '/profile_field_notes']->value);
        $this->assertSame('1', $fields[$anna->id . '/profile_field_mentor']->value);
        $this->assertSame('Paris Chapter', $fields[$ben->id . '/profile_field_chapter']->value);

        // A second pass replaces the first.
        $DB->set_field('user_info_data', 'data', 'Paris Chapter', ['userid' => $anna->id, 'fieldid' => $menu]);
        $this->waitForSecond();
        refresher::refresh(new people(), ['pace' => 0]);
        $fields = $this->rows(people::TABLE_FIELDS, 'people');
        $this->assertSame('Paris Chapter', $fields[$anna->id . '/profile_field_chapter']->value);
        $this->assertSame(0, $DB->count_records_select(people::TABLE, 'pass <> ?', [dataset::get_complete_pass('people')]));

        (new people())->delete_user($anna->id);
        $this->assertArrayNotHasKey($anna->id, $this->rows(people::TABLE, 'people'));
        $this->assertSame(0, $DB->count_records(people::TABLE_FIELDS, ['userid' => $anna->id]));
    }
}
