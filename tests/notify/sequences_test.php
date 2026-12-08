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

use local_chronifycompliance\notify\sequences\course_block;
use local_chronifycompliance\notify\sequences\membership;
use local_chronifycompliance\notify\sequences\sequence;
use local_chronifycompliance\output\notifications_sequences;

#[\PHPUnit\Framework\Attributes\CoversClass(sequences\sequence::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sequences\membership::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sequences\course_block::class)]
/**
 * Tests for nudge sequences: who joins and leaves, steps at the person's time, once each through the sender, the note
 * to the teacher, one sequence per course, the editor and Nudges for this course.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\sequences\sequence
 * @covers     \local_chronifycompliance\notify\sequences\membership
 * @covers     \local_chronifycompliance\notify\sequences\course_block
 */
final class sequences_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;
    /** @var \stdClass */
    private \stdClass $learner;
    /** @var \stdClass */
    private \stdClass $teacher;
    /** @var int Noon on a Wednesday. */
    private int $now;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        registry::reset();
        membership::reset();
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety']);
        $this->learner = $this->getDataGenerator()->create_user(['firstname' => 'Maria']);
        $this->teacher = $this->getDataGenerator()->create_user(['firstname' => 'Ana']);
        $this->getDataGenerator()->enrol_user($this->learner->id, $this->course->id, 'student');
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        foreach (['overdue', 'progress', 'grading', 'dropoff'] as $dataset) {
            set_config('pass_' . $dataset, 1, 'local_chronifycompliance');
        }
        $this->now = make_timestamp(2026, 12, 2, 12);
    }

    /**
     * Turn sequences on for the site, one sequence and this course.
     *
     * @param string $key
     * @return sequence
     */
    private function turn_on(string $key): sequence {
        set_config(sequence::SITE_SETTING, 1, 'local_chronifycompliance');
        $s = membership::get($key);
        registry::save($s, ['enabled' => true]);
        membership::set_course($s, (int) $this->course->id, true);
        return $s;
    }

    /**
     * A progress row for the learner.
     *
     * @param int $enrolled
     * @param int $lastaccess
     * @param int $completed
     */
    private function progress(int $enrolled, int $lastaccess = 0, int $completed = 0): void {
        global $DB;
        $DB->delete_records('local_chronifycompliance_progress');
        $DB->insert_record('local_chronifycompliance_progress', ['pass' => 1, 'userid' => $this->learner->id,
            'courseid' => $this->course->id, 'timeenrolled' => $enrolled, 'timecompleted' => $completed,
            'done' => $lastaccess ? 1 : 0, 'total' => 5, 'progress' => 0, 'lastaccess' => $lastaccess, 'lastactivity' => 0]);
    }

    /**
     * The learner's membership rows.
     *
     * @return \stdClass[]
     */
    private function rows(): array {
        global $DB;
        return array_values($DB->get_records(membership::TABLE, ['userid' => $this->learner->id], 'id'));
    }

    public function test_not_started_joins_steps_once_and_leaves_when_they_open_it(): void {
        $s = $this->turn_on('notstarted');
        $this->progress($this->now - DAYSECS);
        $this->assertSame(['joined' => 1, 'left' => 0], membership::sync($this->now));
        $rows = $this->rows();
        $this->assertSame('notstarted', $rows[0]->seqkey);
        $this->assertSame(0, (int) $rows[0]->step);
        $this->assertSame([], $s->find(registry::rule($s)->settings, $this->now));

        // Day 3 after enrolment is Friday noon; the person's time (8:00) next comes on Saturday, so the first reminder
        // goes out on Monday, once.
        $sink = $this->redirectMessages();
        membership::run($this->now + 2 * DAYSECS + HOURSECS);
        $this->assertSame(0, $sink->count());
        $monday = $this->now + 5 * DAYSECS;
        membership::run($monday);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->learner->id, $messages[0]->useridto);
        $this->assertStringContainsString('Fire safety is ready for you', $messages[0]->subject);
        $this->assertSame(1, (int) $this->rows()[0]->step);
        $sink->clear();
        membership::run($monday + HOURSECS);
        $this->assertSame(0, $sink->count());

        // They opened it: they leave, and nothing more goes out.
        $this->progress($this->now - DAYSECS, $monday + 2 * HOURSECS);
        membership::run($monday + 3 * HOURSECS);
        $row = $this->rows()[0];
        $this->assertSame(membership::MOVED, $row->reason);
        $this->assertSame(0, $sink->count());
        $stats = membership::stats($monday + 4 * HOURSECS)['notstarted'];
        $this->assertSame(1, $stats['moved']);
        $this->assertSame([1 => 1], $stats['bystep']);
    }

    public function test_teacher_step_end_completion_and_off(): void {
        $s = $this->turn_on('notstarted');
        $this->progress($this->now - 2 * DAYSECS);
        membership::sync($this->now);
        // Fourteen days later the teacher gets the note, about the learner.
        $later = $this->now + 14 * DAYSECS;
        membership::sync($later);
        $items = $s->find(registry::rule($s)->settings, $later);
        $teacher = array_values(array_filter($items, fn($i) => str_starts_with($i->key, 't')));
        $this->assertCount(1, $teacher);
        $this->assertSame([(int) $this->teacher->id], $teacher[0]->userids);
        $this->assertSame(3, $teacher[0]->level);
        $words = $s->compose($teacher[0], $this->teacher, registry::rule($s)->settings);
        $this->assertStringContainsString('Maria', $words['subject']);

        // A week after the last step they leave at the end and do not join again for the same enrolment.
        membership::sync($later + 8 * DAYSECS);
        $this->assertSame(membership::END, $this->rows()[0]->reason);
        membership::sync($later + 9 * DAYSECS);
        $this->assertCount(1, $this->rows());

        // A new enrolment: they join again; finishing the course or turning it off ends it.
        $this->progress($later + 9 * DAYSECS);
        membership::sync($later + 9 * DAYSECS + HOURSECS);
        $this->assertCount(2, $this->rows());
        $this->progress($later + 9 * DAYSECS, $later + 10 * DAYSECS, $later + 10 * DAYSECS);
        membership::sync($later + 10 * DAYSECS + HOURSECS);
        $this->assertSame(membership::COMPLETED, $this->rows()[1]->reason);

        $this->progress($later + 11 * DAYSECS);
        membership::sync($later + 11 * DAYSECS + HOURSECS);
        membership::set_course($s, (int) $this->course->id, false);
        membership::sync($later + 11 * DAYSECS + 2 * HOURSECS);
        $this->assertSame(membership::OFF, $this->rows()[2]->reason);
    }

    public function test_site_switch_teachers_left_out_and_one_sequence_per_course(): void {
        global $DB;
        $this->turn_on('notstarted');
        $this->turn_on('duesoon');
        set_config(sequence::SITE_SETTING, 0, 'local_chronifycompliance');
        $this->progress($this->now - DAYSECS);
        $this->assertSame(['joined' => 0, 'left' => 0], membership::sync($this->now));

        set_config(sequence::SITE_SETTING, 1, 'local_chronifycompliance');
        $DB->insert_record('local_chronifycompliance_odue', ['pass' => 1, 'courseid' => $this->course->id,
            'userid' => $this->learner->id, 'kind' => 'required', 'name' => 'Fire safety', 'due' => $this->now + 10 * DAYSECS,
            'timecompleted' => 0, 'progress' => 0, 'lastaccess' => 0]);
        membership::sync($this->now);
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        // Due soon comes first, and keeps its dates: 14 days before is past, so the first step is due now.
        $this->assertSame('duesoon', $rows[0]->seqkey);
        $this->assertSame(1, (int) $rows[0]->step);

        // A teacher of the course never joins.
        $DB->insert_record('local_chronifycompliance_gteacher', ['pass' => 1, 'courseid' => $this->course->id,
            'teacherid' => $this->learner->id, 'learners' => 1, 'lastaccess' => 0]);
        membership::sync($this->now + HOURSECS);
        $this->assertSame(membership::MOVED, $this->rows()[0]->reason);
    }

    public function test_usual_time_and_late_start(): void {
        global $DB;
        $s = $this->turn_on('stuck');
        $steps = array_values(registry::rule($s)->settings['steps']);
        // Stopped 30 days ago: joins now and starts at the first step, not at the teacher's note.
        $start = $s->start($steps, $this->now - 30 * DAYSECS, $this->now);
        $this->assertSame($this->now - 7 * DAYSECS, $start);
        $this->assertSame(0, $s->reached($steps, $start, 20, $this->now));
        $this->assertSame(1, $s->reached($steps, $start, 20, $this->now + 9 * HOURSECS));
        $this->assertSame($this->now - 30 * DAYSECS, membership::get('duesoon')->start(
            $steps,
            $this->now - 30 * DAYSECS,
            $this->now
        ));

        $DB->insert_record('local_chronifycompliance_dropuser', ['pass' => 1, 'courseid' => $this->course->id,
            'userid' => $this->learner->id, 'furthest' => 1, 'steps' => 4, 'lastseen' => $this->now - 30 * DAYSECS]);
        $this->progress($this->now - 60 * DAYSECS, $this->now - 30 * DAYSECS);
        membership::sync($this->now);
        $this->assertSame('stuck', $this->rows()[0]->seqkey);
        $this->assertSame(0, (int) $this->rows()[0]->step);
        // Back at the activity: lastseen moved, so they leave.
        $DB->set_field('local_chronifycompliance_dropuser', 'lastseen', $this->now - 8 * DAYSECS);
        membership::sync($this->now + HOURSECS);
        $this->assertSame(membership::MOVED, $this->rows()[0]->reason);
    }

    public function test_editor_and_course_block(): void {
        $this->setAdminUser();
        $s = $this->turn_on('stuck');
        $settings = notifications_sequences::save($s, 1, ['wait' => 5, 'to' => 'learner', 'usual' => 0, 'noweekends' => 1,
            'enabled' => 1, 'subject' => 'Next in {course}', 'message' => 'Hi {firstname}']);
        $this->assertSame(5, (int) $settings['steps'][0]['wait']);
        $this->assertFalse($settings['usual']);
        $this->assertFalse($settings['weekends']);
        $this->assertSame('Hi {firstname}', $settings['steps'][0]['text']);
        $item = $s->sample($this->learner);
        $words = $s->compose($item, $this->learner, $settings);
        $this->assertSame('Next in Fire safety', $words['subject']);
        $this->assertSame('Hi Maria', $words['text']);
        $this->assertSame(4, notifications_sequences::add_step($s));
        $this->assertSame(4, registry::rule($s)->settings['limit']);
        $this->assertSame('Another reminder', $s->step_title(registry::rule($s)->settings['steps'][3]));

        $this->assertSame(
            'Day 5, day 14, day 28, then a note to you on day 21',
            course_block::steps_text($s)
        );
        $this->assertSame('14, 7 and 2 days before the due date', course_block::steps_text(membership::get('duesoon')));
        $block = course_block::export($this->course, 'notstarted', $this->now);
        $this->assertSame(['notstarted', 'stuck', 'duesoon'], array_column($block['rows'], 'key'));
        $this->assertTrue($block['rows'][1]['on']);
        $this->assertFalse($block['rows'][0]['on']);
        $this->assertSame('Would join Not started', $block['people']['title']);
        $this->assertTrue($block['canswitch']);

        $view = new notifications_sequences('stuck', ['step' => 1], $this->now);
        global $PAGE;
        $data = $view->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame(['Not started', 'Stuck', 'Due soon'], array_column($data['rows'], 'name'));
        $this->assertSame('Stuck', $data['drawer']['title']);
        $this->assertTrue($data['drawer']['steps'][0]['open']);
    }
}
