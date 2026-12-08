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

namespace local_chronifycompliance\report;

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\datasets\sessions;
use local_chronifycompliance\data\datasets\timespent as timespent_dataset;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(reports\needsgrading::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\teacheractivity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\timespent::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sessions::class)]
/**
 * Tests of the Stage M reports that read the grading, sessions and time spent datasets: Needs grading, Teacher activity
 * and Time spent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\reports\needsgrading
 * @covers \local_chronifycompliance\report\reports\teacheractivity
 * @covers \local_chronifycompliance\report\reports\timespent
 * @covers \local_chronifycompliance\data\datasets\grading
 * @covers \local_chronifycompliance\data\datasets\sessions
 * @covers \local_chronifycompliance\data\datasets\timespent
 */
final class stagem_test extends \advanced_testcase {
    /** @var \stdClass Course with a teacher. */
    private \stdClass $course;
    /** @var \stdClass Course without a teacher. */
    private \stdClass $orphan;
    /** @var \stdClass Teacher. */
    private \stdClass $teacher;
    /** @var \stdClass[] Learners 1 to 3. */
    private array $learners = [];

    /**
     * Two courses, work waiting in three kinds of activity, and clicks in the log.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $now = time();
        $day = fn(float $days) => (int) ($now - $days * DAYSECS);
        $this->course = $gen->create_course(['fullname' => 'Leadership Foundations']);
        $this->orphan = $gen->create_course(['fullname' => 'Statistics refresher']);
        $this->teacher = $gen->create_user(['firstname' => 'Chen', 'lastname' => 'Wei']);
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        for ($i = 1; $i <= 3; $i++) {
            $this->learners[$i] = $gen->create_user();
            $gen->enrol_user($this->learners[$i]->id, $this->course->id, 'student');
            $gen->enrol_user($this->learners[$i]->id, $this->orphan->id, 'student');
        }

        // Assignment: learners 1 and 2 handed in (10 and 2 days ago), learner 1 was graded.
        $assign = $gen->create_module('assign', ['course' => $this->course->id, 'name' => 'Case study']);
        foreach ([[1, 10, true], [2, 2, false]] as [$i, $ago, $graded]) {
            $DB->insert_record('assign_submission', ['assignment' => $assign->id, 'userid' => $this->learners[$i]->id,
                'timecreated' => $day($ago), 'timemodified' => $day($ago), 'status' => 'submitted', 'attemptnumber' => 0,
                'latest' => 1, 'groupid' => 0]);
            if ($graded) {
                $DB->insert_record('assign_grades', ['assignment' => $assign->id, 'userid' => $this->learners[$i]->id,
                    'timecreated' => $day(1), 'timemodified' => $day(1), 'grader' => $this->teacher->id, 'grade' => 80,
                    'attemptnumber' => 0]);
            }
        }
        // Quiz: one finished attempt with an essay to grade, 9 days ago.
        $quiz = $gen->create_module('quiz', ['course' => $this->course->id, 'name' => 'Final assessment']);
        $DB->insert_record('quiz_attempts', ['quiz' => $quiz->id, 'userid' => $this->learners[3]->id, 'attempt' => 1,
            'uniqueid' => 999001, 'layout' => '1,0', 'currentpage' => 0, 'preview' => 0, 'state' => 'finished',
            'timestart' => $day(9), 'timefinish' => $day(9), 'timemodified' => $day(9), 'timemodifiedoffline' => 0,
            'sumgrades' => null]);
        // Graded forum: learners 1 and 2 posted, learner 2 was graded, the teacher's post does not count.
        $forumgen = $gen->get_plugin_generator('mod_forum');
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'name' => 'Reflections', 'grade_forum' => 10]);
        foreach ([1, 2] as $i) {
            $forumgen->create_discussion(['course' => $this->course->id, 'forum' => $forum->id,
                'userid' => $this->learners[$i]->id]);
        }
        $forumgen->create_discussion(['course' => $this->course->id, 'forum' => $forum->id, 'userid' => $this->teacher->id]);
        $DB->insert_record('forum_grades', ['forum' => $forum->id, 'itemnumber' => 1, 'userid' => $this->learners[2]->id,
            'grade' => 8, 'timecreated' => $now, 'timemodified' => $now]);

        // Clicks: learner 1 three clicks 10 minutes apart in the course 2 days ago; the teacher 20 days ago.
        $base = $day(2);
        foreach (
            [[$this->learners[1]->id, $this->course->id, 0], [$this->learners[1]->id, $this->course->id, 600],
                  [$this->learners[1]->id, $this->course->id, 1200], [$this->learners[1]->id, $this->course->id, 9000],
                  [$this->teacher->id, $this->course->id, -18 * DAYSECS]] as [$userid, $courseid, $offset]
        ) {
            $DB->insert_record('logstore_standard_log', ['eventname' => '\\core\\event\\course_viewed', 'component' => 'core',
                'action' => 'viewed', 'target' => 'course', 'crud' => 'r', 'edulevel' => 2, 'contextid' => 1,
                'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $courseid, 'userid' => $userid,
                'courseid' => $courseid, 'anonymous' => 0, 'timecreated' => $base + $offset]);
        }
        set_config('refreshfirstload', 90, 'local_chronifycompliance');

        foreach (['grading', 'sessions', 'progress', 'timespent', 'forums'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            $outcome = refresher::refresh($dataset, ['pace' => 0]);
            $this->assertSame(refresher::RESULT_DONE, $outcome->result, $id . ' ' . ($outcome->error ?? ''));
        }
    }

    /**
     * Values of the four numbers.
     *
     * @param string $id
     * @return string[]
     */
    private function numbers(string $id): array {
        $report = report_registry::get_report($id);
        return array_column($report->get_numbers(filters::from_array(['period' => 30])), 'value');
    }

