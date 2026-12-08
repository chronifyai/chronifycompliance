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

namespace local_chronifycompliance\fixhelp;

use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\external\record_expert_request;
use local_chronifycompliance\external\recheck_finding;
use local_chronifycompliance\external\save_fix_progress;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\tests\demo\seeder;

#[\PHPUnit\Framework\Attributes\CoversClass(save_fix_progress::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(recheck_finding::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(record_expert_request::class)]
/**
 * Web services of Fix it for me: save progress, Check again, record a request to the experts.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\external\save_fix_progress
 * @covers \local_chronifycompliance\external\recheck_finding
 * @covers \local_chronifycompliance\external\record_expert_request
 */
final class external_test extends \advanced_testcase {
    /**
     * The services work for administrators and need the course report capability.
     */
    public function test_services(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $courseid = seeder::seed(['nocriteria'])['nocriteria'];
        course_auditor::audit($courseid, true);
        $finding = array_values(finding_store::get_course_findings($courseid))[0];

        $result = save_fix_progress::execute((int) $finding->id, ['change']);
        $this->assertTrue($result['success']);
        $this->assertSame(['change'], progress::get((int) $finding->id));

        $result = \core_external\external_api::clean_returnvalue(
            recheck_finding::execute_returns(),
            recheck_finding::execute((int) $finding->id)
        );
        $this->assertSame(recheck::OPEN, $result['state']);

        $result = record_expert_request::execute([(int) $finding->id, (int) $finding->id]);
        $this->assertStringStartsWith('ChronifyAI Experts asked ', $result['label']);
        $this->assertCount(1, expert::get_asked([(int) $finding->id]));
        $result = record_expert_request::execute([(int) $finding->id], 'kanonik');
        $this->assertStringStartsWith('Kanonik Experts asked ', $result['label'], 'The team the email went to');

        // Someone without the course report (not enrolled, no capability) is refused.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\moodle_exception::class);
        recheck_finding::execute((int) $finding->id);
    }
}
