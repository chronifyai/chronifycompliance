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

use local_chronifycompliance\data\datasets\coursechanges;
use local_chronifycompliance\data\datasets\quizzes;
use local_chronifycompliance\score\health_score;

#[\PHPUnit\Framework\Attributes\CoversClass(coursechanges::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(health_score::class)]
/**
 * Data for the course report: course changes from the log, how well each quiz question tells strong from weak
 * learners, and the weekly health of each course.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\data\datasets\coursechanges
 * @covers \local_chronifycompliance\data\datasets\quizzes
 * @covers \local_chronifycompliance\score\health_score
 */
final class course_data_test extends \advanced_testcase {
    /**
     * Course setting, section and activity changes are kept with who made them; views and site events are not.
     */
    public function test_course_changes(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $DB->delete_records('logstore_standard_log');
        $base = ['component' => 'core', 'crud' => 'u', 'edulevel' => 1, 'contextid' => \context_course::instance($course->id)->id,
            'contextlevel' => CONTEXT_COURSE, 'contextinstanceid' => $course->id, 'userid' => $teacher->id,
            'courseid' => $course->id, 'anonymous' => 0, 'origin' => 'web', 'timecreated' => time() - DAYSECS];
        $DB->insert_record('logstore_standard_log', $base + ['eventname' => '\\core\\event\\course_module_updated',
            'action' => 'updated', 'target' => 'course_module', 'objectid' => 42,
            'other' => json_encode(['modulename' => 'scorm', 'instanceid' => 7, 'name' => 'Module 3'])]);
        $DB->insert_record('logstore_standard_log', $base + ['eventname' => '\\core\\event\\course_updated',
            'action' => 'updated', 'target' => 'course', 'objectid' => $course->id, 'other' => json_encode([])]);
        $DB->insert_record('logstore_standard_log', $base + ['eventname' => '\\core\\event\\course_viewed',
            'action' => 'viewed', 'target' => 'course', 'crud' => 'r', 'objectid' => null, 'other' => null]);
        $DB->insert_record('logstore_standard_log', array_merge($base, ['eventname' => '\\core\\event\\course_updated',
            'action' => 'updated', 'target' => 'course', 'courseid' => SITEID, 'objectid' => SITEID, 'other' => null]));

        $dataset = new coursechanges();
        $this->assertSame(refresher::RESULT_DONE, refresher::refresh($dataset, ['pace' => 0])->result);
        $rows = array_values($DB->get_records(coursechanges::TABLE, ['courseid' => $course->id], 'id'));
        $this->assertCount(2, $rows);
        $this->assertSame(
            ['module', 'updated', '42', 'scorm', 'Module 3'],
            [$rows[0]->target, $rows[0]->action, (string) $rows[0]->cmid, $rows[0]->modname, $rows[0]->name]
        );
        $this->assertSame(
            ['course', 'updated', (string) $teacher->id],
            [$rows[1]->target, $rows[1]->action, (string) $rows[1]->userid]
        );

        $dataset->delete_user((int) $teacher->id);
        $this->assertSame(0, $DB->count_records(coursechanges::TABLE, ['userid' => $teacher->id]));
        $this->assertSame(2, $DB->count_records(coursechanges::TABLE, ['courseid' => $course->id]));
    }

    /**
     * Discrimination: a question strong learners get right and weak ones get wrong scores high; one everyone gets
     * right, or answered by too few, is not judged.
     */
    public function test_discrimination(): void {
        $scores = [];
        for ($i = 0; $i < 30; $i++) {
            $scores[] = [$i * 3.0, $i >= 15];
        }
        $sums = fn(array $answers) => [
            count($answers),
            count(array_filter($answers, fn($a) => $a[1])),
            array_sum(array_column($answers, 0)),
            array_sum(array_map(fn($a) => $a[1] ? $a[0] : 0, $answers)),
            array_sum(array_map(fn($a) => $a[0] * $a[0], $answers)),
        ];
        $good = quizzes::discrimination(...$sums($scores));
        $this->assertGreaterThan(quizzes::DISCRIMINATES, $good);
        $reversed = quizzes::discrimination(...$sums(array_map(fn($a) => [$a[0], !$a[1]], $scores)));
        $this->assertLessThan(0, $reversed);
        $this->assertNull(quizzes::discrimination(...$sums(array_map(fn($a) => [$a[0], true], $scores))));
        $this->assertNull(quizzes::discrimination(...$sums(array_slice($scores, 0, 10))));
    }

    /**
     * Each checked course gets a weekly score, and its history reads oldest first.
     */
    public function test_course_snapshot(): void {
        global $DB;
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category();
        $course = (new \local_chronifycompliance\tests\demo\scenario\nocriteria())->create(
            $this->getDataGenerator(),
            (int) $category->id
        );
        \local_chronifycompliance\check\course_auditor::audit((int) $course->id);
        $this->assertSame(1, health_score::course_snapshot(1000));
        health_score::course_snapshot(2000);
        $history = health_score::course_history((int) $course->id);
        $this->assertSame(['1000', '2000'], array_map(fn($r) => (string) $r->timecreated, $history));
        $this->assertLessThan(100, (int) $history[0]->score);

        delete_course($course, false);
        $this->assertSame(0, $DB->count_records(health_score::TABLE_COURSE, ['courseid' => $course->id]));
    }
}
