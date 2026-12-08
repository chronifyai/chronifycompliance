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

namespace local_chronifycompliance\check\site;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;

#[\PHPUnit\Framework\Attributes\CoversClass(server::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(opcache::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(diskspace::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tempfiles::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(adhocbacklog::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sessionstore::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(largecourses::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(backupage::class)]
/**
 * Tests of the site health checks.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\check\site\server
 * @covers \local_chronifycompliance\check\site\opcache
 * @covers \local_chronifycompliance\check\site\diskspace
 * @covers \local_chronifycompliance\check\site\tempfiles
 * @covers \local_chronifycompliance\check\site\adhocbacklog
 * @covers \local_chronifycompliance\check\site\sessionstore
 * @covers \local_chronifycompliance\check\site\largecourses
 * @covers \local_chronifycompliance\check\site\backupage
 */
final class health_checks_test extends \advanced_testcase {
    /** @var int A gigabyte. */
    private const GB = 1073741824;

    /**
     * Run a site check.
     *
     * @param string $id
     * @return finding[]
     */
    private function run_check(string $id): array {
        return check_registry::get_check($id)->run(new audit_context(get_site()));
    }

    /**
     * Opcache off, nearly full, fine, and an old note.
     */
    public function test_opcache(): void {
        $this->resetAfterTest();
        $this->assertSame([], $this->run_check('opcache'), 'No page noted it yet');
        server::set_demo(['opcache' => ['time' => time(), 'enabled' => false, 'used' => 0, 'free' => 0, 'full' => false]]);
        $this->assertSame('check:opcache:messageoff', $this->run_check('opcache')[0]->messagekey);
        server::set_demo(['opcache' => ['time' => time(), 'enabled' => true, 'used' => 97, 'free' => 3, 'full' => false]]);
        $finding = $this->run_check('opcache')[0];
        $this->assertSame('check:opcache:messagefull', $finding->messagekey);
        $this->assertSame(3, (int) $finding->messageparams['free']);
        server::set_demo(['opcache' => ['time' => time(), 'enabled' => true, 'used' => 10, 'free' => 90, 'full' => true]]);
        $this->assertCount(1, $this->run_check('opcache'));
        server::set_demo(['opcache' => ['time' => time() - 40 * DAYSECS, 'enabled' => false, 'used' => 0, 'free' => 0,
            'full' => false]]);
        $this->assertSame([], $this->run_check('opcache'), 'Too old to trust');
        // The command line never notes it.
        server::set_demo(null);
        server::note_opcache();
        $this->assertSame('', (string) get_config('local_chronifycompliance', server::OPCACHE_SETTING));
    }

    /**
     * Warning under 10% or 5 GB, critical under 5%.
     */
    public function test_diskspace(): void {
        $this->resetAfterTest();
        server::set_demo(['disk' => ['free' => 50.0 * self::GB, 'total' => 100.0 * self::GB]]);
        $this->assertSame([], $this->run_check('diskspace'));
        server::set_demo(['disk' => ['free' => 4.0 * self::GB, 'total' => 20.0 * self::GB]]);
        $this->assertSame(base_check::SEVERITY_WARNING, $this->run_check('diskspace')[0]->severity);
        server::set_demo(['disk' => ['free' => 8.0 * self::GB, 'total' => 100.0 * self::GB]]);
        $this->assertSame(base_check::SEVERITY_WARNING, $this->run_check('diskspace')[0]->severity);
        server::set_demo(['disk' => ['free' => 40.0 * self::GB, 'total' => 1000.0 * self::GB]]);
        $finding = $this->run_check('diskspace')[0];
        $this->assertSame(base_check::SEVERITY_CRITICAL, $finding->severity);
        $this->assertEquals(4, $finding->messageparams['percent']);
    }

    /**
     * Over 5 GB in the temp, cache and trash folders, counted in full or not.
     */
    public function test_tempfiles(): void {
        $this->resetAfterTest();
        server::set_demo(['folders' => ['temp' => [2 * self::GB, true], 'cache' => [2 * self::GB, true]]]);
        $this->assertSame([], $this->run_check('tempfiles'));
        server::set_demo(['folders' => ['temp' => [4 * self::GB, true], 'cache' => [2 * self::GB, false]]]);
        $finding = $this->run_check('tempfiles')[0];
        $this->assertSame('check:tempfiles:messageatleast', $finding->messagekey);
        $this->assertStringContainsString('temp', $finding->messageparams['folders']);
        // Grown a quarter and over 1 GB in a week: Info.
        $week = date('Ymd', time() - 7 * DAYSECS);
        server::set_demo(['folders' => ['temp' => [3 * self::GB, true]], 'history' => [$week => 2 * self::GB]]);
        $finding = $this->run_check('tempfiles')[0];
        $this->assertSame('check:tempfiles:messagegrowing', $finding->messagekey);
        $this->assertSame(base_check::SEVERITY_INFO, $finding->severity);
        $this->assertEquals(50, $finding->messageparams['percent']);
        // Small growth, or no week old note: nothing.
        server::set_demo(['folders' => ['temp' => [2.2 * self::GB, true]], 'history' => [$week => 2 * self::GB]]);
        $this->assertSame([], $this->run_check('tempfiles'));
        server::set_demo(['folders' => ['temp' => [3 * self::GB, true]], 'history' => [date('Ymd') => 2 * self::GB]]);
        $this->assertSame([], $this->run_check('tempfiles'));

        // The nightly task notes the real folders of the test site, which are small, and keeps 60 days of totals.
        server::set_demo(null);
        set_config(server::FOLDERS_SETTING, json_encode(['time' => 0, 'folders' => [],
            'days' => ['20200101' => 5, date('Ymd', time() - DAYSECS) => 7]]), 'local_chronifycompliance');
        (new \local_chronifycompliance\task\note_server())->execute();
        $this->expectOutputRegex('/folders hold/');
        $history = server::folder_history();
        $this->assertSame([date('Ymd', time() - DAYSECS), date('Ymd')], array_map('strval', array_keys($history)));
        $this->assertSame(['temp', 'cache', 'trashdir'], array_keys(server::folders()));
    }

