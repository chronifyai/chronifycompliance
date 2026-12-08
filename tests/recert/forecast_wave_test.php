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

namespace local_chronifycompliance\recert;

use local_chronifycompliance\course\lastrun;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\warn\measures;
use local_chronifycompliance\warn\terms;

#[\PHPUnit\Framework\Attributes\CoversClass(wave::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(lastrun::class)]
/**
 * Step V3: the forecast's last run (previous term or a year ago, from warnday) and the renewal wave.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\recert\wave
 * @covers \local_chronifycompliance\course\lastrun
 */
final class forecast_wave_test extends \advanced_testcase {
    /**
     * Terms are cached per request: start each test without them.
     */
    protected function setUp(): void {
        parent::setUp();
        terms::reset();
    }

    /**
     * A day of counts for a course in warnday.
     *
     * @param int $courseid
     * @param int $time
     * @param int $learners
     * @param int $completed
     */
    private function day(int $courseid, int $time, int $learners, int $completed): void {
        global $DB;
        $DB->insert_record(measures::TABLE_DAY, ['day' => dataset::day_of($time), 'courseid' => $courseid,
            'learners' => $learners, 'notstarted' => 0, 'behind' => 0, 'overdue' => 0, 'completed' => $completed]);
    }

    /**
     * Without terms the last run is the same weeks a year ago; with terms, the previous term at the same offset.
     */
    public function test_last_run(): void {
        $this->resetAfterTest();
        $now = time();
        $course = $this->getDataGenerator()->create_course(['startdate' => $now - 3 * WEEKSECS,
            'enddate' => $now + 5 * WEEKSECS]);
        $points = [$now - 2 * WEEKSECS, $now - WEEKSECS, $now];
        $this->assertNull(lastrun::for_course($course, $points, $now), 'Nothing kept a year ago');

        foreach ($points as $i => $t) {
            $this->day((int) $course->id, $t - lastrun::YEAR, 100, 20 + 10 * $i);
        }
        $this->day((int) $course->id, (int) $course->enddate - lastrun::YEAR, 100, 79);
        $run = lastrun::for_course($course, $points, $now);
        $this->assertSame(lastrun::LASTYEAR, $run['kind']);
        $this->assertSame([20.0, 30.0, 40.0], $run['values']);
        $this->assertSame(40.0, $run['then']);
        $this->assertSame(79, $run['end'], 'Where last year ended');

        // A term now and one before it in the category: the previous term at the same offset wins.
        $spring = terms::save(0, (int) $course->category, 'Spring 2026', $now - 40 * WEEKSECS, $now - 30 * WEEKSECS, 2);
        terms::save(0, (int) $course->category, 'Autumn 2026', $now - 3 * WEEKSECS, $now + 5 * WEEKSECS, 2);
        $this->assertGreaterThan(0, $spring);
        $this->day((int) $course->id, $now - 37 * WEEKSECS, 50, 30);
        $run = lastrun::for_course($course, [$now], $now);
        $this->assertSame(lastrun::TERM, $run['kind']);
        $this->assertSame('Spring 2026', $run['name']);
        $this->assertSame(60.0, $run['then']);
        $this->assertNull($run['end'], 'The day Spring ended was not kept');
    }

    /**
     * The forecast card draws the dashed line and says how far ahead the last run was; the compare card names it.
     */
    public function test_forecast_card(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $now = time();
        $course = $this->getDataGenerator()->create_course(['startdate' => $now - 3 * WEEKSECS,
            'enddate' => $now + 5 * WEEKSECS, 'fullname' => 'Fire safety refresher']);
        for ($i = 0; $i <= 3; $i++) {
            $this->day((int) $course->id, $now - $i * WEEKSECS - lastrun::YEAR, 10, 7);
        }
        $this->day((int) $course->id, (int) $course->enddate - lastrun::YEAR, 10, 8);
        // Ten learners in Course progress, none completed yet.
        set_config('pass_progress', 1000, 'local_chronifycompliance');
        for ($u = 0; $u < 10; $u++) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => 1000, 'courseid' => $course->id,
                'userid' => $user->id, 'timeenrolled' => $now - 3 * WEEKSECS, 'timecompleted' => 0]);
        }
        $PAGE->set_url('/local/chronifycompliance/course.php', ['id' => $course->id]);
        $PAGE->set_context(\context_course::instance($course->id));
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(
            new \local_chronifycompliance\output\course_view($course, 'summary')
        );
        $this->assertStringContainsString('lcc-dline-compare', $html);
        $this->assertStringContainsString('Same weeks of last year&#039;s run', $html);
        $this->assertStringContainsString('Last year&#039;s run was 70 points ahead at this week and ended at 80%.', $html);
        $this->assertStringContainsString('Last run, ' . userdate($now - lastrun::YEAR, '%Y'), $html);
        $this->assertStringContainsString('Slower than the last run at the same week: 0% now, 70% then.', $html);
    }

    /**
     * Who comes due in 90 days, by month and course, and how many Reset when due covers.
     */
    public function test_wave(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $now = time();
        $fire = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety refresher']);
        $food = $this->getDataGenerator()->create_course(['fullname' => 'Food hygiene level 2']);
        renewals::set([$fire->id => 12, $food->id => 12]);
        renewals::set_resets([$fire->id => renewals::BEFORE]);
        set_config('pass_certifications', 1000, 'local_chronifycompliance');
        $add = function (int $courseid, int $expires, string $key = '') use ($DB): void {
            static $user = 100;
            $DB->insert_record('local_chronifycompliance_cert', ['pass' => 1000, 'certkey' => $key ?: 'c' . $courseid,
                'name' => 'X', 'courseid' => $courseid, 'userid' => $user++, 'timecompleted' => 0, 'expires' => $expires]);
        };
        foreach ([10, 11, 12] as $days) {
            $add((int) $fire->id, $now + $days * DAYSECS);
        }
        $add((int) $food->id, $now + 20 * DAYSECS);
        $add((int) $food->id, $now + 120 * DAYSECS);
        $add((int) $food->id, $now - DAYSECS);
        $add((int) $food->id, $now + 5 * DAYSECS, 't9');

        $w = wave::get($now);
        $this->assertSame(4, $w['total'], 'Past, later than 90 days and certificates left out');
        $this->assertSame(3, $w['on']);
        $this->assertSame(array_sum(array_column($w['months'], 'total')), $w['total']);
        $this->assertSame([(int) $fire->id, (int) $food->id], array_keys($w['courses']));

        $data = wave::export($w);
        $this->assertSame('4', $data['total']);
        $this->assertSame('Fire safety refresher', $data['rows'][0]['name']);
        $this->assertTrue($data['rows'][0]['on']);
        $this->assertFalse($data['rows'][1]['on']);
        $this->assertSame(
            '3 will be opened again on their own by Reset when due. The other 1 need someone to act.',
            $data['covered']
        );
        $this->assertStringContainsString('in Fire safety refresher', $data['busy']);
        $this->assertSame('3', wave::mini($w, (int) $fire->id)['total']);
        $this->assertNull(wave::mini($w, 99999));
        $this->assertNull(wave::export(wave::get($now + 400 * DAYSECS)), 'Nobody due: no panel');

        // The answer to When do the most renewals come due.
        $answer = \local_chronifycompliance\ask\answerer::answer('renewalwave', []);
        $this->assertStringContainsString('in Fire safety refresher', $answer['sentence']);
    }
}
