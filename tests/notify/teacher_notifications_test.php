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

#[\PHPUnit\Framework\Attributes\CoversClass(notifications\teacher_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\gradingbacklog::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\unansweredforum::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\notready::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\quizquestion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\scormstopped::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\brokenlinks::class)]
/**
 * Tests for the notifications to teachers: each goes to the teachers of the course with the problem, only for the
 * chosen courses.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\notifications\teacher_base
 * @covers     \local_chronifycompliance\notify\notifications\gradingbacklog
 * @covers     \local_chronifycompliance\notify\notifications\unansweredforum
 * @covers     \local_chronifycompliance\notify\notifications\notready
 * @covers     \local_chronifycompliance\notify\notifications\quizquestion
 * @covers     \local_chronifycompliance\notify\notifications\scormstopped
 * @covers     \local_chronifycompliance\notify\notifications\brokenlinks
 */
final class teacher_notifications_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $teacher;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        registry::reset();
        global $DB;
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety']);
        $this->teacher = $this->getDataGenerator()->create_user();
        foreach (['grading', 'forums', 'readiness', 'quizzes'] as $dataset) {
            set_config('pass_' . $dataset, 1, 'local_chronifycompliance');
        }
        $DB->insert_record('local_chronifycompliance_gteacher', ['pass' => 1, 'courseid' => $this->course->id,
            'teacherid' => $this->teacher->id, 'learners' => 10, 'lastaccess' => time()]);
    }

    /**
     * Find for a notification.
     *
     * @param string $id
     * @param array $settings
     * @return item[]
     */
    private function find(string $id, array $settings = []): array {
        $n = registry::get($id);
        return $n->find($settings + registry::rule($n)->settings, time());
    }

    public function test_grading_backlog(): void {
        global $DB;
        $DB->insert_record('local_chronifycompliance_gwait', ['pass' => 1, 'courseid' => $this->course->id, 'cmid' => 1,
            'kind' => 'assign', 'name' => 'Essay', 'waiting' => 9, 'week' => 6, 'oldest' => time() - 10 * DAYSECS]);
        $items = $this->find('gradingbacklog');
        $this->assertCount(1, $items);
        $this->assertSame([(int) $this->teacher->id], $items[0]->userids);
        $this->assertSame(6, $items[0]->a['count']);
        $this->assertSame('Fire safety', $items[0]->a['course']);
        // Only the chosen courses.
        $this->assertSame([], $this->find('gradingbacklog', ['courses' => [$this->course->id + 1]]));
    }

    public function test_forum_quiz_links_scorm_and_readiness(): void {
        global $DB;
        $DB->insert_record('local_chronifycompliance_fpost', ['pass' => 1, 'forumid' => 1, 'courseid' => $this->course->id,
            'discussionid' => 1, 'userid' => 2, 'isstart' => 1, 'created' => time() - 5 * DAYSECS, 'replytime' => 0]);
        $this->assertCount(1, $this->find('unansweredforum'));

        $DB->insert_record('local_chronifycompliance_qques', ['pass' => 1, 'quizid' => 3, 'courseid' => $this->course->id,
            'questionid' => 7, 'name' => 'Which one?', 'attempts' => 20, 'correct' => 3, 'scoresum' => 3, 'rightscoresum' => 0,
            'scoresquares' => 0]);
        $items = $this->find('quizquestion');
        $this->assertCount(1, $items);
        $this->assertSame(15, $items[0]->a['right']);

        $DB->insert_record('local_chronifycompliance_link', ['courseid' => $this->course->id, 'cmid' => 0, 'source' => 'summary',
            'url' => 'https://example.com/x', 'urlhash' => sha1('x'), 'kind' => 'external', 'status' => 1,
            'timecreated' => time(), 'timemodified' => time()]);
        $this->assertSame(1, $this->find('brokenlinks')[0]->level);

        $this->assertSame([], $this->find('scormstopped'));

        $DB->insert_record('local_chronifycompliance_readycourse', ['pass' => 1, 'courseid' => $this->course->id,
            'startdate' => time() + 5 * DAYSECS, 'state' => 'soon', 'teachers' => 1, 'learners' => 0, 'gaps' => 2,
            'items' => '[]']);
        $items = $this->find('notready');
        $this->assertCount(1, $items);
        $this->assertSame(5, $items[0]->a['days']);
        $this->assertContains((int) $this->teacher->id, $items[0]->userids);
    }
}
