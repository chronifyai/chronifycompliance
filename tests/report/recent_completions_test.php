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

use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\report\reports\activeusers;

/**
 * Recent completions on Active users: the time for today's, the date and time for older ones.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\report\reports\activeusers
 */
final class recent_completions_test extends \advanced_testcase {
    public function test_older_completions_show_the_date(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setTimezone('America/New_York');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $now = make_timestamp(2026, 12, 11, 16, 0);
        $DB->insert_record(activity::TABLE_COMPL, ['courseid' => $course->id, 'userid' => $user->id,
            'timecompleted' => make_timestamp(2026, 12, 11, 9, 5)]);
        $DB->insert_record(activity::TABLE_COMPL, ['courseid' => $course->id, 'userid' => $other->id,
            'timecompleted' => make_timestamp(2026, 2, 10, 21, 16)]);
        $items = activeusers::recent_completions(8, $now);
        $this->assertSame(['9:05 AM', 'Feb 10, 2026 9:16 PM'], array_column($items, 'time'));
    }
}
