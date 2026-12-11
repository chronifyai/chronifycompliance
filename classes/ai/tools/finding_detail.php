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
use local_chronifycompliance\fixhelp\guide_builder;
use local_chronifycompliance\framework\counts_toward;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\score\health_score;

/**
 * Tool: one problem explained: what is wrong, why it matters, how to fix it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finding_detail extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'finding_detail';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'One problem in detail: what the check looks for, the problem in words, its severity and part, the  ' .
            'health score points fixing it gives back, whether Fix it for me can fix it (always with a preview,  ' .
            'confirm and undo), the guided fix steps with who does each, and the framework controls it counts  ' .
            'toward. Use it to explain a problem and plan its fix; never suggest fixes outside these steps.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_PROBLEMS;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['finding' => [self::INT, 'Finding id from list_findings.', true, 'min' => 1]];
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
        $f = finding_store::get($args['finding'], IGNORE_MISSING);
        if (!$f || ($f->courseid === SITEID ? !$context->scope->site : !$context->scope->allows_course($f->courseid))) {
            return result::unavailable();
        }
        $check = check_registry::get_check($f->checkid);
        if (!$check) {
            return result::unavailable();
        }
        $points = health_score::site_breakdown()[$f->checkid] ?? 0;
        $now = $context->scope->site ? health_score::site()->overall : null;
        $guide = guide_builder::build($f);
        $rows = [];
        foreach ($guide->get_steps() as $i => $step) {
            $rows[] = ['step' => $i + 1, 'what' => $step->title, 'how' => html_to_text($step->text, 0, false), 'who' => $step->who];
        }
        $r = (new result())->page($rows, ['limit' => result::MAX_ROWS]);
        $course = $f->courseid === SITEID ? 'Site' : context::course_name($DB->get_record('course', ['id' => $f->courseid]));
        $r->figures = ['finding_id' => $f->id, 'course_id' => $f->courseid === SITEID ? null : $f->courseid,
            'check' => $f->checkid, 'problem' => $f->get_message(), 'check_looks_for' =>
            html_to_text($check->get_description(), 0, false), 'severity' => self::severity($f->severity),
            'part' => $check->get_pack(), 'course' => $course, 'found' => self::day($f->timecreated),
            'points_back_when_fixed_site_wide' => round($points, 1),
            'site_score_now' => $now, 'site_score_after_fixing_every_one' => $now === null ? null
                : (int) min(100, round($now + $points)),
            'open_problems_of_this_check_site_wide' => !$context->scope->site ? null : (int) $DB->count_records_select(
                finding_store::TABLE,
                'checkid = :checkid AND status = :status',
                ['checkid' => $f->checkid, 'status' => \local_chronifycompliance\check\finding::STATUS_OPEN]
            ),
            'fix_it_for_me' => $f->fixable && $check->can_fix($f), 'guided_fix_minutes' => $guide->minutes,
            'counts_toward' => counts_toward::line($f->checkid)];
        $page = $check->get_pack() === base_check::PACK_SECURITY || $check->get_pack() === base_check::PACK_SITE
            ? context::url('security.php', ['tab' => 'checks']) : context::url('completion.php', ['tab' => 'courses']);
        $r->source($check->get_name(), $page);
        $r->source(get_string('nav:help', 'local_chronifycompliance'), context::url('help.php') . '#check-' . $f->checkid);
        return $r;
    }
}
