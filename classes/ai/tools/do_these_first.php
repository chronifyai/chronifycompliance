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
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\score\health_score;

/**
 * Tool: the problems that cost the site the most health score points.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class do_these_first extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'do_these_first';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'The problems to fix first: each check with open problems, how many health score points fixing it  ' .
            'gives back, its severity (critical, warning, info), its part and how many courses it affects.  ' .
            'Largest first. Use it for what should I fix first, or why the score is low.';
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
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return self::paging();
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
        $points = health_score::site_breakdown();
        $counts = $DB->get_records_sql_menu(
            "SELECT checkid, COUNT(1) FROM {" . \local_chronifycompliance\local\finding_store::TABLE . "}
              WHERE status = :status GROUP BY checkid",
            ['status' => \local_chronifycompliance\check\finding::STATUS_OPEN]
        );
        $rows = [];
        foreach ($points as $checkid => $p) {
            $check = check_registry::get_check($checkid);
            if (!$check || $p <= 0) {
                continue;
            }
            $rows[] = ['check' => $checkid, 'problem' => $check->get_name(),
                'part' => base_check::get_pack_name($check->get_pack()),
                'severity' => self::severity($check->get_severity()), 'points' => round($p, 1),
                'open_problems' => (int) ($counts[$checkid] ?? 0)];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['health_score' => health_score::site()->overall, 'problems' => count($rows),
            'points_to_win_back' => round(array_sum(array_column($rows, 'points')), 1)];
        $r->source(get_string('nav:dashboard', 'local_chronifycompliance'), context::url('index.php'));
        return $r;
    }
}
