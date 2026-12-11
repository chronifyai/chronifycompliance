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

namespace local_chronifycompliance\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_chronifycompliance\local\access;
use local_chronifycompliance\local\finding_store;

/**
 * Check again: run the check of one finding now and say whether the problem is gone.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recheck_finding extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'findingid' => new external_value(PARAM_INT, 'Finding id'),
        ]);
    }

    /**
     * Run the check again.
     *
     * @param int $findingid
     * @return array
     */
    public static function execute(int $findingid): array {
        ['findingid' => $findingid] = self::validate_parameters(self::execute_parameters(), ['findingid' => $findingid]);
        $finding = finding_store::get($findingid);
        self::validate_context(access::get_finding_context($finding));
        access::require_finding_capability($finding, 'viewcoursereport');
        $result = \local_chronifycompliance\fixhelp\recheck::run($finding);
        \local_chronifycompliance\plan\tasks::close_gone(\local_chronifycompliance\plan\tasks::BY_CHECK);
        return $result;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'fixed, open or waiting'),
            'others' => new external_value(PARAM_INT, 'Open findings of the same check in the same place'),
        ]);
    }
}
