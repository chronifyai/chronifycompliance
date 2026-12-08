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

namespace local_chronifycompliance\check\security;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\site_auditor;
use local_chronifycompliance\fix\fixer;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(privacyofficer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sitepolicy::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(dataretention::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(datarequests::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(profilevisibility::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(logging::class)]
/**
 * Tests of the privacy and logging checks added for GDPR and FERPA.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\check\security\privacyofficer
 * @covers \local_chronifycompliance\check\security\sitepolicy
 * @covers \local_chronifycompliance\check\security\dataretention
 * @covers \local_chronifycompliance\check\security\datarequests
 * @covers \local_chronifycompliance\check\security\profilevisibility
 * @covers \local_chronifycompliance\check\security\logging
 */
final class privacy_checks_test extends \advanced_testcase {
    /**
     * Run one check.
     *
     * @param string $id
     * @return array
     */
    private function run_check(string $id): array {
        check_registry::reset();
        return check_registry::get_check($id)->run(new audit_context(get_site()));
    }

    /**
     * Messages of a check's findings.
     *
     * @param string $id
     * @return string[]
     */
    private function messages(string $id): array {
        return array_map(fn($f) => $f->messagekey, $this->run_check($id));
    }

    /**
     * Privacy officer: contact off is fixable Warning, no role is Info.
     */
    public function test_privacyofficer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        site_scenario::get_all()['privacyofficer']->fail($this->getDataGenerator());
        $findings = $this->run_check('privacyofficer');
        $this->assertSame(
            ['check:privacyofficer:messagecontact', 'check:privacyofficer:messagerole'],
            array_map(fn($f) => $f->messagekey, $findings)
        );
        $this->assertSame(base_check::SEVERITY_INFO, $findings[1]->severity);

        foreach (array_keys(check_registry::get_checks()) as $id) {
            set_config('enabled_' . $id, (int) ($id === 'privacyofficer'), 'local_chronifycompliance');
        }
        check_registry::reset();
        site_auditor::audit();
        $fixable = array_values(array_filter(finding_store::get_course_findings((int) SITEID), fn($f) => $f->fixable));
        $this->assertCount(1, $fixable);
        $result = fixer::apply((int) $fixable[0]->id, [], (int) get_admin()->id);
        $this->assertTrue($result->success);
        $this->assertSame('1', (string) get_config('tool_dataprivacy', 'contactdataprotectionofficer'));
        fixer::undo($result->fixlogid, (int) get_admin()->id);
        $this->assertSame('0', (string) get_config('tool_dataprivacy', 'contactdataprotectionofficer'));
    }

    /**
     * Site policy: core page, then the Policies tool with and without a required active policy.
     */
    public function test_sitepolicy(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('sitepolicyhandler', '');
        set_config('sitepolicy', '');
        $this->assertSame(['check:sitepolicy:message'], $this->messages('sitepolicy'));
        set_config('sitepolicy', 'https://example.com/policy');
        $this->assertSame([], $this->messages('sitepolicy'));

        set_config('sitepolicyhandler', 'tool_policy');
        $this->assertSame(['check:sitepolicy:messagetool'], $this->messages('sitepolicy'));
        $policy = $DB->insert_record('tool_policy', ['sortorder' => 1, 'currentversionid' => null]);
        $version = [
            'name' => 'Privacy', 'type' => 1, 'audience' => 0, 'archived' => 0, 'usermodified' => 2,
            'timecreated' => time(), 'timemodified' => time(), 'policyid' => $policy, 'agreementstyle' => 0,
            'optional' => 1, 'revision' => '1', 'summary' => 'S', 'summaryformat' => 1, 'content' => 'C',
            'contentformat' => 1,
        ];
        $DB->set_field('tool_policy', 'currentversionid', $DB->insert_record('tool_policy_versions', $version), ['id' => $policy]);
        $this->assertSame(['check:sitepolicy:messagetool'], $this->messages('sitepolicy'), 'An optional policy is not enough');
        $draft = $DB->insert_record('tool_policy_versions', ['optional' => 0] + $version);
        $this->assertSame(['check:sitepolicy:messagetool'], $this->messages('sitepolicy'), 'A version that is not current');
        $DB->set_field('tool_policy', 'currentversionid', $draft, ['id' => $policy]);
        $this->assertSame([], $this->messages('sitepolicy'));
    }

    /**
     * Data retention: missing purposes name the levels; the task off is its own finding.
     */
    public function test_dataretention(): void {
        $this->resetAfterTest();
        site_scenario::get_all()['dataretention']->fail($this->getDataGenerator());
        $findings = $this->run_check('dataretention');
        $this->assertCount(2, $findings);
        $this->assertStringContainsString('the site, users', $findings[0]->get_message());
        $this->assertSame('check:dataretention:messagetask', $findings[1]->messagekey);
        site_scenario::get_all()['dataretention']->pass($this->getDataGenerator());
        $this->assertSame([], $this->run_check('dataretention'));
    }

    /**
     * Data requests: only requests still waiting after 30 days count.
     */
    public function test_datarequests(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $request = ['type' => 1, 'userid' => $user->id, 'requestedby' => $user->id];
        $DB->insert_record('tool_dataprivacy_request', $request + ['status' => 0, 'timecreated' => time() - 10 * DAYSECS]);
        $DB->insert_record('tool_dataprivacy_request', $request + ['status' => 5, 'timecreated' => time() - 90 * DAYSECS]);
        $this->assertSame([], $this->run_check('datarequests'), 'Recent or completed requests are fine');
        $DB->insert_record('tool_dataprivacy_request', $request + ['status' => 2, 'timecreated' => time() - 45 * DAYSECS]);
        $DB->insert_record('tool_dataprivacy_request', $request + ['status' => 3, 'timecreated' => time() - 35 * DAYSECS]);
        $findings = $this->run_check('datarequests');
        $this->assertCount(1, $findings);
        $this->assertStringContainsString('30 days: 2. The oldest has waited 45 days', $findings[0]->get_message());
    }

    /**
     * Profiles: open profiles are a setting fix; forcing log in for the whole site also passes.
     */
    public function test_profilevisibility(): void {
        $this->resetAfterTest();
        site_scenario::get_all()['profilevisibility']->fail($this->getDataGenerator());
        $findings = $this->run_check('profilevisibility');
        $this->assertCount(1, $findings);
        $this->assertSame('forceloginforprofiles', $findings[0]->details['fix']['name']);
        set_config('forcelogin', 1);
        $this->assertSame([], $this->run_check('profilevisibility'));
    }

    /**
     * Logging: no store is Critical; a store that is not installed does not count.
     */
    public function test_logging(): void {
        $this->resetAfterTest();
        set_config('enabled_stores', 'logstore_nosuchstore', 'tool_log');
        $findings = $this->run_check('logging');
        $this->assertCount(1, $findings);
        $this->assertSame(base_check::SEVERITY_CRITICAL, $findings[0]->severity);
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        $this->assertSame([], $this->run_check('logging'));
    }
}
