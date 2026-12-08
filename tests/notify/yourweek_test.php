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

namespace local_chronifycompliance\notify;

#[\PHPUnit\Framework\Attributes\CoversClass(notifications\yourweek::class)]
/**
 * Tests for Your week: courses in progress, soonest due first, with the next step; off by default; the person's own
 * week in the preview.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\notifications\yourweek
 */
final class yourweek_test extends \advanced_testcase {
    public function test_week(): void {
        global $DB;
        $this->resetAfterTest();
        registry::reset();
        $gen = $this->getDataGenerator();
        $learner = $gen->create_user(['firstname' => 'Maria']);
        $now = make_timestamp(2026, 12, 7, 9);
        foreach (['progress', 'overdue', 'grading'] as $dataset) {
            set_config('pass_' . $dataset, 1, 'local_chronifycompliance');
        }
        $courses = [];
        foreach (['Fire safety', 'Food hygiene', 'Old course'] as $i => $name) {
            $course = $gen->create_course(['fullname' => $name]);
            $page = $gen->create_module('page', ['course' => $course->id, 'name' => 'Module ' . ($i + 1)]);
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => 1, 'userid' => $learner->id,
                'courseid' => $course->id, 'timeenrolled' => $now - 90 * DAYSECS, 'timecompleted' => 0, 'done' => 1,
                'total' => 5, 'progress' => 20 * ($i + 1), 'lastaccess' => $i === 2 ? $now - 80 * DAYSECS : $now - DAYSECS,
                'lastactivity' => 0, 'nextcmid' => $page->cmid, 'nextmins' => 25]);
            $courses[] = $course;
        }
        $DB->insert_record('local_chronifycompliance_odue', ['pass' => 1, 'courseid' => $courses[1]->id,
            'userid' => $learner->id, 'kind' => 'required', 'name' => 'Food hygiene', 'due' => $now + 8 * DAYSECS,
            'timecompleted' => 0, 'progress' => 40, 'lastaccess' => 0]);
        $n = registry::get('yourweek');
        $this->assertFalse(registry::rule($n)->enabled);
        $items = $n->find(registry::rule($n)->settings, $now);
        $this->assertCount(1, $items);
        $this->assertSame(2, $items[0]->a['count']);
        $lines = explode("\n", $items[0]->a['courses']);
        $this->assertStringStartsWith('- Food hygiene, 40% done. Next: Module 2, about 25 minutes. Due', $lines[0]);
        $this->assertSame('- Fire safety, 20% done. Next: Module 1, about 25 minutes.', $lines[1]);
        // Only chosen courses.
        $items = $n->find(['courses' => [$courses[0]->id]] + registry::rule($n)->settings, $now);
        $this->assertSame(1, $items[0]->a['count']);
        // The preview uses the person's own week.
        $this->assertSame(2, $n->sample($learner)->a['count'] ?: 0);
    }
}
