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

namespace local_chronifycompliance\output;

use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;

#[\PHPUnit\Framework\Attributes\CoversClass(notifications_log::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications_coverage::class)]
/**
 * Tests for the Sent log and Coverage tabs of the Notifications page.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\output\notifications_log
 * @covers     \local_chronifycompliance\output\notifications_coverage
 */
final class notifications_log_test extends \advanced_testcase {
    public function test_log(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        registry::reset();
        $n = registry::get('duesoon');
        sender::log($n, time() - HOURSECS, 39, [sender::OFF => 1, sender::SUSPENDED => 1], ['popup' => 39, 'email' => 31,
            'airnotifier' => 12], 39);
        sender::log($n, time() - 40 * DAYSECS, 5, [], ['popup' => 5], 5);
        $data = (new notifications_log(30))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame('39 sent in 30 days, 2 skipped', $data['heading']);
        $this->assertCount(1, $data['rows']);
        $this->assertSame('39 / 31 / 12', $data['rows'][0]['channels']);
        $this->assertSame('1 turned it off, 1 suspended', $data['rows'][0]['why']);
        $this->assertTrue($data['rows'][0]['hasskipped']);
        $this->assertCount(2, (new notifications_log(90))->rows());
    }

    public function test_coverage(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $on = $this->getDataGenerator()->create_user();
        $off = $this->getDataGenerator()->create_user();
        $gone = $this->getDataGenerator()->create_user(['suspended' => 1]);
        set_user_preference('message_provider_local_chronifycompliance_nduesoon_enabled', 'none', $off);
        $reach = notifications_coverage::reach([$on->id, $off->id, $gone->id], 'nduesoon');
        $this->assertSame(3, $reach['total']);
        $this->assertSame(1, $reach['reached']);
        $this->assertEquals([(int) $off->id => sender::OFF, (int) $gone->id => sender::SUSPENDED], $reach['missed']);

        $this->assertTrue(notifications_coverage::save_contacts([$on->id], $off->email));
        $this->assertSame($on->id . ',' . $off->id, get_config('local_chronifycompliance', 'compliancecontacts'));
        $this->assertFalse(notifications_coverage::save_contacts([], 'nobody@example.invalid'));

        $this->assertSame('A, B, C and 2 more', notifications_coverage::names(['A', 'B', 'C', 'D', 'E']));
        $this->assertSame('A, B', notifications_coverage::names(['A', 'B']));

        $data = (new notifications_coverage('admins', true))->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(5, $data['rows']);
        $this->assertNotNull($data['rows'][4]['form']);
    }
}
