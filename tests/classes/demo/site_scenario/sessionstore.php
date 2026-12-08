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

namespace local_chronifycompliance\tests\demo\site_scenario;

use local_chronifycompliance\check\site\server;
use local_chronifycompliance\tests\demo\site_scenario;

/**
 * Sessions in the database with 1,000 people active this month fails; Redis passes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sessionstore extends site_scenario {
    /**
     * Fail state.
     *
     * @param \testing_data_generator $generator
     */
    public function fail(\testing_data_generator $generator): void {
        global $DB;
        server::set_demo(['sessions' => 'database']);
        $now = time();
        $users = [];
        for ($i = 0; $i < 1000; $i++) {
            $users[] = ['username' => 'lccactive' . $i, 'auth' => 'manual', 'confirmed' => 1, 'mnethostid' => 1,
                'firstname' => 'Active', 'lastname' => (string) $i, 'email' => 'active' . $i . '@example.com',
                'lastaccess' => $now - DAYSECS, 'timecreated' => $now];
        }
        $DB->insert_records('user', $users);
    }

    /**
     * Pass state.
     *
     * @param \testing_data_generator $generator
     */
    public function pass(\testing_data_generator $generator): void {
        global $DB;
        server::set_demo(['sessions' => 'redis']);
    }
}
