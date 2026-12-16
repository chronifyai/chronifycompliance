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
use local_chronifycompliance\check\base_check;
use local_chronifycompliance\score\health_score;

/**
 * Tool: the site's health score, its parts and how many courses need attention.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_overview extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'site_overview';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'The whole site at a glance: the health score (0 to 100) and its status, the score of each part  ' .
            '(completion, content, security, site) with open critical, warning and info problems, and courses by  ' .
            'health. Use it for questions about the site as a whole.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_SITE;
    }

    /**
     * Site figures are for people who see the whole site.
     *
     * @return bool
     */
    public function site_only(): bool {
        return true;
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        $site = health_score::site();
        $summary = \local_chronifycompliance\local\dashboard_data::get_summary();
        $r = new result();
        $r->figures = [
            'health_score' => $site->overall,
            'status' => health_score::status($site->overall),
            'courses' => $summary['courses'],
            'courses_checked' => $summary['audited'],
            'courses_with_critical_problems' => $summary['critical'],
            'courses_with_warnings' => $summary['warning'],
            'courses_healthy' => $summary['healthy'],
            'courses_with_completion_off' => $summary['completionoff'],
        ];
        $rows = [];
        foreach ($site->packs as $pack => $p) {
            $rows[] = ['part' => base_check::get_pack_name($pack), 'score' => $p->score, 'critical' => (int) $p->critical,
                'warning' => (int) $p->warning, 'info' => (int) $p->info];
        }
        $r->page($rows, ['limit' => result::MAX_ROWS]);
        $time = (int) $DB->get_field_sql('SELECT MAX(timeaudited) FROM {'
            . \local_chronifycompliance\local\audit_store::TABLE . '}');
        $r->dataof = $time ?: null;
        $r->source(get_string('nav:dashboard', 'local_chronifycompliance'), context::url('index.php'));
        return $r;
    }
}
