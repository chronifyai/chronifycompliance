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

use local_chronifycompliance\tests\demo\site_scenario;

/**
 * No default purposes and the expired data task off fail; purposes set and the task on pass.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dataretention extends site_scenario {
    /**
     * Fail state.
     *
     * @param \testing_data_generator $generator
     */
    public function fail(\testing_data_generator $generator): void {
        unset_config('context_system_purpose', 'tool_dataprivacy');
        unset_config('context_user_purpose', 'tool_dataprivacy');
        $this->set_task(true);
    }

    /**
     * Pass state.
     *
     * @param \testing_data_generator $generator
     */
    public function pass(\testing_data_generator $generator): void {
        $purpose = new \tool_dataprivacy\purpose(0, (object) [
            'name' => 'Learning records',
            'lawfulbases' => 'gdpr_art_6_1_b',
            'retentionperiod' => 'P5Y',
        ]);
        $purpose->create();
        set_config('context_system_purpose', $purpose->get('id'), 'tool_dataprivacy');
        set_config('context_user_purpose', $purpose->get('id'), 'tool_dataprivacy');
        $this->set_task(false);
    }

    /**
     * Turn the expired retention period task off or on.
     *
     * @param bool $disabled
     */
    private function set_task(bool $disabled): void {
        $task = \core\task\manager::get_scheduled_task(\local_chronifycompliance\check\security\dataretention::TASK);
        $task->set_disabled($disabled);
        \core\task\manager::configure_scheduled_task($task);
    }
}
