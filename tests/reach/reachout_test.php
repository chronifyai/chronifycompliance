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

namespace local_chronifycompliance\reach;

use local_chronifycompliance\notify\registry;
use local_chronifycompliance\output\reachout_view;

#[\PHPUnit\Framework\Attributes\CoversClass(reachout::class)]
/**
 * Tests for Reach out: up to five per course, most at risk first, teachers left out, contacted and dismissed learners,
 * the Monday notification and the teacher block link.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\reach\reachout
 */
final class reachout_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $teacher;
    /** @var \stdClass[] */
    private array $learners = [];
    /** @var int */
    private int $now;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        registry::reset();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['fullname' => 'Fire safety']);
        $this->teacher = $gen->create_user();
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability(reachout::CAPABILITY, CAP_ALLOW, $role, \context_system::instance()->id);
        foreach (['progress', 'grading'] as $dataset) {
            set_config('pass_' . $dataset, 1, 'local_chronifycompliance');
        }
        $this->now = make_timestamp(2026, 12, 7, 9);
        // Seven learners: risk 90 down to 30, the lower ones last seen longer ago.
        foreach ([90, 80, 75, 60, 50, 45, 30] as $i => $risk) {
            $user = $gen->create_user(['firstname' => 'L' . $i]);
            $gen->enrol_user($user->id, $this->course->id, 'student');
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => 1, 'userid' => $user->id,
                'courseid' => $this->course->id, 'timeenrolled' => $this->now - 30 * DAYSECS, 'timecompleted' => 0,
                'done' => 1, 'total' => 5, 'progress' => 20, 'lastaccess' => $this->now - ($i + 1) * DAYSECS,
                'lastactivity' => 0, 'risk' => $risk, 'reasons' => 'access', 'parts' => json_encode(['access' =>
                ['p' => 30, 'm' => 30, 'f' => ['days' => $i + 2]]]), 'dismissed' => 0]);
            $this->learners[] = $user;
        }
    }

    public function test_five_per_course_most_at_risk_first(): void {
        $list = reachout::get([(int) $this->course->id], false, $this->now)[(int) $this->course->id];
        $this->assertSame(7, $list['learners']);
        $this->assertSame(3, $list['atrisk']);
        $picked = array_map(fn($p) => (int) $p->userid, $list['picked']);
        $this->assertSame(array_map(fn($u) => (int) $u->id, array_slice($this->learners, 0, 5)), $picked);
        $this->assertSame('high', $list['picked'][0]->band);
        $this->assertSame('medium', $list['picked'][3]->band);
        $this->assertSame([(int) $this->course->id], reachout::courses((int) $this->teacher->id));
        $this->assertSame(5, reachout::count_for((int) $this->teacher->id, $this->now));
    }

    public function test_contacted_and_dismissed(): void {
        global $DB;
        $first = (int) $this->learners[0]->id;
        $id = reachout::mark_contacted((int) $this->course->id, $first, (int) $this->teacher->id, $this->now);
        $list = reachout::get([(int) $this->course->id], false, $this->now)[(int) $this->course->id];
        $this->assertNotContains($first, array_map(fn($p) => (int) $p->userid, $list['picked']));
        $this->assertCount(5, $list['picked']);
        // Shown with Show contacted, at the bottom.
        $list = reachout::get([(int) $this->course->id], true, $this->now)[(int) $this->course->id];
        $last = end($list['picked']);
        $this->assertSame($first, (int) $last->userid);
        $this->assertNotNull($last->contacted);
        // A new reason brings them back; so does the end of the 14 days.
        $DB->set_field('local_chronifycompliance_progress', 'reasons', 'access,missed', ['userid' => $first]);
        $list = reachout::get([(int) $this->course->id], false, $this->now)[(int) $this->course->id];
        $this->assertSame($first, (int) $list['picked'][0]->userid);
        $DB->set_field('local_chronifycompliance_progress', 'reasons', 'access', ['userid' => $first]);
        $this->assertSame(5, reachout::count_course((int) $this->course->id, $this->now));
        $list = reachout::get([(int) $this->course->id], false, $this->now + 15 * DAYSECS)[(int) $this->course->id];
        $this->assertSame($first, (int) $list['picked'][0]->userid);
        reachout::unmark($id, (int) $this->teacher->id);
        $this->assertSame(0, $DB->count_records(reachout::TABLE));

        // A dismissed label and a teacher of the course are left out.
        $DB->set_field('local_chronifycompliance_progress', 'dismissed', 1, ['userid' => $first]);
        $DB->insert_record('local_chronifycompliance_gteacher', ['pass' => 1, 'courseid' => $this->course->id,
            'teacherid' => $this->learners[1]->id, 'learners' => 1, 'lastaccess' => 0]);
        $list = reachout::get([(int) $this->course->id], false, $this->now)[(int) $this->course->id];
        $picked = array_map(fn($p) => (int) $p->userid, $list['picked']);
        $this->assertSame([(int) $this->learners[2]->id, (int) $this->learners[3]->id, (int) $this->learners[4]->id,
            (int) $this->learners[5]->id], $picked);
    }

    public function test_notification_block_and_page(): void {
        global $DB, $PAGE;
        $DB->insert_record('local_chronifycompliance_gteacher', ['pass' => 1, 'courseid' => $this->course->id,
            'teacherid' => $this->teacher->id, 'learners' => 7, 'lastaccess' => 0]);
        $n = registry::get('reachout');
        $items = $n->find(registry::rule($n)->settings, $this->now);
        $this->assertCount(1, $items);
        $this->assertSame([(int) $this->teacher->id], $items[0]->userids);
        $this->assertSame(5, $items[0]->a['learners']);
        $words = $n->compose($items[0], $this->teacher, registry::rule($n)->settings);
        $this->assertSame('5 learners to reach out to this week', $words['subject']);

        $this->setUser($this->teacher);
        $block = \local_chronifycompliance\teacher\block::for_course($this->course, $this->now);
        $this->assertContains('Reach out to 5 this week', array_column($block['actions'], 'text'));

        $view = new reachout_view([(int) $this->course->id], 0, false, $this->now);
        $data = $view->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('5 learners to reach out to this week, in 1 of your courses', $data['heading']);
        $this->assertSame('Not back for 2 days', $data['courses'][0]['rows'][0]['reasons'][0]['text']);
        $this->assertCount(5, $view->csv_rows());
    }
}
