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

namespace local_chronifycompliance\task;

#[\PHPUnit\Framework\Attributes\CoversClass(cleanup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\observer::class)]
/**
 * Retention rules added in step F2: old fixes and fixed findings, and learner activity of deleted users.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\task\cleanup
 * @covers \local_chronifycompliance\observer
 */
final class cleanup_retention_test extends \advanced_testcase {
    /**
     * A finding and a fix of a given age.
     *
     * @param string $status
     * @param int $age Seconds.
     * @return int Finding id.
     */
    private function fixed(string $status, int $age): int {
        global $DB;
        $time = time() - $age;
        $findingid = $DB->insert_record('local_chronifycompliance_finding', ['courseid' => SITEID, 'checkid' => 'webservices',
            'component' => 'local_chronifycompliance', 'severity' => 1, 'baseseverity' => 1, 'fingerprint' => sha1(random_string()),
            'status' => $status, 'messagekey' => 'x', 'timecreated' => $time, 'timemodified' => $time]);
        $DB->insert_record('local_chronifycompliance_fixlog', ['findingid' => $findingid, 'courseid' => SITEID,
            'checkid' => 'webservices', 'fixtype' => 'setting', 'userid' => 2, 'valuebefore' => '{}', 'valueafter' => '{}',
            'timecreated' => $time, 'timemodified' => $time]);
        return $findingid;
    }

    /**
     * Fixes older than two years go, with their fixed findings; newer fixes and open findings stay.
     */
    public function test_old_fixes(): void {
        global $DB;
        $this->resetAfterTest();
        $old = $this->fixed('fixed', 800 * DAYSECS);
        $recent = $this->fixed('fixed', 10 * DAYSECS);
        $reopened = $this->fixed('open', 800 * DAYSECS);
        ob_start();
        (new cleanup())->execute();
        ob_end_clean();
        $this->assertFalse($DB->record_exists('local_chronifycompliance_finding', ['id' => $old]));
        $this->assertTrue($DB->record_exists('local_chronifycompliance_finding', ['id' => $recent]));
        $this->assertTrue($DB->record_exists('local_chronifycompliance_finding', ['id' => $reopened]), 'Open findings stay');
        $this->assertSame(1, $DB->count_records('local_chronifycompliance_fixlog'));
    }

    /**
     * Deleting a user removes their activity at once; cleanup catches any left behind.
     */
    public function test_deleted_users(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        foreach ([$user, $other] as $u) {
            $DB->insert_record('local_chronifycompliance_actday', ['day' => 20261201, 'userid' => $u->id, 'courseid' => 1,
                'events' => 3]);
            $DB->insert_record('local_chronifycompliance_compl', ['courseid' => 1, 'userid' => $u->id, 'timecompleted' => 1]);
        }
        delete_user($user);
        $this->assertFalse($DB->record_exists('local_chronifycompliance_actday', ['userid' => $user->id]));
        $this->assertFalse($DB->record_exists('local_chronifycompliance_compl', ['userid' => $user->id]));

        // Rows left by a user deleted without the event (for example directly in the database).
        $DB->set_field('user', 'deleted', 1, ['id' => $other->id]);
        ob_start();
        (new cleanup())->execute();
        ob_end_clean();
        $this->assertSame(0, $DB->count_records('local_chronifycompliance_actday'));
        $this->assertSame(0, $DB->count_records('local_chronifycompliance_compl'));
    }
}
