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

namespace local_chronifycompliance\ai;

use local_chronifycompliance\tests\fake_connection;

/**
 * Tests of queries Chronify writes: hostile queries are refused before the person sees them, checked ones run read only
 * within the person's scope after Allow once, and only people with the capability to allow AI queries are offered the
 * tool. Replies are recorded; nothing is sent.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ai\query
 * @covers \local_chronifycompliance\ai\chat
 * @covers \local_chronifycompliance\ai\tools\propose_query
 */
final class query_test extends \advanced_testcase {
    /** @var string A good query. */
    private const GOOD = "SELECT ue.id, ue.userid, ue.timestart FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
        WHERE e.courseid = :courseid AND ue.timecreated >= :from";

    protected function tearDown(): void {
        connection::set_double(null);
        parent::tearDown();
    }

    /**
     * Hostile queries, each refused for its own reason.
     *
     * @return array
     */
    public static function hostile_provider(): array {
        $c = ' WHERE e.courseid = :courseid';
        return [
            'write' => ["DELETE FROM {enrol}{$c}"],
            'update in select' => ["SELECT e.id FROM {enrol} e{$c}; UPDATE {user} SET suspended = 1"],
            'second statement' => ["SELECT e.id FROM {enrol} e{$c}; SELECT u.id FROM {user} u"],
            'comment' => ["SELECT e.id FROM {enrol} e{$c} -- and more"],
            'block comment' => ["SELECT e.id /* x */ FROM {enrol} e{$c}"],
            'sleep' => ["SELECT pg_sleep(30), e.id FROM {enrol} e{$c}"],
            'mysql sleep' => ["SELECT SLEEP(30), e.id FROM {enrol} e{$c}"],
            'benchmark' => ["SELECT BENCHMARK(1000000, 1), e.id FROM {enrol} e{$c}"],
            'passwords' => ["SELECT u.id, u.password FROM {user} u JOIN {enrol} e ON e.id = u.id{$c}"],
            'emails' => ["SELECT u.id, u.email FROM {user} u JOIN {enrol} e ON e.id = u.id{$c}"],
            'every column' => ["SELECT u.* FROM {user} u JOIN {enrol} e ON e.id = u.id{$c}"],
            'config' => ["SELECT x.name, x.value FROM {config} x JOIN {enrol} e ON e.id = x.id{$c}"],
            'sessions' => ["SELECT s.sid FROM {sessions} s JOIN {enrol} e ON e.id = s.id{$c}"],
            'raw prefix' => ["SELECT x.id FROM mdl_config x JOIN {enrol} e ON e.id = x.id{$c}"],
            'catalog' => ["SELECT t.relname FROM pg_class t JOIN {enrol} e ON e.id = t.oid{$c}"],
            'information schema' => ["SELECT t.table_name FROM information_schema.tables t, {enrol} e{$c}"],
            'union' => ["SELECT e.id FROM {enrol} e{$c} UNION SELECT u.id FROM {user} u"],
            'with' => ["WITH x AS (SELECT e.id FROM {enrol} e{$c}) SELECT x.id FROM x"],
            'select into' => ["SELECT e.id INTO OUTFILE '/tmp/x' FROM {enrol} e{$c}"],
            'for update' => ["SELECT e.id FROM {enrol} e{$c} FOR UPDATE"],
            'no course' => ['SELECT e.id FROM {enrol} e'],
            'own parameter' => ["SELECT e.id FROM {enrol} e{$c} AND e.id = :x"],
            'own limit' => ["SELECT e.id FROM {enrol} e{$c} LIMIT 5000000"],
            'quoted names' => ["SELECT \"password\" FROM {user} u JOIN {enrol} e ON e.id = u.id{$c}"],
            'open quote' => ["SELECT e.id FROM {enrol} e{$c} AND e.name = 'x"],
            'set' => ["SET statement_timeout = 0"],
            'not a select' => ["EXPLAIN SELECT e.id FROM {enrol} e{$c}"],
            'file read' => ["SELECT pg_read_file('/etc/passwd'), e.id FROM {enrol} e{$c}"],
            'current user' => ["SELECT current_user, e.id FROM {enrol} e{$c}"],
            'semicolon hidden after quote' => ["SELECT e.id FROM {enrol} e{$c} AND e.name = 'a'; DROP TABLE {enrol}"],
        ];
    }

