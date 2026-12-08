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
use local_chronifycompliance\check\finding;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(adminmfa::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(inactiveadmins::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(passwordstrength::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(selfregistration::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(guestaccess::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(riskyroles::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(personaldata::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\check\security_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chronifycompliance\framework\evaluator::class)]
/**
 * Tests of the access and account checks of the Security pack, through their demo site scenarios.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\check\security\adminmfa
 * @covers \local_chronifycompliance\check\security\inactiveadmins
 * @covers \local_chronifycompliance\check\security\passwordstrength
 * @covers \local_chronifycompliance\check\security\selfregistration
 * @covers \local_chronifycompliance\check\security\guestaccess
 * @covers \local_chronifycompliance\check\security\riskyroles
 * @covers \local_chronifycompliance\check\security\personaldata
 * @covers \local_chronifycompliance\check\security_check
 * @covers \local_chronifycompliance\framework\evaluator
 */
final class access_checks_test extends \advanced_testcase {
    /** @var string[] Checks of this step, each with a site scenario. */
    private const CHECKS = ['adminmfa', 'guestaccess', 'inactiveadmins', 'passwordstrength', 'personaldata', 'riskyroles',
        'selfregistration'];

    /**
     * Run one check.
     *
     * @param string $id
     * @return finding[]
     */
    private function run_check(string $id): array {
        check_registry::reset();
        return check_registry::get_check($id)->run(new audit_context(get_site()));
    }

    /**
     * Data provider: the checks.
     *
     * @return array
     */
    public static function checks_provider(): array {
        return array_combine(self::CHECKS, array_map(fn($id) => [$id], self::CHECKS));
    }

    /**
     * Each check has a site scenario that fails and passes, is in the Security pack and links to a setting.
     *
     * @dataProvider checks_provider
     * @param string $id
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('checks_provider')]
    public function test_scenario_fails_and_passes(string $id): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $scenarios = site_scenario::get_all();
        $this->assertArrayHasKey($id, $scenarios);
        $check = check_registry::get_check($id);
        $this->assertSame(base_check::PACK_SECURITY, $check->get_pack());
        $this->assertSame(base_check::SCOPE_SITE, $check->get_scope());
        foreach (['name', 'desc'] as $key) {
            $this->assertTrue(get_string_manager()->string_exists("check:{$id}:{$key}", 'local_chronifycompliance'));
        }

        $scenarios[$id]->fail($this->getDataGenerator());
        $findings = $this->run_check($id);
        $this->assertNotEmpty($findings, "{$id} fails");
        foreach ($findings as $finding) {
            $this->assertSame((int) SITEID, $finding->courseid);
            $this->assertNotEmpty($finding->details['url'], 'Link to the setting');
            $this->assertStringNotContainsString('[[', $finding->get_message());
            if (check_registry::get_check($id) instanceof \local_chronifycompliance\check\guided_fix) {
                $this->assertTrue($finding->fixable, 'Fixed with a guided setup');
            } else {
                $this->assertFalse($finding->fixable, 'Security checks are not fixed in one click');
            }
        }

        $scenarios[$id]->pass($this->getDataGenerator());
        $this->assertSame([], $this->run_check($id), "{$id} passes");
    }

    /**
     * MFA: administrators without a set up factor are counted; a TOTP factor counts as set up.
     */
    public function test_adminmfa_counts_admins(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('enabled', 1, 'tool_mfa');
        set_config('enabled', 0, 'factor_email');
        set_config('enabled', 1, 'factor_totp');
        $findings = $this->run_check('adminmfa');
        $this->assertCount(1, $findings);
        $this->assertStringContainsString('1 of 1', $findings[0]->get_message());

        $DB->insert_record('tool_mfa', ['userid' => get_admin()->id, 'factor' => 'totp', 'revoked' => 0,
            'timecreated' => time(), 'lockcounter' => 0]);
        $this->assertSame([], $this->run_check('adminmfa'));
        $DB->set_field('tool_mfa', 'revoked', 1, ['userid' => get_admin()->id]);
        $this->assertCount(1, $this->run_check('adminmfa'), 'A revoked factor does not count');
    }

    /**
     * Password policy, guest access and self registration cases.
     */
    public function test_cases(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('passwordpolicy', 1);
        set_config('minpasswordlength', 6);
        set_config('lockoutthreshold', 5);
        $this->assertSame([['case' => 'length']], array_map(fn($f) => $f->identity, $this->run_check('passwordstrength')));
        set_config('passwordpolicy', 0);
        $this->assertSame(
            [['case' => 'off']],
            array_map(fn($f) => $f->identity, $this->run_check('passwordstrength')),
            'Policy off is reported here, not by the core check'
        );

        set_config('autologinguests', 0);
        set_config('guestloginbutton', 1);
        $course = $this->getDataGenerator()->create_course();
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['enrol' => 'guest', 'courseid' => $course->id]);
        $findings = $this->run_check('guestaccess');
        $this->assertSame([base_check::SEVERITY_INFO, base_check::SEVERITY_INFO], array_map(fn($f) => $f->severity, $findings));

        set_config('auth', 'email');
        set_config('registerauth', 'email');
        set_config('allowemailaddresses', 'example.edu');
        $findings = $this->run_check('selfregistration');
        $this->assertSame(base_check::SEVERITY_INFO, $findings[0]->severity);
        $this->assertStringContainsString('example.edu', $findings[0]->get_message());
    }

    /**
     * Administrators who sign in through a provider are not counted; when all do, the checks say it is the provider's
     * job and frameworks take no evidence from them.
     */
    public function test_sso(): void {
        global $DB;
        $this->resetAfterTest();
        site_scenario::get_all()['passwordstrength']->fail($this->getDataGenerator());
        set_config('enabled', 0, 'tool_mfa');

        // A local administrator without MFA: Critical, as before.
        $findings = $this->run_check('adminmfa');
        $this->assertSame('check:adminmfa:messageoff', $findings[0]->messagekey);

        // Every account signs in through OAuth 2.
        $guest = (int) $GLOBALS['CFG']->siteguest;
        $DB->set_field_select('user', 'auth', 'oauth2', 'deleted = 0 AND id <> :guest', ['guest' => $guest]);
        $findings = $this->run_check('adminmfa');
        $this->assertCount(1, $findings);
        $this->assertSame('check:adminmfa:messagesso', $findings[0]->messagekey);
        $this->assertSame(base_check::SEVERITY_INFO, $findings[0]->severity);
        $findings = $this->run_check('passwordstrength');
        $this->assertSame(['check:passwordstrength:messagesso'], array_column($findings, 'messagekey'));

        // Frameworks: no evidence either way.
        \local_chronifycompliance\check\site_auditor::audit();
        $states = \local_chronifycompliance\framework\evaluator::get_check_states();
        $this->assertSame('external', $states['adminmfa']['state']);
        $this->assertSame('external', $states['passwordstrength']['state']);

        // One local account again: password rules matter.
        $user = $this->getDataGenerator()->create_user(['auth' => 'manual']);
        $this->assertNotEmpty($user);
        $keys = array_column($this->run_check('passwordstrength'), 'messagekey');
        $this->assertNotContains('check:passwordstrength:messagesso', $keys);

        // With Moodle's MFA on, the Authentication type factor counts a local sign in method as covered.
        $DB->set_field('user', 'auth', 'ldap', ['id' => get_admin()->id]);
        set_config('enabled', 1, 'tool_mfa');
        set_config('enabled', 1, 'factor_auth');
        set_config('goodauth', 'ldap', 'factor_auth');
        $this->assertSame([], array_filter(
            $this->run_check('adminmfa'),
            fn($f) => $f->messagekey !== 'check:adminmfa:messagesso'
        ));
    }
}