    /**
     * Two columns of each table row.
     *
     * @param string $id
     * @param int $first
     * @param int $second
     * @return string[]
     */
    private function table(string $id, int $first, int $second): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array(['period' => 30]), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][$first]['html']) . ': ' . strip_tags($r['cells'][$second]['html']),
            $table['rows']
        );
    }

    /**
     * Needs grading: one assignment, one quiz attempt and one forum post wait; two of them for more than 7 days.
     */
    public function test_needsgrading(): void {
        $this->assertSame(['3', '1', '1', '1'], $this->numbers('needsgrading'));
        $report = report_registry::get_report('needsgrading');
        $this->assertSame(
            get_string('report:needsgrading:headline', 'local_chronifycompliance', ['waiting' => '3', 'oldest' => '9 days']),
            $report->get_headline(filters::from_array([]))
        );
        $cards = $report->get_cards(filters::from_array([]));
        $this->assertEquals([1, 1, 1], array_column($cards[0]['cards'][0]['chart']['hbars']['rows'], 'raw'));
        $this->assertSame(['Chen Wei: 1'], $this->table('needsgrading', 0, 2));
    }

    /**
     * Teacher activity: one course has a teacher who was away for 18 days, the other has none.
     */
    public function test_teacheractivity(): void {
        $this->assertSame(['1', '1', '1', '-'], $this->numbers('teacheractivity'));
        $this->assertSame(['Chen Wei: 1'], $this->table('teacheractivity', 0, 3));
    }

    /**
     * Sessions: clicks 10 minutes apart make one session of 20 minutes; a click 2 hours later starts another.
     */
    public function test_timespent(): void {
        global $DB;
        $rows = $DB->get_records(sessions::TABLE, ['userid' => $this->learners[1]->id, 'courseid' => $this->course->id]);
        $this->assertSame(1200, (int) array_sum(array_column($rows, 'seconds')));
        $this->assertSame(2, (int) array_sum(array_column($rows, 'sessions')));
        $numbers = $this->numbers('timespent');
        $this->assertSame(['0', '0.3 h', '-'], array_slice($numbers, 0, 3));
        $this->assertSame(['Leadership Foundations: 1'], $this->table('timespent', 0, 2));
        $this->assertSame(15, timespent_dataset::median_of([10, 20]));
        $this->assertSame(0, timespent_dataset::median_of([]));
    }
}
