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
use local_chronifycompliance\fixhelp\expert;
use local_chronifycompliance\local\access;
use local_chronifycompliance\local\finding_store;

/**
 * Record that the administrator sent a request to the experts from their own mail app.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_expert_request extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'findingids' => new external_multiple_structure(new external_value(PARAM_INT, 'Finding id'), 'Findings in the request'),
            'team' => new external_value(
                PARAM_ALPHA,
                'Team written to: chronify or kanonik; empty for the team of each check',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Record the request.
     *
     * @param int[] $findingids
     * @param string $team
     * @return array
     */
    public static function execute(array $findingids, string $team = ''): array {
        global $USER;
        ['findingids' => $findingids, 'team' => $team] = self::validate_parameters(
            self::execute_parameters(),
            ['findingids' => $findingids, 'team' => $team]
        );
        $findings = [];
        foreach (array_unique($findingids) as $id) {
            $finding = finding_store::get((int) $id);
            self::validate_context(access::get_finding_context($finding));
            access::require_finding_capability($finding, 'viewcoursereport');
            $findings[] = $finding;
        }
        $team = isset(expert::TEAMS[$team]) ? $team : null;
        expert::record($findings, (int) $USER->id, null, $team);
        $first = reset($findings);
        return [
            'success' => true,
            'label' => expert::asked_label(
                $team ?? ($first ? expert::team_for_check($first->checkid) : expert::TEAM_CHRONIFY),
                time()
            ),
        ];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Saved'),
            'label' => new external_value(PARAM_TEXT, 'Badge text for the findings'),
        ]);
    }
}
