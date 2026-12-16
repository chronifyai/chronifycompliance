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

use local_chronifycompliance\tests\notify\fixture_notification;

#[\PHPUnit\Framework\Attributes\CoversClass(sender::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(schedule::class)]
/**
 * Tests for the notification engine: once per problem, levels and limits, the reason gone, weekends, pause, people who
 * cannot be reached, change notifications and the scheduled task.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\sender
 * @covers     \local_chronifycompliance\notify\registry
 * @covers     \local_chronifycompliance\notify\schedule
 */
final class sender_test extends \advanced_testcase {
    /** @var fixture_notification */
    private fixture_notification $n;
    /** @var int A Wednesday at noon. */
    private int $weekday;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->n = new fixture_notification();
        registry::set_extra([$this->n]);
        // Your week with Chronify is on from the start: these tests look at their own notification only.
        registry::save(registry::get('aibriefing'), ['enabled' => false]);
        $this->weekday = make_timestamp(2026, 12, 2, 12);
    }

    protected function tearDown(): void {
        registry::reset();
        parent::tearDown();
    }

    /**
     * Item for users.
     *
     * @param string $key
     * @param int[] $userids
     * @param int $level
     * @return item
     */
    private function item(string $key, array $userids, int $level = 1): item {
        return new item($key, $userids, [], new \moodle_url('/course/view.php', ['id' => 1]), $level);
    }

    /**
     * Run and count the messages.
     *
     * @param int|null $now
     * @return array [result, messages]
     */
    private function run_now(?int $now = null): array {
        $sink = $this->redirectMessages();
        $result = sender::run($this->n, $now ?? $this->weekday);
        $messages = $sink->get_messages();
        $sink->close();
        return [$result, $messages];
    }

    public function test_off_sends_nothing(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->n->items = [$this->item('a', [$user->id])];
        [$result, $messages] = $this->run_now();
        $this->assertSame(0, $result['sent']);
        $this->assertCount(0, $messages);
    }

    public function test_once_per_problem_levels_limit_and_gone(): void {
        global $DB;
        $u1 = $this->getDataGenerator()->create_user();
        $u2 = $this->getDataGenerator()->create_user();
        registry::save($this->n, ['enabled' => true]);
        $this->n->items = [$this->item('a', [$u1->id, $u2->id])];

        [$result, $messages] = $this->run_now();
        $this->assertSame(2, $result['sent']);
        $this->assertCount(2, $messages);
        $this->assertSame('About a', $messages[0]->subject);
        $log = $DB->get_record(sender::TABLE_LOG, ['notification' => 'fixture']);
        $this->assertEquals(2, $log->sent);
        $this->assertEquals(2, $log->people);
        $this->assertEquals(2, $log->web);
        $this->assertEquals(0, $log->email);

        // Told once: nothing the second time.
        [$result, $messages] = $this->run_now($this->weekday + 300);
        $this->assertSame(0, $result['sent']);
        $this->assertCount(0, $messages);
        $this->assertSame(1, $DB->count_records(sender::TABLE_LOG));

        // Worse, but the limit is once.
        $this->n->items = [$this->item('a', [$u1->id], 2)];
        [$result] = $this->run_now($this->weekday + 600);
        $this->assertSame(0, $result['sent']);
        $this->assertSame([sender::LIMIT => 1], $result['skipped']);

        // With a limit of two it is told again.
        registry::save($this->n, ['settings' => ['limit' => 2]]);
        [$result] = $this->run_now($this->weekday + 900);
        $this->assertSame(1, $result['sent']);
        $this->assertEquals(2, $DB->get_field(sender::TABLE_SENT, 'times', ['userid' => $u1->id]));

        // The reason is gone: forgotten, then told again when it comes back.
        $this->n->items = [];
        $this->run_now($this->weekday + 1200);
        $this->assertSame(0, $DB->count_records(sender::TABLE_SENT));
        $this->n->items = [$this->item('a', [$u1->id])];
        [$result] = $this->run_now($this->weekday + 1500);
        $this->assertSame(1, $result['sent']);
    }

    public function test_people_who_cannot_be_reached(): void {
        $suspended = $this->getDataGenerator()->create_user(['suspended' => 1]);
        $off = $this->getDataGenerator()->create_user();
        set_user_preference('message_provider_local_chronifycompliance_coursemessage_enabled', 'none', $off);
        registry::save($this->n, ['enabled' => true]);
        $this->n->items = [$this->item('a', [$suspended->id, $off->id])];
        [$result, $messages] = $this->run_now();
        $this->assertSame(0, $result['sent']);
        $this->assertCount(0, $messages);
        $this->assertSame([sender::SUSPENDED => 1, sender::OFF => 1], $result['skipped']);
    }

    public function test_weekend_and_pause(): void {
        $user = $this->getDataGenerator()->create_user();
        registry::save($this->n, ['enabled' => true]);
        $this->n->items = [$this->item('a', [$user->id])];
        $saturday = make_timestamp(2026, 12, 5, 12);

        [$result, $messages] = $this->run_now($saturday);
        $this->assertTrue($result['held']);
        $this->assertCount(0, $messages);

        // Critical alerts go on weekends.
        $this->n->critical = true;
        [$result, $messages] = $this->run_now($saturday);
        $this->assertCount(1, $messages);

        // Pause all holds critical alerts too.
        $this->n->items = [$this->item('b', [$user->id])];
        set_config(registry::PAUSED, 1, 'local_chronifycompliance');
        [$result, $messages] = $this->run_now();
        $this->assertTrue($result['held']);
        $this->assertCount(0, $messages);
    }

    public function test_daily_cap(): void {
        $user = $this->getDataGenerator()->create_user();
        registry::save($this->n, ['enabled' => true]);
        set_config(sender::PER_DAY_SETTING, 2, 'local_chronifycompliance');
        $this->n->items = [$this->item('a', [$user->id]), $this->item('b', [$user->id]), $this->item('c', [$user->id])];
        [$result, $messages] = $this->run_now();
        $this->assertCount(2, $messages);
        $this->assertSame([sender::LIMIT => 1], $result['skipped']);
    }

    public function test_change_notification_primes_first(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->n->change = true;
        registry::save($this->n, ['enabled' => true]);
        $this->n->items = [$this->item('old', [$user->id])];
        [$result, $messages] = $this->run_now();
        $this->assertCount(0, $messages);

        $this->n->items = [$this->item('old', [$user->id]), $this->item('new', [$user->id])];
        [$result, $messages] = $this->run_now($this->weekday + 300);
        $this->assertCount(1, $messages);
        $this->assertSame('About new', $messages[0]->subject);
    }

    public function test_task_sends_now_and_queues_scheduled(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        // The task runs at the real time, which may fall on a weekend.
        registry::save($this->n, ['enabled' => true, 'settings' => ['weekends' => true]]);
        $this->n->items = [$this->item('a', [$user->id])];
        $sink = $this->redirectMessages();
        $task = new \local_chronifycompliance\task\send_notifications();
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertSame(1, $sink->count());
        $sink->close();

        // A daily one is queued once it is due, never twice.
        $this->n->schedule = notification::DAILY;
        $DB->set_field(registry::TABLE, 'lastrun', 0, ['notification' => 'fixture']);
        $DB->set_field(registry::TABLE, 'enabledtime', 0, ['notification' => 'fixture']);
        ob_start();
        $task->execute();
        $task->execute();
        ob_end_clean();
        $queued = \core\task\manager::get_adhoc_tasks(\local_chronifycompliance\task\send_notification::class);
        $this->assertCount(1, $queued);
    }

    public function test_schedule_slots(): void {
        $settings = ['hour' => 7, 'weekday' => 1];
        $wednesday = make_timestamp(2026, 12, 2, 12);
        $this->assertSame(make_timestamp(2026, 11, 30, 7), schedule::last_slot(notification::WEEKLY, $settings, $wednesday));
        $this->assertSame(make_timestamp(2026, 12, 7, 7), schedule::next_slot(notification::WEEKLY, $settings, $wednesday));
        $this->assertSame(make_timestamp(2026, 12, 2, 7), schedule::last_slot(notification::DAILY, $settings, $wednesday));
        $this->assertSame(make_timestamp(2026, 12, 1, 7), schedule::last_slot(notification::MONTHLY, $settings, $wednesday));
        $this->assertSame(make_timestamp(2026, 10, 1, 7), schedule::last_slot(notification::QUARTERLY, $settings, $wednesday));
        $this->assertTrue(schedule::due(notification::WEEKLY, $settings, 0, $wednesday));
        $this->assertFalse(schedule::due(notification::WEEKLY, $settings, $wednesday - HOURSECS, $wednesday));
        $this->assertTrue(schedule::weekend(make_timestamp(2026, 12, 6, 12)));
        $this->assertFalse(schedule::weekend($wednesday));
    }
}
