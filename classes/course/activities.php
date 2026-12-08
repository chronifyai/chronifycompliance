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

namespace local_chronifycompliance\course;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\cmtime;

/**
 * The activities of one course in course order: how many learners reached each, the time they spend in it next to the
 * usual time for that kind of activity, work waiting for a grade, and flags. Reads the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activities {
    /** @var string Flag: learners are stuck before this activity. */
    public const FLAG_STUCK = 'stuck';
    /** @var string Flag: over twice the expected time, or a question most get wrong. */
    public const FLAG_REVIEW = 'review';
    /** @var string Flag: work waiting for a grade. */
    public const FLAG_GRADE = 'grade';
    /** @var string Flag: reached by under a tenth of the learners. */
    public const FLAG_RARE = 'rare';
    /** @var float Share of learners under which an activity is rarely opened. */
    public const RARE = 0.1;
    /** @var float Times the expected time after which an activity needs a review. */
    public const SLOW = 2.0;
    /** @var int People an activity type needs on the site before its usual time counts. */
    public const MIN_PEOPLE = 3;

    /** @var array|null Usual time per activity type on the site, read once per request. */
    private static ?array $usual = null;

    /**
     * Every activity of the course in course order.
     *
     * @param \stdClass $course
     * @param int $learners Learners of the course, teachers left out.
     * @return \stdClass[] position, cmid, name, modname, reached, percent, median (seconds, 0 without data), expected,
     *     waiting, flags (flag => true), stuck (learners stuck before it).
     */
    public static function all(\stdClass $course, int $learners): array {
        global $DB;
        $id = (int) $course->id;
        $steps = $DB->get_records(
            'local_chronifycompliance_dropstep',
            ['pass' => dataset::get_complete_pass('dropoff'), 'courseid' => $id],
            'position',
            'position, cmid, name, reached'
        );
        if (!$steps) {
            return [];
        }
        $times = $DB->get_records_menu(
            cmtime::TABLE,
            ['pass' => dataset::get_complete_pass('cmtime'), 'courseid' => $id],
            '',
            'cmid, median'
        );
        $waiting = [];
        foreach (
            $DB->get_records(
                'local_chronifycompliance_gwait',
                ['pass' => dataset::get_complete_pass('grading'), 'courseid' => $id],
                '',
                'id, cmid, waiting'
            ) as $row
        ) {
            $waiting[(int) $row->cmid] = ($waiting[(int) $row->cmid] ?? 0) + (int) $row->waiting;
        }
        $weak = summary::weakest_question($id);
        $weakcmid = 0;
        if ($weak) {
            $weakcmid = (int) $DB->get_field_sql(
                "SELECT i.cmid FROM {local_chronifycompliance_qques} q
                   JOIN {local_chronifycompliance_qitem} i ON i.pass = q.pass AND i.quizid = q.quizid
                  WHERE q.id = :id",
                ['id' => $weak->id]
            );
        }
        $stuck = summary::stuck($id)['steps'];
        $usual = self::usual();
        $modinfo = get_fast_modinfo($course);
        $out = [];
        foreach ($steps as $step) {
            $cmid = (int) $step->cmid;
            $modname = isset($modinfo->cms[$cmid]) ? $modinfo->cms[$cmid]->modname : '';
            $median = (int) ($times[$cmid] ?? 0);
            $expected = (int) ($usual[$modname] ?? 0);
            $percent = $learners ? (int) round(min(1, (int) $step->reached / $learners) * 100) : 0;
            $flags = [];
            $position = (int) $step->position;
            if (isset($stuck[$position])) {
                $flags[self::FLAG_STUCK] = true;
            }
            if (($median && $expected && $median > self::SLOW * $expected) || ($weakcmid && $weakcmid === $cmid)) {
                $flags[self::FLAG_REVIEW] = true;
            }
            if (!empty($waiting[$cmid])) {
                $flags[self::FLAG_GRADE] = true;
            }
            if ($learners && (int) $step->reached < self::RARE * $learners) {
                $flags[self::FLAG_RARE] = true;
            }
            $out[] = (object) [
                'position' => $position,
                'cmid' => $cmid,
                'name' => (string) $step->name,
                'modname' => $modname,
                'reached' => (int) $step->reached,
                'percent' => $percent,
                'median' => $median,
                'expected' => $expected,
                'waiting' => (int) ($waiting[$cmid] ?? 0),
                'flags' => $flags,
                'stuck' => (int) ($stuck[$position]['count'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * The biggest drop between two activities next to each other.
     *
     * @param \stdClass[] $activities From all().
     * @return array|null from, to (activities) and points (percent points), null without a drop.
     */
    public static function biggest_drop(array $activities): ?array {
        $best = null;
        for ($i = 1; $i < count($activities); $i++) {
            $points = $activities[$i - 1]->percent - $activities[$i]->percent;
            if ($points > 0 && (!$best || $points > $best['points'])) {
                $best = ['from' => $activities[$i - 1], 'to' => $activities[$i], 'points' => $points];
            }
        }
        return $best;
    }

    /**
     * Usual time per activity type on the site: the median of each activity's median time.
     *
     * @return int[] Module name => seconds.
     */
    public static function usual(): array {
        global $DB;
        if (self::$usual !== null) {
            return self::$usual;
        }
        $bytype = [];
        $rows = $DB->get_recordset_select(
            cmtime::TABLE,
            'pass = :pass AND people >= :min',
            ['pass' => dataset::get_complete_pass('cmtime'), 'min' => self::MIN_PEOPLE],
            '',
            'id, modname, median'
        );
        foreach ($rows as $row) {
            $bytype[$row->modname][] = (int) $row->median;
        }
        $rows->close();
        return self::$usual = array_map(fn($values) => (int) round(summary::median($values)), $bytype);
    }

    /**
     * Forget the usual times, for tests.
     */
    public static function reset(): void {
        self::$usual = null;
    }
}
