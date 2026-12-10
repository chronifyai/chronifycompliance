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
use local_chronifycompliance\score\health_score;

/**
 * Tool: the weekly health score of the site or of one part.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class score_history extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'score_history';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'The site\'s health score week by week, overall or for one part, oldest first. Use it for trends: is  ' .
            'the site getting better or worse.';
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
        return [
            'part' => [self::TEXT, 'overall (default), completion, scorm (content), security or site.', false,
                'enum' => [health_score::OVERALL, 'completion', 'scorm', 'security', 'site']],
            'weeks' => [self::INT, 'Weeks back, 1 to 52. Default 12.', false, 'min' => 1, 'max' => 52],
        ];
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $pack = $args['part'] ?? health_score::OVERALL;
        $weeks = $args['weeks'] ?? 12;
        $rows = [];
        foreach (health_score::history($pack, $weeks) as $row) {
            $rows[] = ['week_of' => userdate((int) $row->timecreated, '%d %b %Y'), 'score' => (int) $row->score];
        }
        $r = (new result())->page($rows, ['limit' => result::MAX_ROWS]);
        $first = $rows ? reset($rows)['score'] : null;
        $last = $rows ? end($rows)['score'] : null;
        $r->figures = ['part' => $pack, 'weeks' => count($rows), 'first' => $first, 'latest' => $last,
            'change' => $rows ? $last - $first : null];
        if (!$rows) {
            $r->notes[] = 'No weekly score has been kept yet. The first is kept after the first weekly snapshot.';
        }
        $r->source(get_string('overview:health', 'local_chronifycompliance'), context::url('index.php'));
        return $r;
    }
}
