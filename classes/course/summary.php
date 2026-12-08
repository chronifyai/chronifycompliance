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

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\score\health_score;

/**
 * What the course report says about one course: its learners and where they stand, what to do next, the forecast to
 * the due date and how it compares with similar courses. Reads the plugin's own tables only.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class summary {
    /** @var int Learners who stopped at the same activity before it counts as stuck. */
    public const STUCK_LEARNERS = 3;
    /** @var int Days since a learner last opened the course before they count as stopped. */
    public const STUCK_DAYS = 7;
    /** @var int Default completion the forecast compares against, in percent. */
    public const DEFAULT_TARGET = 95;
    /** @var int Answers a question needs before it is judged. */
    public const MIN_ANSWERS = 20;

    /**
     * Learners of the course from the progress dataset: enrolled, completed, active in 30 days.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array learners, completed, active, percent (completed of learners).
     */
    public static function learners(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $row = $DB->get_record_sql(
            "SELECT COUNT(1) AS learners, SUM(CASE WHEN timecompleted > 0 THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN lastaccess >= :since THEN 1 ELSE 0 END) AS active
               FROM {local_chronifycompliance_progress} p
              WHERE p.pass = :pass AND p.courseid = :courseid AND " . self::not_teacher('p') . "",
            ['pass' => dataset::get_complete_pass('progress'), 'courseid' => $courseid, 'since' => $now - 30 * DAYSECS,
                'tpass' => dataset::get_complete_pass('grading')]
        );
        $learners = (int) ($row->learners ?? 0);
        $completed = (int) ($row->completed ?? 0);
        return ['learners' => $learners, 'completed' => $completed, 'active' => (int) ($row->active ?? 0),
            'percent' => $learners ? (int) round($completed / $learners * 100) : 0];
    }

    /**
     * Learners overdue on required training in this course, a lapsed renewal included.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array count and due (the earliest due date, 0 for none).
     */
    public static function overdue(int $courseid, ?int $now = null): array {
        global $DB;
        // Required training not completed, or a lapsed renewal.
        $row = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT userid) AS n, MIN(due) AS due
               FROM {local_chronifycompliance_odue}
              WHERE pass = :pass AND courseid = :courseid AND due > 0 AND due < :now
                    AND (kind = :renewal OR timecompleted = 0)",
            ['pass' => dataset::get_complete_pass('overdue'), 'courseid' => $courseid, 'renewal' => 'renewal',
                'now' => $now ?? time()]
        );
        return ['count' => (int) ($row->n ?? 0), 'due' => (int) ($row->due ?? 0)];
    }

    /**
     * Learners stuck: at least three who have not completed stopped at the same activity, and have not opened the
     * course for a week.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array count (all stuck learners), steps (position => [count, name, cmid]), top (the step with most).
     */
    public static function stuck(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $pass = dataset::get_complete_pass('dropoff');
        $rows = $DB->get_records_sql(
            "SELECT d.furthest, COUNT(1) AS n
               FROM {local_chronifycompliance_dropuser} d
               JOIN {local_chronifycompliance_progress} p ON p.pass = :ppass AND p.courseid = d.courseid
                    AND p.userid = d.userid AND p.timecompleted = 0 AND " . self::not_teacher('p') . "
              WHERE d.pass = :pass AND d.courseid = :courseid AND d.lastseen < :before AND d.furthest < d.steps
           GROUP BY d.furthest
             HAVING COUNT(1) >= :min",
            ['pass' => $pass, 'ppass' => dataset::get_complete_pass('progress'), 'courseid' => $courseid,
                'tpass' => dataset::get_complete_pass('grading'),
                'before' => $now - self::STUCK_DAYS * DAYSECS, 'min' => self::STUCK_LEARNERS]
        );
        if (!$rows) {
            return ['count' => 0, 'steps' => [], 'top' => null];
        }
        $names = $DB->get_records_menu(
            'local_chronifycompliance_dropstep',
            ['pass' => $pass, 'courseid' => $courseid],
            'position',
            'position, name'
        );
        $cmids = $DB->get_records_menu(
            'local_chronifycompliance_dropstep',
            ['pass' => $pass, 'courseid' => $courseid],
            'position',
            'position, cmid'
        );
        $steps = [];
        $count = 0;
        foreach ($rows as $row) {
            // A learner who reached activity n stopped before the next one.
            $next = (int) $row->furthest + 1;
            $steps[$next] = ['count' => (int) $row->n, 'name' => (string) ($names[$next] ?? ''),
                'cmid' => (int) ($cmids[$next] ?? 0)];
            $count += (int) $row->n;
        }
        uasort($steps, fn($a, $b) => $b['count'] <=> $a['count']);
        return ['count' => $count, 'steps' => $steps, 'top' => reset($steps)];
    }

    /**
     * Work waiting for a grade in this course.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array waiting, week (waiting more than 7 days), oldestdays and name (the activity with the most).
     */
    public static function grading(int $courseid, ?int $now = null): array {
        global $DB;
        $rows = $DB->get_records(
            'local_chronifycompliance_gwait',
            ['pass' => dataset::get_complete_pass('grading'), 'courseid' => $courseid],
            'waiting DESC',
            'id, name, waiting, week, oldest'
        );
        $waiting = 0;
        $week = 0;
        $oldest = 0;
        foreach ($rows as $row) {
            $waiting += (int) $row->waiting;
            $week += (int) $row->week;
            if ((int) $row->oldest > 0) {
                $oldest = $oldest ? min($oldest, (int) $row->oldest) : (int) $row->oldest;
            }
        }
        $first = reset($rows);
        return ['waiting' => $waiting, 'week' => $week, 'name' => $first ? (string) $first->name : '',
            'oldestdays' => $oldest ? max(0, (int) floor((($now ?? time()) - $oldest) / DAYSECS)) : 0];
    }

    /**
     * The quiz question that most needs a look: most get it wrong, or strong learners get it wrong more than weak ones.
     *
     * @param int $courseid
     * @return \stdClass|null With name, quiz, attempts, correct, wrongpercent and discrim.
     */
    public static function weakest_question(int $courseid): ?\stdClass {
        global $DB;
        $pass = dataset::get_complete_pass('quizzes');
        $rows = $DB->get_records_sql(
            "SELECT q.id, q.name, q.attempts, q.correct, q.discrim, i.name AS quiz
               FROM {local_chronifycompliance_qques} q
          LEFT JOIN {local_chronifycompliance_qitem} i ON i.pass = q.pass AND i.quizid = q.quizid
              WHERE q.pass = :pass AND q.courseid = :courseid AND q.attempts >= :min",
            ['pass' => $pass, 'courseid' => $courseid, 'min' => self::MIN_ANSWERS]
        );
        $worst = null;
        foreach ($rows as $row) {
            $wrong = 100 - (int) round((int) $row->correct / max(1, (int) $row->attempts) * 100);
            $flagged = $wrong >= 80 || ($row->discrim !== null && (int) $row->discrim < 0);
            if ($flagged && (!$worst || $wrong > $worst->wrongpercent)) {
                $worst = $row;
                $worst->wrongpercent = $wrong;
            }
        }
        return $worst;
    }

    /**
     * Open critical problems of the course from the latest check, the check with most first.
     *
     * @param int $courseid
     * @return finding[]
     */
    public static function criticals(int $courseid): array {
        $findings = \local_chronifycompliance\local\finding_store::get_course_findings($courseid);
        return array_values(array_filter($findings, fn(finding $f) => $f->severity === base_check::SEVERITY_CRITICAL));
    }

    /**
     * Completion by the due date: the share completed each week so far, and where this pace ends.
     *
     * @param \stdClass $course
     * @param int $learners Everyone enrolled, completed or not.
     * @param int|null $now
     * @return array values (percent per week, up to 9), labels, due, projected (percent, null without a due date),
     *     target, needed (more learners to reach the target) and lastrun (lastrun::for_course(), or null).
     */
    public static function forecast(\stdClass $course, int $learners, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $target = (int) (get_config('local_chronifycompliance', 'forecasttarget') ?: self::DEFAULT_TARGET);
        $start = (int) $course->startdate ?: $now - 8 * WEEKSECS;
        $weeks = max(1, min(8, (int) ceil(($now - $start) / WEEKSECS)));
        $times = $DB->get_fieldset_sql(
            "SELECT p.timecompleted FROM {local_chronifycompliance_progress} p
              WHERE p.pass = :pass AND p.courseid = :courseid AND p.timecompleted > 0 AND " . self::not_teacher('p'),
            ['pass' => dataset::get_complete_pass('progress'), 'courseid' => $course->id,
                'tpass' => dataset::get_complete_pass('grading')]
        );
        $values = [];
        $labels = [];
        $points = [];
        for ($i = $weeks; $i >= 0; $i--) {
            $at = $now - $i * WEEKSECS;
            $points[] = $at;
            $done = count(array_filter($times, fn($t) => (int) $t <= $at));
            $values[] = $learners ? round(min(100, $done / $learners * 100), 1) : 0;
            $labels[] = $i === 0 ? '' : userdate($at, '%d %b');
        }
        $due = (int) $course->enddate > $now ? (int) $course->enddate : 0;
        $projected = null;
        if ($due && count($values) > 1) {
            $span = min(4, count($values) - 1);
            $rate = ($values[count($values) - 1] - $values[count($values) - 1 - $span]) / $span;
            $projected = (int) round(min(100, end($values) + $rate * ($due - $now) / WEEKSECS));
        }
        $needed = $learners ? max(0, (int) ceil($learners * $target / 100) - (int) round(end($values) / 100 * $learners)) : 0;
        return ['values' => $values, 'labels' => $labels, 'due' => $due, 'projected' => $projected, 'target' => $target,
            'needed' => $needed, 'lastrun' => lastrun::for_course($course, $points, $now)];
    }

    /**
     * Completion of the course next to the other courses of its category and the site, from the progress dataset.
     *
     * @param \stdClass $course
     * @return array percent, category (median percent of the category's other courses, null without any), site
     *     (median of every course with learners) and peers (other courses in the category).
     */
    public static function compare(\stdClass $course): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT p.courseid, c.category, COUNT(1) AS learners,
                    SUM(CASE WHEN p.timecompleted > 0 THEN 1 ELSE 0 END) AS completed
               FROM {local_chronifycompliance_progress} p
               JOIN {course} c ON c.id = p.courseid
              WHERE p.pass = :pass AND " . self::not_teacher('p') . "
           GROUP BY p.courseid, c.category",
            ['pass' => dataset::get_complete_pass('progress'), 'tpass' => dataset::get_complete_pass('grading')]
        );
        $percent = null;
        $category = [];
        $site = [];
        foreach ($rows as $row) {
            $value = (int) $row->learners ? (int) $row->completed / (int) $row->learners * 100 : 0;
            if ((int) $row->courseid === (int) $course->id) {
                $percent = (int) round($value);
                continue;
            }
            $site[] = $value;
            if ((int) $row->category === (int) $course->category) {
                $category[] = $value;
            }
        }
        return ['percent' => $percent ?? 0, 'category' => $category ? (int) round(self::median($category)) : null,
            'site' => $site ? (int) round(self::median($site)) : null, 'peers' => count($category)];
    }

    /**
     * Health of the course now and a month ago.
     *
     * @param int $courseid
     * @return array score (null before the first check), monthago (null without history) and history (weekly).
     */
    public static function health(int $courseid): array {
        $score = health_score::course($courseid);
        $history = health_score::course_history($courseid, 13);
        $monthago = null;
        foreach ($history as $row) {
            if ((int) $row->timecreated <= time() - 27 * DAYSECS) {
                $monthago = (int) $row->score;
            }
        }
        return ['score' => \local_chronifycompliance\local\audit_store::get($courseid) ? $score->overall : null,
            'monthago' => $monthago, 'history' => $history];
    }

    /**
     * Time learners spent in the course over the last year: the median of those who completed (of everyone with
     * time when nobody completed yet) and the usual median of the category's other courses, or of the site.
     *
     * @param \stdClass $course
     * @return array median and usual (seconds, 0 without data).
     */
    public static function time(\stdClass $course): array {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT t.courseid, c.category, t.median, t.mediancompleted
               FROM {local_chronifycompliance_tscourse} t
               JOIN {course} c ON c.id = t.courseid
              WHERE t.pass = :pass AND t.period = :period",
            ['pass' => dataset::get_complete_pass('timespent'), 'period' => 365]
        );
        $median = 0;
        $category = [];
        $site = [];
        foreach ($rows as $row) {
            $value = (int) $row->mediancompleted ?: (int) $row->median;
            if ((int) $row->courseid === (int) $course->id) {
                $median = $value;
            } else if ($value > 0) {
                $site[] = $value;
                if ((int) $row->category === (int) $course->category) {
                    $category[] = $value;
                }
            }
        }
        $usual = $category ?: $site;
        return ['median' => $median, 'usual' => $usual ? (int) round(self::median($usual)) : 0];
    }

    /**
     * The latest change to the course from the course changes dataset.
     *
     * @param int $courseid
     * @return \stdClass|null With timecreated and userid.
     */
    public static function last_change(int $courseid): ?\stdClass {
        global $DB;
        $rows = $DB->get_records(
            'local_chronifycompliance_cchange',
            ['courseid' => $courseid],
            'timecreated DESC, id DESC',
            'id, userid, timecreated',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * SQL that leaves out the course's teachers from progress rows (teachers by the grading dataset). Needs the
     * parameter tpass, the grading dataset's complete pass.
     *
     * @param string $alias Alias of the progress table.
     * @return string
     */
    private static function not_teacher(string $alias): string {
        return "NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_gteacher} t
                             WHERE t.pass = :tpass AND t.courseid = {$alias}.courseid AND t.teacherid = {$alias}.userid)";
    }

    /**
     * Median of numbers.
     *
     * @param float[] $values
     * @return float
     */
    public static function median(array $values): float {
        sort($values);
        $n = count($values);
        if (!$n) {
            return 0;
        }
        return $n % 2 ? (float) $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
    }
}
