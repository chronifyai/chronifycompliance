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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\report\report_registry;

/**
 * Tool: the reports the asker can open, with the question each answers.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_reports extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'list_reports';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'The plugin\'s reports the asker can open: id (for run_report), name, the question it answers, what it  ' .
            'shows and its filters (period, category, course, people). Use it to find the report behind a  ' .
            'question.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_REPORTS;
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $rows = [];
        foreach (report_registry::get_allowed_reports($context->scope) as $report) {
            if (!$report->is_available()) {
                continue;
            }
            $rows[] = ['report' => $report->get_id(), 'name' => $report->get_name(), 'question' => $report->get_question(),
                'shows' => $report->get_description(), 'filters' => $report->get_filters(), 'ready' => $report->is_ready()];
        }
        $r = (new result())->page($rows, ['limit' => result::MAX_ROWS]);
        $r->figures = ['reports' => count($rows)];
        $r->source(get_string('nav:reports', 'local_chronifycompliance'), context::url('reports.php'));
        return $r;
    }
}
