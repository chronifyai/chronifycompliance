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

namespace local_chronifycompliance\privacy;

use core_privacy\local\metadata\collection;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Every table of the plugin is covered: by the Privacy API when it holds user ids, otherwise listed as holding none,
 * and every table has a retention rule in docs/data-retention.md.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\privacy\provider
 */
final class table_coverage_test extends \advanced_testcase {
    /**
     * Tables in install.xml with their fields.
     *
     * @return array Table name => field names.
     */
    private function tables(): array {
        global $CFG;
        $xml = simplexml_load_file($CFG->dirroot . '/local/chronifycompliance/db/install.xml');
        $tables = [];
        foreach ($xml->TABLES->TABLE as $table) {
            $fields = [];
            foreach ($table->FIELDS->FIELD as $field) {
                $fields[] = (string) $field['NAME'];
            }
            $tables[(string) $table['NAME']] = $fields;
        }
        return $tables;
    }

    /**
     * Tables with user ids are described to the Privacy API; the others are listed as holding no user data.
     */
    public function test_privacy_covers_every_table(): void {
        $declared = [];
        foreach (provider::get_metadata(new collection('local_chronifycompliance'))->get_collection() as $item) {
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $declared[$item->get_name()] = array_keys($item->get_privacy_fields());
            }
        }
        foreach ($this->tables() as $table => $fields) {
            $userfields = array_filter(
                $fields,
                fn($f) => in_array($f, ['userid', 'usermodified', 'graderid', 'teacherid'], true) || str_ends_with($f, 'by')
            );
            if ($userfields) {
                $this->assertArrayHasKey($table, $declared, "{$table} holds user ids");
                $this->assertSame([], array_diff($userfields, $declared[$table]), "{$table}: every user id field is described");
                $this->assertNotContains($table, provider::NO_USER_DATA);
            } else {
                $this->assertContains($table, provider::NO_USER_DATA, "{$table} has no user ids and is listed as such");
            }
        }
        $this->assertSame([], array_diff(provider::NO_USER_DATA, array_keys($this->tables())), 'No stale names');
    }

    /**
     * Every table has a retention rule in the data retention page.
     */
    public function test_retention_documented(): void {
        global $CFG;
        $doc = file_get_contents($CFG->dirroot . '/local/chronifycompliance/docs/data-retention.md');
        foreach (array_keys($this->tables()) as $table) {
            $tick = chr(96);
            $this->assertStringContainsString($tick . str_replace('local_chronifycompliance_', '', $table) . $tick, $doc, $table);
        }
    }
}
