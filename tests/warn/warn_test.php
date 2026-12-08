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

namespace local_chronifycompliance\warn;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\data\datasets\withdrawals;
use local_chronifycompliance\data\refresher;

#[\PHPUnit\Framework\Attributes\CoversClass(terms::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(measures::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(explainer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(advisors::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(withdrawals::class)]
/**
 * Tests of term dates, the withdrawals dataset, early warnings and their explanations.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\warn\terms
 * @covers \local_chronifycompliance\warn\measures
 * @covers \local_chronifycompliance\warn\explainer
 * @covers \local_chronifycompliance\warn\advisors
 * @covers \local_chronifycompliance\data\datasets\withdrawals
 */
final class warn_test extends \advanced_testcase {
    /**
     * A category's term covers its subcategories; the current term wins over an older one.
     */
    public function test_terms(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $parent = $gen->create_category();
        $child = $gen->create_category(['parent' => $parent->id]);
        $course = $gen->create_course(['category' => $child->id]);
        $now = time();
        terms::save(0, $parent->id, 'Spring', $now - 200 * DAYSECS, $now - 100 * DAYSECS, 2);
        $autumn = terms::save(0, $parent->id, 'Autumn', $now - 14 * DAYSECS, $now + 60 * DAYSECS, 2);
        $this->assertSame($autumn, (int) terms::for_course($course->id, $now)->id);
        $this->assertSame('Spring', terms::for_category($child->id, $now - 150 * DAYSECS)->name);
        $this->assertNull(terms::for_category($child->id, $now - 300 * DAYSECS));
        terms::delete($autumn);
        $this->assertSame('Spring', terms::for_course($course->id, $now)->name);
        $this->expectException(\moodle_exception::class);
        terms::save(0, $parent->id, 'Backwards', $now, $now - 1, 2);
    }

    /**
     * Unenrolments are counted per course, week and week of the enrolment; other log rows only move the mark on.
     */
    public function test_withdrawals(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $DB->delete_records('logstore_standard_log');
        $now = time();
        $base = ['component' => 'core', 'crud' => 'd', 'edulevel' => 0, 'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $course->id, 'userid' => 2, 'courseid' => $course->id,
            'anonymous' => 0, 'origin' => 'web', 'eventname' => withdrawals::EVENT, 'action' => 'deleted',
            'target' => 'user_enrolment', 'objectid' => 1, 'timecreated' => $now];
        foreach ([2, 3, 30] as $days) {
            $DB->insert_record('logstore_standard_log', $base + ['other' => json_encode(['enrol' => 'manual',
                'userenrolment' => ['timestart' => $now - $days * DAYSECS, 'timecreated' => $now - $days * DAYSECS]])]);
        }
        $DB->insert_record('logstore_standard_log', array_merge($base, ['eventname' => '\\core\\event\\course_viewed',
            'other' => null]));
        $dataset = new withdrawals();
        $this->assertSame(refresher::RESULT_DONE, refresher::refresh($dataset, ['pace' => 0])->result);
        $this->assertSame([(int) $course->id => 2], withdrawals::first_week($now - 7 * DAYSECS));
        $this->assertSame(1, (int) $DB->get_field(withdrawals::TABLE, 'count', ['courseid' => $course->id, 'enrolweek' => 4]));
        $state = $DB->get_record(refresher::TABLE, ['dataset' => 'withdrawals']);
        $this->assertSame((int) $DB->get_field_sql('SELECT MAX(id) FROM {logstore_standard_log}'), (int) $state->highwater);
    }

    /**
     * Early warnings per course, what changed since last week, why and the list for advisors.
     */
    public function test_explainer(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category(['name' => 'Nursing']);
        $courses = [];
        foreach (['Nursing practice 1', 'Anatomy', 'Ethics', 'ICT'] as $name) {
            $courses[] = $gen->create_course(['category' => $category->id, 'fullname' => $name, 'shortname' => $name]);
        }
        $pass = 1000;
        set_config('pass_progress', $pass, 'local_chronifycompliance');
        $learners = [];
        // Not started: 9 in the first course, 2, 1 and 1 in the others.
        foreach ([9, 2, 1, 1] as $i => $count) {
            for ($n = 0; $n < $count + 1; $n++) {
                $user = $learners[] = $gen->create_user();
                $started = $n === $count;
                $DB->insert_record(progress::TABLE, ['pass' => $pass, 'userid' => $user->id, 'courseid' => $courses[$i]->id,
                    'timeenrolled' => time() - DAYSECS, 'timecompleted' => 0, 'done' => $started ? 1 : 0,
                    'total' => 5, 'progress' => $started ? 20 : 0, 'lastaccess' => $started ? time() : 0, 'lastactivity' => 0,
                    'risk' => 20]);
            }
        }
        $now = time();
        // Last week 6 had not started in the category.
        $DB->insert_record(measures::TABLE_DAY, ['day' => dataset::day_of($now - 7 * DAYSECS), 'courseid' => $courses[0]->id,
            'learners' => 10, 'notstarted' => 6, 'behind' => 0, 'overdue' => 0]);
        // An advisor for one of the people outside the first course.
        $advisorrole = create_role('Advisor', 'lccadvisor', '');
        assign_capability('local/chronifycompliance:viewadvisees', CAP_ALLOW, $advisorrole, \context_system::instance()->id);
        $advisor = $gen->create_user(['firstname' => 'Mia', 'lastname' => 'Clarke']);
        role_assign($advisorrole, $advisor->id, \context_user::instance($learners[10]->id)->id);

        $pop = new population(['category' => ['value' => (string) $category->id, 'label' => 'Nursing']]);
        $this->assertSame([9, 2, 1, 1], array_values(measures::by_course(measures::NOTSTARTED, $pop)));
        $explainer = new explainer([measures::NOTSTARTED], $pop, $now);
        $tiles = $explainer->tiles();
        $this->assertSame(['13', 'Up from 6', 'red'], [$tiles[0]['value'], $tiles[0]['sub'], $tiles[0]['kind']]);
        $this->assertSame('17', $tiles[1]['value']);
        $cause = $explainer->cause();
        $this->assertSame([(int) $courses[0]->id, 9, 9], [$cause['courseid'], $cause['count'], $cause['times']]);
        $explanation = $explainer->explanation(true, true, new \moodle_url('/'));
        $this->assertStringContainsString('up from 6 last week', $explanation['changed']);
        $this->assertStringContainsString('Nursing practice 1 holds 9 of them, 9 times the median', $explanation['why']);
        $this->assertStringContainsString('Send advisors the other 4.', $explanation['next']);
        $this->assertCount(2, $explanation['actions']);
        $chart = $explainer->chart();
        $this->assertSame(126, $chart['bars'][0]['height']);
        $list = $explainer->advisor_list(0);
        $this->assertSame(4, $list['total']);
        $withadvisor = array_values(array_filter($list['rows'], fn($r) => $r['advisors'] !== ''));
        $this->assertSame('Mia Clarke', $withadvisor[0]['advisors']);
        $grouped = advisors::by_advisor($list['rows']);
        $this->assertSame([(int) $advisor->id], array_keys($grouped));

        // The daily task keeps today's counts per course.
        $this->assertSame(4, measures::note_day($now));
        $this->assertSame(9, (int) $DB->get_field(measures::TABLE_DAY, 'notstarted', ['day' => dataset::day_of($now),
            'courseid' => $courses[0]->id]));
    }
}