    /**
     * A task waiting over an hour, more than 1,000 due, and tasks that run later or are running.
     */
    public function test_adhocbacklog(): void {
        global $DB;
        $this->resetAfterTest();
        $DB->delete_records('task_adhoc');
        $task = ['component' => 'local_chronifycompliance', 'classname' => '\\local_chronifycompliance\\task\\refresh_dataset',
            'faildelay' => 0, 'customdata' => '{}', 'blocking' => 0];
        $DB->insert_record('task_adhoc', $task + ['nextruntime' => time() - 600, 'timecreated' => time() - 600]);
        $DB->insert_record('task_adhoc', $task + ['nextruntime' => time() + DAYSECS, 'timecreated' => time() - DAYSECS]);
        $DB->insert_record('task_adhoc', $task + ['nextruntime' => time() - DAYSECS, 'timecreated' => time() - DAYSECS,
            'timestarted' => time()]);
        $this->assertSame([], $this->run_check('adhocbacklog'));
        $DB->insert_record('task_adhoc', $task + ['nextruntime' => time() - 2 * HOURSECS, 'timecreated' => time() - 2 * HOURSECS]);
        $this->assertSame(2, $this->run_check('adhocbacklog')[0]->messageparams['count']);
    }

    /**
     * Database or files with many active people; a small site or Redis is fine.
     */
    public function test_sessionstore(): void {
        global $DB;
        $this->resetAfterTest();
        server::set_demo(['sessions' => 'file']);
        $this->assertSame([], $this->run_check('sessionstore'), 'A small site');
        $now = time();
        $users = [];
        for ($i = 0; $i < 1000; $i++) {
            $users[] = ['username' => 'u' . $i, 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => 1, 'lastaccess' => $now,
                'timecreated' => $now];
        }
        $DB->insert_records('user', $users);
        $this->assertSame('check:sessionstore:message:file', $this->run_check('sessionstore')[0]->messagekey);
        server::set_demo(['sessions' => 'redis']);
        $this->assertSame([], $this->run_check('sessionstore'));
        server::set_demo(null);
        $this->assertNotSame('', server::sessions());
    }

    /**
     * Courses over 5 GB from the storage data, with the share in backups.
     */
    public function test_largecourses(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertSame([], $this->run_check('largecourses'), 'No storage data yet');
        $course = $this->getDataGenerator()->create_course(['shortname' => 'BIG']);
        $small = $this->getDataGenerator()->create_course();
        set_config('pass_storage', 1000, 'local_chronifycompliance');
        $row = ['pass' => 1000, 'filearea' => 'x', 'files' => 1];
        $DB->insert_record('local_chronifycompliance_filefact', $row + ['courseid' => $course->id, 'component' => 'backup',
            'bytes' => 3 * self::GB]);
        $DB->insert_record('local_chronifycompliance_filefact', $row + ['courseid' => $course->id, 'component' => 'mod_resource',
            'bytes' => 3 * self::GB]);
        $DB->insert_record('local_chronifycompliance_filefact', $row + ['courseid' => $small->id, 'component' => 'backup',
            'bytes' => self::GB]);
        $finding = $this->run_check('largecourses')[0];
        $this->assertSame(1, $finding->messageparams['count']);
        $this->assertEquals(50, $finding->messageparams['backup']);
        $this->assertStringContainsString('BIG', $finding->messageparams['names']);
    }

    /**
     * Off, nothing run yet, old, never successful and recent backups.
     */
    public function test_backupage(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('backup_auto_active', 0, 'backup');
        $this->assertSame([], $this->run_check('backupage'));
        set_config('backup_auto_active', 1, 'backup');
        $this->assertSame([], $this->run_check('backupage'), 'Nothing has run yet');
        $course = $this->getDataGenerator()->create_course();
        $id = $DB->insert_record('backup_courses', ['courseid' => $course->id, 'laststarttime' => 0, 'lastendtime' => 0,
            'laststatus' => '0', 'nextstarttime' => 0]);
        $this->assertSame('check:backupage:messagenever', $this->run_check('backupage')[0]->messagekey);
        $DB->update_record('backup_courses', ['id' => $id, 'laststatus' => '1', 'lastendtime' => time() - 9 * DAYSECS]);
        $this->assertSame('check:backupage:message', $this->run_check('backupage')[0]->messagekey);
        $DB->set_field('backup_courses', 'lastendtime', time() - DAYSECS, ['id' => $id]);
        $this->assertSame([], $this->run_check('backupage'));
    }
}
