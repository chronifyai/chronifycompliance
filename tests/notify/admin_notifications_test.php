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

use local_chronifycompliance\notify\notifications\admin_base;

#[\PHPUnit\Framework\Attributes\CoversClass(notifications\critsecurity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\tasksfailing::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\healthdrop::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\refreshfailed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\weeklydigest::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(notifications\monthlysummary::class)]
/**
 * Tests for the notifications to administrators: what each finds, and that every notification composes its words.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\notify\notifications\critsecurity
 * @covers     \local_chronifycompliance\notify\notifications\tasksfailing
 * @covers     \local_chronifycompliance\notify\notifications\healthdrop
 * @covers     \local_chronifycompliance\notify\notifications\refreshfailed
 * @covers     \local_chronifycompliance\notify\notifications\weeklydigest
 * @covers     \local_chronifycompliance\notify\notifications\monthlysummary
 */
final class admin_notifications_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        registry::reset();
    }

    /**
     * Add an open finding on the site.
     *
     * @param string $checkid
     * @param int $severity
     */
    private function finding(string $checkid, int $severity): void {
        global $DB;
        $DB->insert_record(\local_chronifycompliance\local\finding_store::TABLE, ['courseid' => SITEID, 'checkid' => $checkid,
            'component' => 'local_chronifycompliance', 'severity' => $severity, 'baseseverity' => $severity,
            'fingerprint' => sha1($checkid), 'status' => 'open', 'messagekey' => 'x', 'timecreated' => time(),
            'timemodified' => time(), 'lastseen' => time()]);
    }

    public function test_every_notification_composes(): void {
        $this->setAdminUser();
        global $USER;
        $all = registry::all();
        $this->assertGreaterThanOrEqual(8, count($all));
        foreach ($all as $n) {
            $settings = registry::rule($n)->settings;
            $words = $n->compose($n->sample($USER), $USER, $settings);
            $this->assertNotEmpty($words['subject'], $n->get_id());
            $this->assertStringNotContainsString('{$a', $words['text'], $n->get_id());
            $this->assertStringNotContainsString('—', $words['text'] . $words['subject'], $n->get_id());
            $this->assertNotEmpty($n->get_name());
            $this->assertNotEmpty($n->get_who());
            $this->assertNotEmpty($n->get_when($settings));
            $this->assertNotEmpty($n->get_limit($settings));
            $this->assertStringContainsString('{firstname}', $n->get_standard_text(), $n->get_id());
        }
        // The two critical alerts and Your week with Chronify start on.
        $on = array_keys(array_filter($all, fn($n) => registry::rule($n)->enabled));
        $this->assertSame(['critsecurity', 'tasksfailing', 'aibriefing'], $on);
    }

    public function test_critical_alerts(): void {
        $this->finding('debugdisplay', 3);
        $this->finding('guestaccess', 2);
        $this->finding('cronstale', 2);
        $admins = array_map('intval', array_keys(get_admins()));

        $items = registry::get('critsecurity')->find([], time());
        $this->assertCount(1, $items);
        $this->assertSame($admins, $items[0]->userids);

        $items = registry::get('tasksfailing')->find([], time());
        $this->assertCount(1, $items);
        $this->assertSame(2, $items[0]->level);

        // Sent right away, also on a Sunday.
        $sink = $this->redirectMessages();
        sender::run(registry::get('critsecurity'), make_timestamp(2026, 12, 6, 12));
        $this->assertSame(1, $sink->count());
        $sink->close();
    }

    public function test_healthdrop_and_refreshfailed(): void {
        global $DB;
        $n = registry::get('healthdrop');
        $this->assertSame([], $n->find([], time()));
        // A week ago the site scored 100; with no findings now there is no drop either.
        $DB->insert_record(\local_chronifycompliance\score\health_score::TABLE, ['timecreated' => time() - 8 * DAYSECS,
            'pack' => 'overall', 'score' => 100, 'critical' => 0, 'warning' => 0, 'info' => 0]);
        $now = \local_chronifycompliance\score\health_score::site()->overall;
        $items = $n->find([], time());
        $this->assertSame($now !== null && 100 - $now >= 5 ? 1 : 0, count($items));

        $DB->insert_record(\local_chronifycompliance\data\refresher::TABLE, ['dataset' => 'activity', 'status' => 'failed',
            'highwater' => '0', 'lasterror' => 'Lost', 'timemodified' => time()]);
        $items = registry::get('refreshfailed')->find([], time());
        $this->assertCount(1, $items);
        $this->assertSame('ractivity', $items[0]->key);
    }

    public function test_weekly_digest(): void {
        global $DB;
        $n = registry::get('weeklydigest');
        $settings = registry::rule($n)->settings;
        // Nothing needs a look: skipped.
        $this->assertSame([], $n->find($settings, time()));
        $this->assertCount(1, $n->find(['skipempty' => false] + $settings, time()));

        $course = $this->getDataGenerator()->create_course(['fullname' => 'Fire safety']);
        $DB->insert_record(\local_chronifycompliance\course\week::TABLE, ['courseid' => $course->id, 'position' => 1,
            'reason' => 'stuck', 'details' => json_encode(['count' => 4, 'name' => 'Module 3', 'overdue' => 1]),
            'timecreated' => time()]);
        $items = $n->find($settings, time());
        $this->assertCount(1, $items);
        $this->assertSame(1, $items[0]->a['count']);
        $user = get_admin();
        $words = $n->compose($items[0], $user, $settings);
        $this->assertStringContainsString('Fire safety', $words['text']);
        $this->assertStringContainsString('Fire safety', $words['html']);
    }

    public function test_monthly_summary(): void {
        $items = registry::get('monthlysummary')->find([], make_timestamp(2026, 12, 1, 8));
        $this->assertCount(1, $items);
        $this->assertSame('m2026-12', $items[0]->key);
        $this->assertStringContainsString('November', $items[0]->a['month']);
    }
}
