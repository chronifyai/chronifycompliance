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

use local_chronifycompliance\output\notifications_dashboard;

#[\PHPUnit\Framework\Attributes\CoversClass(dashboard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications_dashboard::class)]
/**
 * Tests for the Notifications dashboard: totals, who finished after a reminder, needs a look, coming up, skip this
 * once and the Overview panel.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\dashboard
 * @covers     \local_chronifycompliance\output\notifications_dashboard
 */
final class dashboard_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        registry::reset();
    }

    public function test_totals_and_resolved(): void {
        $n = registry::get('overdue');
        sender::log($n, time() - DAYSECS, 10, [sender::OFF => 2, sender::LIMIT => 3], ['popup' => 10], 10, 4);
        $totals = dashboard::totals(time() - 30 * DAYSECS);
        $this->assertSame(10, $totals['sent']);
        $this->assertSame(2, $totals['unreached']);
        $this->assertSame(40, dashboard::resolved_share($totals, 'overdue'));
        $this->assertNull(dashboard::resolved_share($totals, 'duesoon'));
    }

    public function test_resolved_counted_when_the_reason_goes(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $n = new \local_chronifycompliance\tests\notify\fixture_notification();
        registry::set_extra([$n]);
        registry::save($n, ['enabled' => true, 'settings' => ['weekends' => true]]);
        $n->items = [new item('a', [$user->id], [], new \moodle_url('/'))];
        $sink = $this->redirectMessages();
        sender::run($n, time() - HOURSECS);
        $n->items = [];
        sender::run($n, time());
        $sink->close();
        $this->assertSame(1, (int) $DB->get_field_sql('SELECT SUM(resolved) FROM {' . sender::TABLE_LOG . '}'));
    }

    public function test_needs_look_coming_up_and_skip(): void {
        set_config(registry::PAUSED, 1, 'local_chronifycompliance');
        $look = dashboard::needs_look();
        $this->assertSame('critical', $look[0]['level']);
        $this->assertSame(count($look), dashboard::look_count());
        set_config(registry::PAUSED, 0, 'local_chronifycompliance');

        // Your week with Chronify is on from the start and goes at the same hour: off here.
        registry::save(registry::get('aibriefing'), ['enabled' => false]);
        $n = registry::get('weeklydigest');
        registry::save($n, ['enabled' => true]);
        $now = time();
        $coming = dashboard::coming_up($now);
        $this->assertSame('weeklydigest', $coming[0]['n']->get_id());

        // Skip this once: the next run only notes it ran.
        $rule = registry::rule($n);
        $slot = schedule::last_slot(notification::WEEKLY, $rule->settings, $now);
        registry::save($n, ['settings' => ['skip' => $slot]]);
        global $DB;
        $DB->set_field(registry::TABLE, 'enabledtime', $slot - 1, ['notification' => 'weeklydigest']);
        ob_start();
        (new \local_chronifycompliance\task\send_notifications())->execute();
        ob_end_clean();
        $this->assertSame(0, (int) registry::rule($n)->settings['skip']);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(\local_chronifycompliance\task\send_notification::class));
    }

    public function test_pages(): void {
        global $PAGE;
        $data = (new notifications_dashboard())->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(5, $data['tiles']);
        $this->assertCount(4, $data['receivers']);
        $this->assertCount(notifications_dashboard::WEEKS, $data['weeks']);
        $panel = notifications_dashboard::overview();
        $this->assertSame('3 on', $panel['ontext']);
    }
}