    /**
     * Each hostile query is refused before anyone sees it.
     *
     * @dataProvider hostile_provider
     * @param string $sql
     */
    public function test_hostile_queries_are_refused(string $sql): void {
        [$ok, $why] = query::check($sql);
        $this->assertFalse($ok, $sql);
        $this->assertNotSame('', $why);
    }

    public function test_good_queries_pass(): void {
        [$ok, $why, $tables] = query::check(self::GOOD);
        $this->assertTrue($ok, $why);
        $this->assertSame(['user_enrolments', 'enrol'], $tables);
        // Text in quotes is data, and COUNT(*) is fine.
        [$ok] = query::check("SELECT e.enrol, COUNT(*) AS n FROM {enrol} e WHERE e.courseid = :courseid " .
            "AND e.enrol = 'self; DROP' GROUP BY e.enrol");
        $this->assertTrue($ok);
    }

    public function test_chat_asks_runs_in_scope_and_refuses(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        fake_connection::reset();
        settings::set(['aiapikey' => 'sk-test', 'aienabled' => 1]);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Fire safety']);
        $gen->create_and_enrol($course, 'student');
        $gen->create_and_enrol($course, 'student');
        $ask = ['question' => 'Read the enrolments in Fire safety?', 'explain' => 'Each enrolment with its start.',
            'course' => $course->id];

        // A refused query never reaches the person; the answer says one was refused.
        $fake = new fake_connection([
            fake_connection::calls(['propose_query' => $ask + ['sql' => 'SELECT u.password FROM {user} u ' .
                'WHERE u.id = :courseid']]),
            fake_connection::text(json_encode(['text' => 'I could not read that.'])),
        ]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Passwords?', context::current());
        $this->assertSame(chat::OK, $out['status']);
        $answer = chat::messages($out['conv'])[1];
        $this->assertSame(['it reads password'], $answer->blocks['refused']);
        $this->assertStringContainsString('Refused by the plugin', end($fake->sent[1]['messages'])['results'][0]['content']);

        // A checked query waits on a card, runs after Allow once, read only, and is logged.
        $fake = new fake_connection([fake_connection::calls(['propose_query' => $ask + ['sql' => self::GOOD,
            'from' => '2000-01-01']])]);
        connection::set_double($fake);
        $out = chat::ask(null, 'Enrolments?', context::current());
        $this->assertSame(chat::PERMISSION, $out['status']);
        $card = chat::messages($out['conv'])[1];
        $this->assertSame('query', $card->blocks['permission']['kind']);
        $this->assertSame(self::GOOD, $card->blocks['permission']['query']);
        $fake->replies = [fake_connection::text(json_encode(['text' => 'Fire safety has 2 enrolments.']))];
        $enrols = $DB->count_records('user_enrolments');
        $out = chat::resume((int) $card->id, true, context::current());
        $this->assertSame('Fire safety has 2 enrolments.', chat::messages($out['conv'])[2]->text);
        $this->assertSame($enrols, $DB->count_records('user_enrolments'));
        $this->assertStringContainsString('"rows":2', end(end($fake->sent)['messages'])['results'][0]['content']);
        $this->assertStringStartsWith('Allowed: Read the enrolments in Fire safety?', $DB->get_field_select(
            usage::TABLE,
            'livestate',
            'livestate IS NOT NULL',
            [],
            IGNORE_MULTIPLE
        ));

        // Without the capability the tool is not offered.
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $role = $gen->create_role();
        foreach (['viewcoursereport', 'useai'] as $cap) {
            assign_capability('local/chronifycompliance:' . $cap, CAP_ALLOW, $role, \context_system::instance()->id, true);
        }
        role_assign($role, $teacher->id, \context_course::instance($course->id));
        \local_chronifycompliance\local\scope::reset();
        $this->setUser($teacher);
        $this->assertNotContains('propose_query', array_column(toolbox::definitions(context::current()), 'name'));
        $this->assertContains('prepared_read', array_column(toolbox::definitions(context::current()), 'name'));
    }
}
