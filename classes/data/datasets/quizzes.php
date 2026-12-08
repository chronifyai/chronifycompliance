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

namespace local_chronifycompliance\data\datasets;

use local_chronifycompliance\data\row_dataset;

/**
 * Quizzes: every finished attempt (previews left out) with its score in percent, whether it passed and how long it
 * took, and for each quiz and question how many attempts answered it and how many got it right. Then one row per
 * quiz. A snapshot of the quiz attempts, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizzes extends row_dataset {
    /** @var string Attempts. */
    public const TABLE = 'local_chronifycompliance_qatt';
    /** @var string Quizzes. */
    public const TABLE_ITEM = 'local_chronifycompliance_qitem';
    /** @var string Questions answered in each quiz. */
    public const TABLE_QUESTION = 'local_chronifycompliance_qques';
    /** @var float Score to pass when the quiz sets no grade to pass, in percent. */
    public const DEFAULT_PASS = 50.0;
    /** @var string[] Final states of a graded question. */
    private const ANSWERED = ['gradedright', 'gradedwrong', 'gradedpartial', 'gaveup',
        'mangrright', 'mangrwrong', 'mangrpartial', 'mangaveup'];
    /** @var string[] Final states of a question answered right. */
    private const RIGHT = ['gradedright', 'mangrright'];
    /** @var int Answers a question needs before it is judged on how well it tells strong from weak learners. */
    public const MIN_JUDGED = 20;
    /** @var float Correlation above which a question tells strong from weak learners. */
    public const DISCRIMINATES = 0.2;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'quizzes';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_ITEM => ['user' => null, 'others' => []],
            self::TABLE_QUESTION => ['user' => null, 'others' => []],
        ];
    }

    /**
     * Read finished attempts after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT qa.id AS rowkey, qa.quiz, qa.userid, qa.attempt, qa.uniqueid, qa.sumgrades, qa.timestart,
                       qa.timefinish, q.course, q.sumgrades AS quizsum, cm.id AS cmid, gi.gradepass, gi.grademax
                  FROM {quiz_attempts} qa
                  JOIN {quiz} q ON q.id = qa.quiz
                  JOIN {modules} m ON m.name = 'quiz'
                  JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = q.id
             LEFT JOIN {grade_items} gi ON gi.itemtype = 'mod' AND gi.itemmodule = 'quiz' AND gi.iteminstance = q.id
                       AND gi.itemnumber = 0
                 WHERE qa.id > :after AND qa.state = :finished AND qa.preview = 0
              ORDER BY qa.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after, 'finished' => 'finished'], 0, $limit));
    }

    /**
     * Rows of a batch: the attempts, and the questions they answered counted per quiz.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $attempts = [];
        $usages = [];
        foreach ($records as $r) {
            $score = (float) $r->quizsum > 0 ? max(0, min(100, (float) $r->sumgrades / (float) $r->quizsum * 100)) : 0;
            $pass = (float) $r->gradepass > 0 && (float) $r->grademax > 0
                ? (float) $r->gradepass / (float) $r->grademax * 100 : self::DEFAULT_PASS;
            $attempts[] = [
                'quizid' => (int) $r->quiz,
                'cmid' => (int) $r->cmid,
                'courseid' => (int) $r->course,
                'userid' => (int) $r->userid,
                'attempt' => (int) $r->attempt,
                'score' => round($score, 2),
                'passed' => (int) (round($score, 2) >= round($pass, 2)),
                'timefinish' => (int) $r->timefinish,
                'duration' => max(0, (int) $r->timefinish - (int) $r->timestart),
            ];
            $usages[(int) $r->uniqueid] = [(int) $r->quiz, (int) $r->course, round($score, 2)];
        }
        $questions = [];
        if ($usages) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($usages), SQL_PARAMS_NAMED);
            $steps = $DB->get_recordset_sql(
                "SELECT qatt.id, qatt.questionusageid, qatt.questionid, s.state
                   FROM {question_attempts} qatt
                   JOIN {question_attempt_steps} s ON s.questionattemptid = qatt.id
                  WHERE qatt.questionusageid {$insql}
                    AND s.sequencenumber = (SELECT MAX(s2.sequencenumber) FROM {question_attempt_steps} s2
                                             WHERE s2.questionattemptid = qatt.id)",
                $params
            );
            foreach ($steps as $step) {
                if (!in_array($step->state, self::ANSWERED, true)) {
                    continue;
                }
                [$quizid, $courseid, $score] = $usages[(int) $step->questionusageid];
                $key = $quizid . '/' . $step->questionid;
                $questions[$key] = $questions[$key] ?? ['quizid' => $quizid, 'courseid' => $courseid,
                    'questionid' => (int) $step->questionid, 'attempts' => 0, 'correct' => 0, 'scoresum' => 0.0,
                    'rightscoresum' => 0.0, 'scoresquares' => 0.0];
                $right = in_array($step->state, self::RIGHT, true);
                $questions[$key]['attempts']++;
                $questions[$key]['correct'] += (int) $right;
                // Sums for the point biserial correlation between getting this question right and the attempt's score.
                $questions[$key]['scoresum'] += $score;
                $questions[$key]['scoresquares'] += $score * $score;
                $questions[$key]['rightscoresum'] += $right ? $score : 0;
            }
            $steps->close();
        }
        return [self::TABLE => $attempts, self::TABLE_QUESTION => array_values($questions)];
    }

    /**
     * Add up the question counts of all batches, name the questions, and write one row per quiz.
     */
    protected function finish_pass(): void {
        global $DB;
        $pass = ['pass' => $this->pass];
        $totals = $DB->get_records_sql(
            "SELECT MIN(t.id) AS id, t.quizid, t.courseid, t.questionid, SUM(t.attempts) AS attempts,
                    SUM(t.correct) AS correct, SUM(t.scoresum) AS scoresum, SUM(t.rightscoresum) AS rightscoresum,
                    SUM(t.scoresquares) AS scoresquares, MAX(q.name) AS name
               FROM {" . self::TABLE_QUESTION . "} t
          LEFT JOIN {question} q ON q.id = t.questionid
              WHERE t.pass = :pass
           GROUP BY t.quizid, t.courseid, t.questionid",
            $pass
        );
        $DB->delete_records(self::TABLE_QUESTION, $pass);
        $rows = [];
        foreach ($totals as $t) {
            $discrim = self::discrimination(
                (int) $t->attempts,
                (int) $t->correct,
                (float) $t->scoresum,
                (float) $t->rightscoresum,
                (float) $t->scoresquares
            );
            $rows[] = ['pass' => $this->pass, 'quizid' => (int) $t->quizid, 'courseid' => (int) $t->courseid,
                'questionid' => (int) $t->questionid, 'attempts' => (int) $t->attempts, 'correct' => (int) $t->correct,
                'scoresum' => (float) $t->scoresum, 'rightscoresum' => (float) $t->rightscoresum,
                'scoresquares' => (float) $t->scoresquares,
                'discrim' => $discrim === null ? null : (int) round($discrim * 100),
                'name' => \core_text::substr(strip_tags((string) $t->name), 0, 1333)];
        }
        $DB->insert_records(self::TABLE_QUESTION, $rows);

        $items = $DB->get_records_sql(
            "SELECT t.quizid, MIN(t.cmid) AS cmid, MIN(t.courseid) AS courseid, q.name
               FROM {" . self::TABLE . "} t
               JOIN {quiz} q ON q.id = t.quizid
              WHERE t.pass = :pass
           GROUP BY t.quizid, q.name",
            $pass
        );
        $rows = [];
        foreach ($items as $item) {
            $rows[] = ['pass' => $this->pass, 'quizid' => (int) $item->quizid, 'cmid' => (int) $item->cmid,
                'courseid' => (int) $item->courseid, 'name' => \core_text::substr((string) $item->name, 0, 1333)];
        }
        $DB->insert_records(self::TABLE_ITEM, $rows);
    }

    /**
     * How well a question tells strong from weak learners: the point biserial correlation between answering it right
     * and the attempt's score, from -1 to 1. Null when too few answered it, or when everyone (or nobody) got it right
     * or every attempt scored the same.
     *
     * @param int $n Answers.
     * @param int $right Answers fully right.
     * @param float $scoresum Sum of the attempts' scores.
     * @param float $rightscoresum Sum of the scores of the attempts that got it right.
     * @param float $scoresquares Sum of the squared scores.
     * @return float|null
     */
    public static function discrimination(int $n, int $right, float $scoresum, float $rightscoresum, float $scoresquares): ?float {
        if ($n < self::MIN_JUDGED) {
            return null;
        }
        $variancex = $n * $right - $right * $right;
        $variancey = $n * $scoresquares - $scoresum * $scoresum;
        if ($variancex <= 0 || $variancey <= 1e-9) {
            return null;
        }
        $r = ($n * $rightscoresum - $right * $scoresum) / sqrt($variancex * $variancey);
        return max(-1.0, min(1.0, $r));
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {quiz_attempts}');
    }
}
