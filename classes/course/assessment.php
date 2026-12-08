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
use local_chronifycompliance\data\datasets\assignments;
use local_chronifycompliance\data\datasets\grades;
use local_chronifycompliance\data\datasets\quizzes;

/**
 * Assessment in one course: final grades, quiz attempts, assignments and what each quiz question says. Reads the
 * plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class assessment {
    /** @var string Question: most get it wrong and it does not tell strong from weak. */
    public const Q_KEY = 'key';
    /** @var string Question: strong learners get it wrong more often than weak ones. */
    public const Q_REVERSED = 'reversed';
    /** @var string Question: everyone gets it right. */
    public const Q_EASY = 'easy';
    /** @var string Question: hard, and strong learners get it right. */
    public const Q_FAIR = 'fair';
    /** @var string[] Suggestions, most urgent first; '' for no suggestion. */
    public const SUGGESTIONS = [self::Q_KEY, self::Q_REVERSED, self::Q_EASY, self::Q_FAIR, ''];
    /** @var int Most questions listed. */
    public const MAX_QUESTIONS = 20;
    /** @var int Width of a grade band, in percent. */
    public const BAND = 10;

    /**
     * Final course grades of the learners.
     *
     * @param int $courseid
     * @return array percents (float[]), gradepass (percent, 0 without one), median, below (under the pass mark).
     */
    public static function grades(int $courseid): array {
        global $DB;
        $rows = $DB->get_records(
            grades::TABLE,
            ['pass' => dataset::get_complete_pass('grades'), 'courseid' => $courseid],
            '',
            'id, percent, gradepass'
        );
        $percents = array_map(fn($r) => (float) $r->percent, array_values($rows));
        $gradepass = 0.0;
        foreach ($rows as $row) {
            $gradepass = max($gradepass, (float) $row->gradepass);
        }
        return [
            'percents' => $percents,
            'gradepass' => $gradepass,
            'median' => $percents ? summary::median($percents) : null,
            'below' => $gradepass > 0 ? count(array_filter($percents, fn($p) => $p < $gradepass)) : 0,
        ];
    }

    /**
     * Median grade of the category's other courses: the median of their medians, from the grades dataset's course
     * figures over the longest period.
     *
     * @param \stdClass $course
     * @return float|null
     */
    public static function category_median(\stdClass $course): ?float {
        global $DB;
        $values = $DB->get_fieldset_sql(
            "SELECT g.median FROM {" . grades::TABLE_COURSE . "} g
               JOIN {course} c ON c.id = g.courseid
              WHERE g.pass = :pass AND c.category = :category AND g.courseid <> :courseid AND g.graded > 0
                    AND g.period = (SELECT MAX(period) FROM {" . grades::TABLE_COURSE . "} WHERE pass = :pass2)",
            ['pass' => dataset::get_complete_pass('grades'), 'pass2' => dataset::get_complete_pass('grades'),
                'category' => $course->category, 'courseid' => $course->id]
        );
        return $values ? summary::median(array_map('floatval', $values)) : null;
    }

    /**
     * Grades in bands of ten, the last band 80 and over.
     *
     * @param float[] $percents
     * @return int[] Band start (0, 10, ... 80) => count.
     */
    public static function bands(array $percents): array {
        $bands = array_fill_keys(range(0, 80, self::BAND), 0);
        foreach ($percents as $p) {
            $bands[min(80, (int) floor($p / self::BAND) * self::BAND)]++;
        }
        return $bands;
    }

    /**
     * Quiz attempts in the course.
     *
     * @param int $courseid
     * @return int
     */
    public static function quiz_attempts(int $courseid): int {
        global $DB;
        return $DB->count_records(quizzes::TABLE, ['pass' => dataset::get_complete_pass('quizzes'), 'courseid' => $courseid]);
    }

    /**
     * Assignments of the course with submissions, late ones and work waiting for a grade.
     *
     * @param int $courseid
     * @param int|null $now
     * @return \stdClass[] cmid, name, due, submitted, late, waiting, oldestdays.
     */
    public static function assignments(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $pass = dataset::get_complete_pass('assignments');
        $rows = $DB->get_records_sql(
            "SELECT i.assignid, i.cmid, i.name, MAX(s.duedate) AS due,
                    COALESCE(SUM(CASE WHEN s.timesubmitted > 0 THEN 1 ELSE 0 END), 0) AS submitted,
                    COALESCE(SUM(s.late), 0) AS late, COALESCE(SUM(s.waiting), 0) AS waiting,
                    MIN(CASE WHEN s.waiting = 1 THEN s.timesubmitted END) AS oldest
               FROM {" . assignments::TABLE_ITEM . "} i
          LEFT JOIN {" . assignments::TABLE . "} s ON s.pass = i.pass AND s.assignid = i.assignid
              WHERE i.pass = :pass AND i.courseid = :courseid
           GROUP BY i.assignid, i.cmid, i.name
           ORDER BY i.name",
            ['pass' => $pass, 'courseid' => $courseid]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = (object) ['cmid' => (int) $row->cmid, 'name' => (string) $row->name, 'due' => (int) $row->due,
                'submitted' => (int) $row->submitted, 'late' => (int) $row->late, 'waiting' => (int) $row->waiting,
                'oldestdays' => $row->oldest ? max(0, (int) floor(($now - (int) $row->oldest) / DAYSECS)) : 0];
        }
        return $out;
    }

    /**
     * What a question suggests, from the share who get it right and how well it tells strong from weak learners.
     *
     * @param int $correct Percent right.
     * @param int|null $discrim Discrimination times 100, null when not judged.
     * @return string One of SUGGESTIONS.
     */
    public static function suggestion(int $correct, ?int $discrim): string {
        if ($discrim === null) {
            return '';
        }
        $tells = $discrim >= quizzes::DISCRIMINATES * 100;
        if ($discrim < 0) {
            return self::Q_REVERSED;
        }
        if ($correct < 30 && !$tells) {
            return self::Q_KEY;
        }
        if ($correct >= 95) {
            return self::Q_EASY;
        }
        if ($correct < 50 && $tells) {
            return self::Q_FAIR;
        }
        return '';
    }

    /**
     * Quiz questions of the course with enough answers to judge, the ones that need a look first.
     *
     * @param int $courseid
     * @return array questions (name, quiz, cmid, attempts, correct, discrim, tells, suggestion) and attempts (all
     *     question attempts in the course).
     */
    public static function questions(int $courseid): array {
        global $DB;
        $pass = dataset::get_complete_pass('quizzes');
        $rows = $DB->get_records_sql(
            "SELECT q.id, q.name, q.attempts, q.correct, q.discrim, i.name AS quiz, i.cmid
               FROM {" . quizzes::TABLE_QUESTION . "} q
          LEFT JOIN {" . quizzes::TABLE_ITEM . "} i ON i.pass = q.pass AND i.quizid = q.quizid
              WHERE q.pass = :pass AND q.courseid = :courseid",
            ['pass' => $pass, 'courseid' => $courseid]
        );
        $all = 0;
        $out = [];
        foreach ($rows as $row) {
            $all += (int) $row->attempts;
            if ((int) $row->attempts < quizzes::MIN_JUDGED || $row->discrim === null) {
                continue;
            }
            $correct = (int) round((int) $row->correct / max(1, (int) $row->attempts) * 100);
            $discrim = (int) $row->discrim;
            $out[] = (object) ['name' => (string) $row->name, 'quiz' => (string) $row->quiz, 'cmid' => (int) $row->cmid,
                'attempts' => (int) $row->attempts, 'correct' => $correct, 'discrim' => $discrim,
                'tells' => $discrim >= quizzes::DISCRIMINATES * 100, 'suggestion' => self::suggestion($correct, $discrim)];
        }
        $order = array_flip(self::SUGGESTIONS);
        usort($out, fn($a, $b) => [$order[$a->suggestion], -$a->attempts, $a->name]
            <=> [$order[$b->suggestion], -$b->attempts, $b->name]);
        return ['questions' => array_slice($out, 0, self::MAX_QUESTIONS), 'attempts' => $all];
    }
}
