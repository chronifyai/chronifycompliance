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

use local_chronifycompliance\notify\notifications\compliance_base;
use local_chronifycompliance\notify\notifications\manager_base;

#[\PHPUnit\Framework\Attributes\CoversClass(notifications\manager_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\teamsummary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\teamoverdue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\compliance_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\quarterlyreview::class)]
/**
 * Tests for the notifications to managers (their team by category) and to the compliance contact.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\notifications\manager_base
 * @covers     \local_chronifycompliance\notify\notifications\teamsummary
 * @covers     \local_chronifycompliance\notify\notifications\teamoverdue
 * @covers     \local_chronifycompliance\notify\notifications\compliance_base
 * @covers     \local_chronifycompliance\notify\notifications\quarterlyreview
 */
final class manager_notifications_test extends \advanced_testcase {
    public function test_team_by_category(): void {
        global $DB;
        $this->resetAfterTest();
        registry::reset();
        set_config('pass_overdue', 1, 'local_chronifycompliance');
        $kitchen = $this->getDataGenerator()->create_category(['name' => 'Kitchen']);
        $office = $this->getDataGenerator()->create_category(['name' => 'Office']);
        $sub = $this->getDataGenerator()->create_category(['name' => 'Pastry', 'parent' => $kitchen->id]);
        $c1 = $this->getDataGenerator()->create_course(['category' => $sub->id]);
        $c2 = $this->getDataGenerator()->create_course(['category' => $office->id]);
        $manager = $this->getDataGenerator()->create_user();
        $boss = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($roleid, $manager->id, \context_coursecat::instance($kitchen->id));
        role_assign($roleid, $boss->id, \context_system::instance());
        $now = time();
        foreach ([[$c1, $now - 2 * DAYSECS], [$c2, $now - 2 * DAYSECS], [$c2, $now + 3 * DAYSECS]] as $i => [$course, $due]) {
            $DB->insert_record('local_chronifycompliance_odue', ['pass' => 1, 'courseid' => $course->id, 'userid' => 100 + $i,
                'kind' => 'required', 'name' => 'X', 'due' => $due, 'timecompleted' => 0, 'progress' => 0, 'lastaccess' => 0]);
        }
        $managers = manager_base::managers();
        $this->assertArrayHasKey((int) $manager->id, $managers);

        $items = array_column(array_map(
            fn($i) => ['u' => $i->userids[0], 'a' => $i->a],
            registry::get('teamsummary')->find([], $now)
        ), 'a', 'u');
        $this->assertSame(['overdue' => 1, 'duesoon' => 0], $items[(int) $manager->id]);
        $this->assertSame(['overdue' => 2, 'duesoon' => 1], $items[(int) $boss->id]);

        $items = array_column(array_map(
            fn($i) => ['u' => $i->userids[0], 'l' => $i->level],
            registry::get('teamoverdue')->find([], $now)
        ), 'l', 'u');
        $this->assertSame(1, $items[(int) $manager->id]);
        $this->assertSame(2, $items[(int) $boss->id]);
    }

    public function test_compliance_contact(): void {
        $this->resetAfterTest();
        registry::reset();
        // Without a choice: the privacy officers, else the administrators.
        $this->assertSame(array_map('intval', array_keys(get_admins())), compliance_base::contacts());
        $officer = $this->getDataGenerator()->create_user();
        set_config(compliance_base::SETTING, $officer->id, 'local_chronifycompliance');
        $this->assertSame([(int) $officer->id], compliance_base::contacts());
        $items = registry::get('quarterlyreview')->find([], make_timestamp(2027, 1, 1, 9));
        $this->assertSame('q2027-1', $items[0]->key);
        $this->assertSame([(int) $officer->id], $items[0]->userids);
    }
}
