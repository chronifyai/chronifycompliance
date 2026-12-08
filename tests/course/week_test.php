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

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;

#[\PHPUnit\Framework\Attributes\CoversClass(week::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\task\rank_courses::class)]
/**
 * Tests for the courses that need a look this week.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\course\week
 * @covers     \local_chronifycompliance\task\rank_courses
 */
final class week_test extends \advanced_testcase {
    /**
     * A course not ready and starting soon comes before a course whose health got worse; each course is listed once.
     */
    public function test_rank(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $soon = (new \local_chronifycompliance\tests\demo\scenario\readyteacher())->create(
            $this->getDataGenerator(),
            (int) $category->id
        );
        $worse = $this->getDataGenerator()->create_course(['fullname' => 'Manual handling 2026']);
        $now = time();
        foreach ([[$soon, 90, 70], [$worse, 80, 62]] as [$course, $before, $after]) {
            $DB->insert_record('local_chronifycompliance_cscore', ['courseid' => $course->id, 'timecreated' => $now - 21 * DAYSECS,
                'score' => $before]);
            $DB->insert_record('local_chronifycompliance_cscore', ['courseid' => $course->id, 'timecreated' => $now - DAYSECS,
                'score' => $after]);
        }
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        $dataset = dataset_registry::get_dataset('readiness');
        refresher::reset($dataset);
        do {
            $outcome = refresher::refresh($dataset, ['pace' => 0]);
        } while ($outcome->result === refresher::RESULT_MORE);

        $this->expectOutputRegex('/2 courses need a look this week/');
        (new \local_chronifycompliance\task\rank_courses())->execute();
        $week = week::get();
        $this->assertSame(2, $week['total']);
        $this->assertSame([(int) $soon->id, (int) $worse->id], array_map(fn($r) => (int) $r->courseid, $week['courses']));
        $this->assertSame(['notready', 'worse'], array_column($week['courses'], 'reason'));
        $this->assertSame(18, $week['courses'][1]->details['points']);

        $PAGE->set_url('/local/chronifycompliance/completion.php');
        $PAGE->set_context(\context_system::instance());
        $data = \local_chronifycompliance\output\section_dashboard::export_week();
        $this->assertSame('Getting worse', $data['rows'][1]['tag']);
        $this->assertSame('Health down 18 points in 4 weeks', $data['rows'][1]['detail']);
        $this->assertStringContainsString('tab=health', $data['rows'][1]['actionurl']);
        $html = $PAGE->get_renderer('local_chronifycompliance')->render_from_template(
            'local_chronifycompliance/courses_week',
            $data
        );
        $this->assertStringContainsString('Manual handling 2026', $html);

        // Ranked again: replaced, not added.
        week::rank();
        $this->assertSame(2, $DB->count_records(week::TABLE));
    }
}
