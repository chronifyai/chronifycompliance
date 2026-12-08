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

#[\PHPUnit\Framework\Attributes\CoversClass(notifications\learner_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\duesoon::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\overdue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\certlapse::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\inactive::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\enrolledrequired::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\completionconfirmed::class)]
/**
 * Tests for the notifications to learners: due soon by window, overdue weekly, certificates, inactive, new required
 * training and completions; each stops when the learner finishes.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\notifications\learner_base
 * @covers     \local_chronifycompliance\notify\notifications\duesoon
 * @covers     \local_chronifycompliance\notify\notifications\overdue
 * @covers     \local_chronifycompliance\notify\notifications\certlapse
 * @covers     \local_chronifycompliance\notify\notifications\inactive
 * @covers     \local_chronifycompliance\notify\notifications\enrolledrequired
 * @covers     \local_chronifycompliance\notify\notifications\completionconfirmed
 */
final class learner_notifications_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $learner;
    /** @var int Noon on a Wednesday. */
    private int $now;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        registry::reset();
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety']);
        $this->learner = $this->getDataGenerator()->create_user(['firstname' => 'Maria']);
        foreach (['overdue', 'certifications', 'progress', 'grading'] as $dataset) {
            set_config('pass_' . $dataset, 1, 'local_chronifycompliance');
        }
        $this->now = make_timestamp(2026, 12, 2, 12);
    }

    /**
     * Add required training.
     *
     * @param int $due
     * @param int $completed
     */
    private function required(int $due, int $completed = 0): void {
        global $DB;
        $DB->insert_record('local_chronifycompliance_odue', ['pass' => 1, 'courseid' => $this->course->id,
            'userid' => $this->learner->id, 'kind' => 'required', 'name' => 'Fire safety', 'due' => $due,
            'timecompleted' => $completed, 'progress' => 35, 'lastaccess' => 0]);
    }

    /**
     * Find.
     *
     * @param string $id
     * @return item[]
     */
    private function find(string $id): array {
        $n = registry::get($id);
        return $n->find(registry::rule($n)->settings, $this->now);
    }

    public function test_due_soon_windows_and_overdue(): void {
        global $DB;
        $today = usergetmidnight($this->now, \core_date::get_server_timezone());
        $this->required($today + 5 * DAYSECS + HOURSECS);
        $items = $this->find('duesoon');
        $this->assertCount(1, $items);
        $this->assertSame(2, $items[0]->level);
        $this->assertSame([(int) $this->learner->id], $items[0]->userids);
        $words = registry::get('duesoon')->compose($items[0], $this->learner, registry::rule(registry::get('duesoon'))->settings);
        $this->assertStringContainsString('Fire safety is due in 5 days', $words['subject']);
        $this->assertSame([], $this->find('overdue'));

        // Ten days late: the second weekly reminder.
        $DB->delete_records('local_chronifycompliance_odue');
        $this->required($today - 10 * DAYSECS);
        $items = $this->find('overdue');
        $this->assertCount(1, $items);
        $this->assertSame(2, $items[0]->level);

        // Finished: nothing more.
        $DB->delete_records('local_chronifycompliance_odue');
        $this->required($today - 10 * DAYSECS, $this->now - DAYSECS);
        $this->assertSame([], $this->find('overdue'));
        $this->assertSame([], $this->find('enrolledrequired'));
    }

    public function test_certificates_inactive_and_completions(): void {
        global $DB;
        $DB->insert_record('local_chronifycompliance_cert', ['pass' => 1, 'certkey' => 'c' . $this->course->id,
            'name' => 'Fire safety', 'courseid' => $this->course->id, 'userid' => $this->learner->id,
            'timecompleted' => $this->now - 300 * DAYSECS, 'expires' => $this->now + 20 * DAYSECS]);
        $this->assertCount(1, $this->find('certlapse'));

        $DB->insert_record('local_chronifycompliance_progress', ['pass' => 1, 'userid' => $this->learner->id,
            'courseid' => $this->course->id, 'timeenrolled' => $this->now - 90 * DAYSECS, 'timecompleted' => 0, 'done' => 1,
            'total' => 5, 'progress' => 20, 'lastaccess' => $this->now - 20 * DAYSECS, 'lastactivity' => 0]);
        $items = $this->find('inactive');
        $this->assertCount(1, $items);
        $this->assertSame(20, $items[0]->a['progress']);
        // A teacher of the course is left out.
        $DB->insert_record('local_chronifycompliance_gteacher', ['pass' => 1, 'courseid' => $this->course->id,
            'teacherid' => $this->learner->id, 'learners' => 1, 'lastaccess' => 0]);
        $this->assertSame([], $this->find('inactive'));

        $DB->set_field('local_chronifycompliance_progress', 'timecompleted', $this->now - HOURSECS);
        $this->assertCount(1, $this->find('completionconfirmed'));
    }

    public function test_new_required_training_is_told_after_the_first_run(): void {
        $n = registry::get('enrolledrequired');
        registry::save($n, ['enabled' => true]);
        $this->required($this->now + 30 * DAYSECS);
        $sink = $this->redirectMessages();
        sender::run($n, $this->now);
        $this->assertSame(0, $sink->count());
        $other = $this->getDataGenerator()->create_course();
        global $DB;
        $DB->insert_record('local_chronifycompliance_odue', ['pass' => 1, 'courseid' => $other->id,
            'userid' => $this->learner->id, 'kind' => 'required', 'name' => 'Safeguarding', 'due' => $this->now + 30 * DAYSECS,
            'timecompleted' => 0, 'progress' => 0, 'lastaccess' => 0]);
        sender::run($n, $this->now + 300);
        $this->assertSame(1, $sink->count());
        $this->assertStringContainsString('Safeguarding', $sink->get_messages()[0]->subject);
        $sink->close();
    }
}
