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

use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\tests\demo\site_scenario;

/**
 * An add-on with a known security problem fails (Configurable Reports 4.1.0); its fixed release passes (5.3.1). The
 * plugin records stand in for the site's own add-ons on test sites only.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pluginvulnerable extends site_scenario {
    /**
     * Fail state.
     *
     * @param \testing_data_generator $generator
     */
    public function fail(\testing_data_generator $generator): void {
        installed::set_demo([[
            'component' => 'block_configurable_reports',
            'name' => 'Configurable Reports',
            'release' => '4.1.0',
            'version' => 2025010100,
        ]]);
    }

    /**
     * Pass state.
     *
     * @param \testing_data_generator $generator
     */
    public function pass(\testing_data_generator $generator): void {
        installed::set_demo([[
            'component' => 'block_configurable_reports',
            'name' => 'Configurable Reports',
            'release' => '5.3.1',
            'version' => 2026110200,
        ]]);
    }
}
