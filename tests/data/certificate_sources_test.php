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

namespace local_chronifycompliance\data;

use local_chronifycompliance\data\datasets\certifications;
use local_chronifycompliance\learner\training_data;

/**
 * Certificates from whichever certificate plugin a site has: Moodle's Certificate manager and Custom certificate.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\data\datasets\certifications
 */
final class certificate_sources_test extends \advanced_testcase {
    /** @var string[] Tables made for the test, the shape of the two plugins' own. */
    private const TABLES = ['tool_certificate_templates', 'tool_certificate_issues', 'customcert', 'customcert_issues'];

    /**
     * The plugins' tables, as far as the dataset reads them.
     */
    private function make_tables(): void {
        global $DB;
        $dbman = $DB->get_manager();
        $fields = [
            'tool_certificate_templates' => ['name' => XMLDB_TYPE_CHAR],
            'tool_certificate_issues' => ['userid' => XMLDB_TYPE_INTEGER, 'templateid' => XMLDB_TYPE_INTEGER,
                'courseid' => XMLDB_TYPE_INTEGER, 'timecreated' => XMLDB_TYPE_INTEGER, 'expires' => XMLDB_TYPE_INTEGER,
                'archived' => XMLDB_TYPE_INTEGER],
            'customcert' => ['course' => XMLDB_TYPE_INTEGER, 'name' => XMLDB_TYPE_CHAR],
            'customcert_issues' => ['userid' => XMLDB_TYPE_INTEGER, 'customcertid' => XMLDB_TYPE_INTEGER,
                'timecreated' => XMLDB_TYPE_INTEGER],
        ];
        foreach ($fields as $name => $columns) {
            $table = new \xmldb_table($name);
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            foreach ($columns as $column => $type) {
                $table->add_field(
                    $column,
                    $type,
                    $type === XMLDB_TYPE_CHAR ? '255' : '10',
                    null,
                    XMLDB_NOTNULL,
                    null,
                    $type === XMLDB_TYPE_CHAR ? null : '0'
                );
            }
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            if (!$dbman->table_exists($table)) {
                $dbman->create_table($table);
            }
        }
    }

    protected function tearDown(): void {
        global $DB;
        $dbman = $DB->get_manager();
        foreach (self::TABLES as $name) {
            $table = new \xmldb_table($name);
            if ($dbman->table_exists($table)) {
                $dbman->drop_table($table);
            }
        }
        parent::tearDown();
    }

    public function test_no_certificate_plugin(): void {
        $this->resetAfterTest();
        $this->assertSame([], certifications::sources());
    }

    public function test_certificates_from_both_plugins_with_or_without_expiry(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->make_tables();
        $this->assertSame(['tool_certificate', 'mod_customcert'], certifications::sources());
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Safety basics']);
        $user = $this->getDataGenerator()->create_user();
        $now = time();
        $template = $DB->insert_record('tool_certificate_templates', ['name' => 'Workplace safety']);
        $other = $DB->insert_record('tool_certificate_templates', ['name' => 'First aid']);
        // One that never expires, one that lapsed, and an archived one from before a course reset.
        $DB->insert_record('tool_certificate_issues', ['userid' => $user->id, 'templateid' => $template,
            'courseid' => $course->id, 'timecreated' => $now - 10 * DAYSECS, 'expires' => 0, 'archived' => 0]);
        $DB->insert_record('tool_certificate_issues', ['userid' => $user->id, 'templateid' => $other,
            'courseid' => 0, 'timecreated' => $now - 400 * DAYSECS, 'expires' => $now - DAYSECS, 'archived' => 0]);
        $DB->insert_record('tool_certificate_issues', ['userid' => $user->id, 'templateid' => $template,
            'courseid' => $course->id, 'timecreated' => $now - 900 * DAYSECS, 'expires' => 0, 'archived' => 1]);
        $customcert = $DB->insert_record('customcert', ['course' => $course->id, 'name' => 'Course certificate']);
        $DB->insert_record('customcert_issues', ['userid' => $user->id, 'customcertid' => $customcert,
            'timecreated' => $now - 3 * DAYSECS]);

        refresher::refresh(dataset_registry::get_dataset('certifications'));

        $certs = training_data::certificates((int) $user->id, $now);
        $this->assertCount(3, $certs);
        $byname = array_column($certs, null, 'name');
        $this->assertSame(0, $byname['Workplace safety']->expires);
        $this->assertSame($now - 10 * DAYSECS, $byname['Workplace safety']->timecompleted);
        $this->assertSame(training_data::VALID, $byname['Workplace safety']->state);
        $this->assertSame(training_data::LAPSED, $byname['First aid']->state);
        $this->assertSame(0, $byname['Course certificate']->expires);
        $this->assertSame('Safety basics', $byname['Course certificate']->course);
        $this->assertSame(training_data::VALID, $byname['Course certificate']->state);
        // Certificates that never expire are not renewals: they are not overdue and not in the renewals report.
        refresher::refresh(dataset_registry::get_dataset('overdue'));
        $overdue = \local_chronifycompliance\data\datasets\overdue::TABLE;
        $this->assertSame(1, $DB->count_records($overdue, ['userid' => $user->id]));
    }
}
