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
use local_chronifycompliance\data\datasets\feedback as feedback_dataset;
use local_chronifycompliance\data\datasets\messages as messages_dataset;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(reports\forums::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\h5p::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\feedback::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\messages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(feedback_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(messages_dataset::class)]
/**
 * Tests of the Forums, H5P content, Feedback and surveys and Messages reports and their datasets.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\reports\forums
 * @covers \local_chronifycompliance\report\reports\h5p
 * @covers \local_chronifycompliance\report\reports\feedback
 * @covers \local_chronifycompliance\report\reports\messages
 * @covers \local_chronifycompliance\data\datasets\forums
 * @covers \local_chronifycompliance\data\datasets\h5p
 * @covers \local_chronifycompliance\data\datasets\feedback
 * @covers \local_chronifycompliance\data\datasets\messages
 */
final class engagement_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Teacher. */
    private \stdClass $teacher;
    /** @var \stdClass[] Learners 1 to 3. */
    private array $learners = [];

    /**
     * A course with a forum, an H5P activity, a feedback activity and messages.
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
        $this->teacher = $gen->create_user();
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        for ($i = 1; $i <= 3; $i++) {
            $this->learners[$i] = $gen->create_user();
            $gen->enrol_user($this->learners[$i]->id, $this->course->id, 'student');
        }

        // Forum: learner 1 is answered after 6 hours, learner 2 never (10 days ago), learner 3 never (1 day ago).
        $forumgen = $gen->get_plugin_generator('mod_forum');
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'name' => 'Questions for the tutor']);
        foreach ([[1, 5, 6], [2, 10, null], [3, 1, null]] as [$i, $ago, $hours]) {
            $discussion = $forumgen->create_discussion(['course' => $this->course->id, 'forum' => $forum->id,
                'userid' => $this->learners[$i]->id]);
            $DB->set_field('forum_posts', 'created', $day($ago), ['discussion' => $discussion->id]);
            if ($hours) {
                $post = $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
                    'userid' => $this->teacher->id]);
                $DB->set_field('forum_posts', 'created', $day($ago) + $hours * HOURSECS, ['id' => $post->id]);
            }
        }

        // H5P: learner 1 finishes with 80%, learner 2 opens only.
        $h5p = $gen->create_module('h5pactivity', ['course' => $this->course->id, 'name' => 'Spot the hazard']);
        foreach ([[1, 1, 8], [2, 0, 0]] as [$i, $done, $score]) {
            $DB->insert_record('h5pactivity_attempts', ['h5pactivityid' => $h5p->id, 'userid' => $this->learners[$i]->id,
                'attempt' => 1, 'timecreated' => $day(2), 'timemodified' => $day(2), 'rawscore' => $score,
                'maxscore' => $done ? 10 : 0, 'scaled' => 0, 'duration' => 60, 'completion' => $done, 'success' => $done]);
        }

        // Feedback: two responses to one rated question (Very good and Poor), and two completions of the course.
        $feedback = $gen->create_module('feedback', ['course' => $this->course->id, 'name' => 'End of course survey']);
        $item = $DB->insert_record('feedback_item', ['feedback' => $feedback->id, 'template' => 0,
            'name' => 'The course met its goals', 'label' => '',
            'presentation' => 'r>>>>>1####Poor|2####Fair|3####Good|4####Very good',
            'typ' => 'multichoicerated', 'hasvalue' => 1, 'position' => 1, 'required' => 0, 'dependitem' => 0,
            'dependvalue' => '', 'options' => '']);
        foreach ([4, 1] as $value) {
            $completed = $DB->insert_record('feedback_completed', ['feedback' => $feedback->id, 'userid' => 0,
                'timemodified' => $day(3), 'random_response' => 0, 'anonymous_response' => 1, 'courseid' => 0]);
            $DB->insert_record('feedback_value', ['course_id' => 0, 'item' => $item, 'completed' => $completed,
                'tmp_completed' => 0, 'value' => (string) $value]);
        }
        foreach ([1, 2, 3, 2] as $n => $i) {
            if ($n < 2) {
                $DB->insert_record('course_completions', ['userid' => $this->learners[$i]->id, 'course' => $this->course->id,
                    'timeenrolled' => $day(10), 'timecompleted' => $day(4), 'reaggregate' => 0]);
            }
        }

        // Messages: learner 1 writes twice to the teacher 10 days ago (one read the next day), the teacher once back.
        $conversation = $DB->insert_record('message_conversations', ['type' => 1, 'convhash' => 'x', 'enabled' => 1,
            'timecreated' => $now]);
        foreach ([$this->learners[1]->id, $this->teacher->id] as $userid) {
            $DB->insert_record('message_conversation_members', ['conversationid' => $conversation, 'userid' => $userid,
                'timecreated' => $now]);
        }
        foreach ([[1, 10, 1], [1, 10, null], [0, 2, null]] as [$fromlearner, $ago, $readlater]) {
            $message = $DB->insert_record('messages', ['useridfrom' => $fromlearner ? $this->learners[1]->id : $this->teacher->id,
                'conversationid' => $conversation, 'subject' => '', 'fullmessage' => 'x', 'fullmessageformat' => FORMAT_PLAIN,
                'fullmessagehtml' => '', 'smallmessage' => 'x', 'timecreated' => $day($ago)]);
            if ($readlater) {
                $DB->insert_record('message_user_actions', ['userid' => $this->teacher->id, 'messageid' => $message,
                    'action' => 1, 'timecreated' => $day($ago) + $readlater * DAYSECS]);
            }
        }

        foreach (['forums', 'h5p', 'completiontime', 'feedback', 'messages'] as $id) {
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
     * @param array $filters
     * @return string[]
     */
    private function numbers(string $id, array $filters = []): array {
        $report = report_registry::get_report($id);
        return array_column($report->get_numbers(filters::from_array($filters + ['period' => 30])), 'value');
    }

    /**
     * First column and one more of each table row.
     *
     * @param string $id
     * @param int $column
     * @return string[]
     */
    private function table(string $id, int $column): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array(['period' => 30]), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][0]['html']) . ': ' . strip_tags($r['cells'][$column]['html']),
            $table['rows']
        );
    }

    /**
     * Forums: posts, discussions, no reply after 3 days and the median time to the first reply.
     */
    public function test_forums(): void {
        $this->assertSame(['4', '3', '1', '6 hours'], $this->numbers('forums'));
        $this->assertSame(['Questions for the tutor: 1'], $this->table('forums', 3));
    }

    /**
     * H5P content: activities, people, finished and score.
     */
    public function test_h5p(): void {
        $this->assertSame(['1', '2', '50%', '80%'], $this->numbers('h5p'));
        $this->assertSame(['Spot the hazard: 50%'], $this->table('h5p', 4));
    }

    /**
     * Feedback: responses, response rate, average rating and rated poor, with ratings spread over 1 to 5.
     */
    public function test_feedback(): void {
        $this->assertSame(['2', '100%', '3.0 / 5', '50%'], $this->numbers('feedback'));
        $this->assertSame(5, feedback_dataset::rating([1 => 1, 2 => 2, 3 => 3, 4 => 4], 4));
        $this->assertSame(1, feedback_dataset::rating([1 => 0, 2 => 5], 1));
        $this->assertSame([1 => 0, 2 => 5], feedback_dataset::options('r>>>>>0####No|5####Yes<<<<<1'));
        $this->assertSame(['End of course survey: 3.0'], $this->table('feedback', 4));
    }

    /**
     * Messages: sent, people, to a teacher and unread after 7 days.
     */
    public function test_messages(): void {
        $this->assertSame(['3', '2', '67%', '50%'], $this->numbers('messages'));
        $this->assertSame(['Leadership Foundations: 3'], $this->table('messages', 2));
        $courses = [1 => [5 => true, 6 => true], 2 => [6 => true]];
        $this->assertSame([6, messages_dataset::LEARNER_TEACHER], messages_dataset::attribute(1, 2, $courses, [2 => [6 => true]]));
        $this->assertSame([0, messages_dataset::LEARNER_LEARNER], messages_dataset::attribute(1, 3, $courses, []));
    }
}
