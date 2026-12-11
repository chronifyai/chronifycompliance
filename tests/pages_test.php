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

namespace local_chronifycompliance;

/**
 * The plugin's pages load what they use.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class pages_test extends \basic_testcase {
    /**
     * Every page that sends a file loads lib/filelib.php itself: send_file() lives there, and other code loading it first
     * cannot be counted on.
     */
    public function test_pages_that_send_files_load_filelib(): void {
        $checked = 0;
        foreach (glob(__DIR__ . '/../*.php') as $page) {
            $code = file_get_contents($page);
            if (!preg_match('/\bsend_(stored_)?file\(/', $code)) {
                continue;
            }
            $checked++;
            $this->assertMatchesRegularExpression(
                "~require_once\(\\\$CFG->libdir \. '/filelib\.php'\)~",
                $code,
                basename($page) . ' sends a file without loading filelib.php'
            );
        }
        $this->assertGreaterThan(3, $checked);
    }
}
