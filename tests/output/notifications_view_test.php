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

use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\tests\notify\fixture_notification;

#[\PHPUnit\Framework\Attributes\CoversClass(notifications_view::class)]
/**
 * Tests for the Notifications page: the list, filters, the edit panel and the preview as a real person.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\output\notifications_view
 */
final class notifications_view_test extends \advanced_testcase {
    /** @var fixture_notification */
    private fixture_notification $n;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->n = new fixture_notification();
        registry::set_extra([$this->n]);
    }

    protected function tearDown(): void {
        registry::reset();
        parent::tearDown();
    }

    /**
     * Export the page.
     *
     * @param string $filter
     * @param string $edit
     * @param array $options
     * @return array
     */
    private function export(string $filter = 'all', string $edit = '', array $options = []): array {
        global $PAGE;
        return (new notifications_view($filter, $edit, $options))->export_for_template($PAGE->get_renderer('core'));
    }

    public function test_list_and_filters(): void {
        $data = $this->export('teacher');
        $this->assertCount(1, $data['groups']);
        $this->assertSame('Teachers', $data['groups'][0]['name']);
        $rows = array_column($data['groups'][0]['rows'], null, 'id');
        $this->assertFalse($rows['fixture']['on']);
        $this->assertSame('Right away', $rows['fixture']['when']);
        $this->assertSame('Once per problem', $rows['fixture']['limit']);
        $this->assertNull($data['drawer']);

        // Only the two critical alerts and Your week with Chronify, to administrators, are on.
        $on = $this->export('on')['groups'];
        $this->assertCount(1, $on);
        $this->assertSame('Administrators', $on[0]['name']);
        $this->assertCount(3, $on[0]['rows']);
        registry::save($this->n, ['enabled' => true]);
        $this->assertCount(2, $this->export('on')['groups']);
        $total = count(registry::all());
        $this->assertSame("{$total} notifications, 4 on", $this->export()['heading']);
    }

    public function test_drawer_previews_a_real_person(): void {
        $maria = $this->getDataGenerator()->create_user(['firstname' => 'Maria', 'lastname' => 'Lopez']);
        $james = $this->getDataGenerator()->create_user(['firstname' => 'James', 'lastname' => 'Okafor']);
        $this->n->items = [new item('a', [$maria->id, $james->id], [], new \moodle_url('/'))];

        $drawer = $this->export('all', 'fixture')['drawer'];
        $this->assertSame('fixture', $drawer['id']);
        $this->assertStringContainsString('Maria Lopez', $drawer['previewlabel']);
        $this->assertSame('About a', $drawer['subject']);

        $drawer = $this->export('all', 'fixture', ['preview' => $james->id, 'choose' => 1])['drawer'];
        $this->assertStringContainsString('James Okafor', $drawer['previewlabel']);
        $this->assertCount(2, $drawer['people']);

        // Nobody needs it: an example for the administrator.
        $this->n->items = [];
        $drawer = $this->export('all', 'fixture')['drawer'];
        $this->assertStringContainsString(fullname(get_admin()), $drawer['previewlabel']);
        $this->assertSame('About sample', $drawer['subject']);
    }

    public function test_learner_notifications_need_site_configuration(): void {
        $user = $this->getDataGenerator()->create_user();
        $role = $this->getDataGenerator()->create_role();
        assign_capability(notifications_view::CAPABILITY, CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $user->id, \context_system::instance());
        $this->setUser($user);
        $this->assertTrue(notifications_view::can_switch($this->n));
        $learner = new class extends fixture_notification {
            /**
             * Audience.
             *
             * @return string
             */
            public function get_audience(): string {
                return self::LEARNER;
            }
        };
        $this->assertFalse(notifications_view::can_switch($learner));
    }
}
