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

namespace local_chronifycompliance\report;

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\datasets\assignments as assignments_dataset;
use local_chronifycompliance\data\datasets\grades as grades_dataset;
use local_chronifycompliance\data\datasets\questionbank as questionbank_dataset;
use local_chronifycompliance\data\datasets\quizzes as quizzes_dataset;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(assignments_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(grades_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizzes_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(questionbank_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\assignments::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\quizzes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\questionbank::class)]
/**
 * Tests of the assessment datasets and reports: Assignments, Grades, Quizzes and Question bank.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\data\datasets\assignments
 * @covers \local_chronifycompliance\data\datasets\grades
 * @covers \local_chronifycompliance\data\datasets\quizzes
 * @covers \local_chronifycompliance\data\datasets\questionbank
 * @covers \local_chronifycompliance\report\reports\assignments
 * @covers \local_chronifycompliance\report\reports\grades
 * @covers \local_chronifycompliance\report\reports\quizzes
 * @covers \local_chronifycompliance\report\reports\questionbank
 */
final class assessment_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass Teacher. */
    private \stdClass $teacher;
    /** @var \stdClass[] Learners 1 to 4. */
    private array $learners = [];

    /**
     * A course with a teacher, four learners, an assignment, a quiz, questions and final grades, then a refresh.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $now = time();
        $day = fn(float $days) => (int) ($now - $days * DAYSECS);
        $this->course = $gen->create_course(['fullname' => 'Leadership Foundations']);
        $this->teacher = $gen->create_user(['firstname' => 'Chen', 'lastname' => 'Wei']);
        $gen->enrol_user($this->teacher->id, $this->course->id, 'editingteacher');
        for ($i = 1; $i <= 4; $i++) {
            $this->learners[$i] = $gen->create_user();
            $gen->enrol_user($this->learners[$i]->id, $this->course->id, 'student');
        }

        // Assignment due 5 days ago: [learner, submitted days ago, graded days ago or null].
        $assign = $gen->create_module('assign', ['course' => $this->course->id, 'name' => 'Case study 2',
            'duedate' => $day(5)]);
        foreach ([[1, 10, null], [2, 2, null], [3, 6, 2], [4, 4, 1]] as [$i, $submitted, $graded]) {
            $DB->insert_record('assign_submission', ['assignment' => $assign->id, 'userid' => $this->learners[$i]->id,
                'timecreated' => $day($submitted), 'timemodified' => $day($submitted), 'status' => 'submitted',
                'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1]);
            if ($graded !== null) {
                $DB->insert_record('assign_grades', ['assignment' => $assign->id, 'userid' => $this->learners[$i]->id,
                    'timecreated' => $day($graded), 'timemodified' => $day($graded), 'grader' => $this->teacher->id,
                    'grade' => 80, 'attemptnumber' => 0]);
            }
        }

        // Quiz with one true or false question, an unused question and a hidden one.
        $qgen = $gen->get_plugin_generator('core_question');
        $category = $qgen->create_question_category(['contextid' => \context_course::instance($this->course->id)->id,
            'name' => 'Module 3 bank']);
        $quiz = $gen->create_module('quiz', ['course' => $this->course->id, 'name' => 'Module 3 check', 'sumgrades' => 1,
            'grade' => 100]);
        $question = $qgen->create_question('truefalse', null, ['category' => $category->id,
            'name' => 'Is a postcode personal data?']);
        quiz_add_quiz_question($question->id, $quiz);
        $qgen->create_question('shortanswer', null, ['category' => $category->id]);
        $hidden = $qgen->create_question('multichoice', null, ['category' => $category->id]);
        $DB->set_field('question_versions', 'status', 'hidden', ['questionid' => $hidden->id]);
        $quizgen = $gen->get_plugin_generator('mod_quiz');
        foreach ([[1, ['True']], [2, ['False', 'True']]] as [$i, $answers]) {
            $this->setUser($this->learners[$i]);
            foreach ($answers as $answer) {
                $attempt = $quizgen->create_attempt($quiz->id, $this->learners[$i]->id);
                $quizgen->submit_responses($attempt->id, [1 => $answer], false, true, $day(1));
            }
        }
        $this->setAdminUser();

        // Final grades out of 100, no grade to pass (half the total counts).
        $item = \grade_item::fetch_course_item($this->course->id);
        $DB->set_field('grade_items', 'grademax', 100, ['id' => $item->id]);
        $DB->set_field('grade_items', 'gradepass', 0, ['id' => $item->id]);
        foreach ([1 => 95, 2 => 40, 3 => 70, 4 => 60] as $i => $grade) {
            $record = ['itemid' => $item->id, 'userid' => $this->learners[$i]->id, 'finalgrade' => $grade,
                'timecreated' => $day(3), 'timemodified' => $day(3)];
            if ($id = $DB->get_field('grade_grades', 'id', ['itemid' => $item->id, 'userid' => $this->learners[$i]->id])) {
                $DB->update_record('grade_grades', ['id' => $id] + $record);
            } else {
                $DB->insert_record('grade_grades', $record);
            }
        }

        foreach (['assignments', 'grades', 'quizzes', 'questionbank'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            $this->assertSame(refresher::RESULT_DONE, refresher::refresh($dataset, ['pace' => 0])->result, $id);
        }
    }

    /**
     * Values of the four numbers.
     *
     * @param string $id
     * @param array $filters
     * @return string[]
     */
    private function numbers(string $id, array $filters = []): array {
        $report = report_registry::get_report($id);
        return array_column($report->get_numbers(filters::from_array($filters + ['period' => 30])), 'value');
    }

    /**
     * First column and one more of each table row.
     *
     * @param string $id
     * @param int $column
     * @return string[]
     */
    private function table(string $id, int $column): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array(['period' => 30]), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][0]['html']) . ': ' . strip_tags($r['cells'][$column]['html']),
            $table['rows']
        );
    }

    /**
     * Assignments: waiting, waiting more than a week, median time to grade, late; ages, teachers and the table.
     */
    public function test_assignments(): void {
        $this->assertSame(['2', '1', '3.5 days', '50%'], $this->numbers('assignments'));
        $report = report_registry::get_report('assignments');
        $filters = filters::from_array(['period' => 30]);
        $this->assertSame('2 submissions are waiting to be graded, 1 for more than 7 days', $report->get_headline($filters));
        $cards = $report->get_cards($filters)[0]['cards'];
        $this->assertSame([1.0, 0.0, 1.0, 0.0], array_column($cards[0]['chart']['hbars']['rows'], 'raw'));
        $this->assertSame('Chen Wei', $cards[1]['chart']['hbars']['rows'][0]['label']);
        $this->assertSame(['Case study 2: 2'], $this->table('assignments', 2));
        $this->assertSame(['Case study 2: Chen Wei'], $this->table('assignments', 6));
        // Another teacher's filter leaves nothing.
        $this->assertSame(['0', '0', '-', '0%'], $this->numbers('assignments', ['extra' => ['teacher' => $this->learners[1]->id]]));
    }

    /**
     * Grades: average, pass rate, spread and the course row with its median.
     */
    public function test_grades(): void {
        $this->assertSame(['66%', '75%', '0', '0'], $this->numbers('grades'));
        $report = report_registry::get_report('grades');
        $cards = $report->get_cards(filters::from_array(['period' => 30]));
        $cols = $cards[0]['cards'][0]['chart']['columns'];
        $this->assertSame([0, 0, 0, 0, 1, 0, 1, 1, 0, 1], array_map('intval', array_column($cols['cols'], 'raw')));
        $this->assertSame(50.0, (float) $cols['marker']['left']);
        $this->assertSame(['Leadership Foundations: 65%'], $this->table('grades', 4));
    }

    /**
     * Quizzes: attempts, average, first attempt passes, attempts per learner, and attempts needed to pass.
     */
    public function test_quizzes(): void {
        $this->assertSame(['3', '67%', '50%', '1.5'], $this->numbers('quizzes'));
        $report = report_registry::get_report('quizzes');
        $cards = $report->get_cards(filters::from_array(['period' => 30]))[0]['cards'];
        $this->assertSame([], $cards[0]['chart']['hbars']['rows'], 'No question has 20 attempts');
        $this->assertSame([1, 1, 0, 0], array_map('intval', array_column($cards[1]['chart']['columns']['cols'], 'raw')));
        $this->assertSame(['Module 3 check: 3'], $this->table('quizzes', 2));
        global $DB;
        $question = $DB->get_record(quizzes_dataset::TABLE_QUESTION, []);
        $this->assertSame([3, 2], [(int) $question->attempts, (int) $question->correct]);
    }

    /**
     * Question counts written in several batches add up to one row per quiz and question.
     */
    public function test_quiz_questions_in_batches(): void {
        global $DB;
        $dataset = dataset_registry::get_dataset('quizzes');
        refresher::reset($dataset);
        do {
            $outcome = refresher::refresh($dataset, ['pace' => 0, 'batchsize' => 1]);
        } while ($outcome->result === refresher::RESULT_MORE);
        $this->assertSame(refresher::RESULT_DONE, $outcome->result);
        $questions = $DB->get_records(quizzes_dataset::TABLE_QUESTION);
        $this->assertCount(1, $questions);
        $question = reset($questions);
        $this->assertSame([3, 2], [(int) $question->attempts, (int) $question->correct]);
    }

    /**
     * Question bank: questions, unused, categories, hidden, and the category row.
     */
    public function test_questionbank(): void {
        $numbers = $this->numbers('questionbank');
        $this->assertSame(['3', '2', '1'], [$numbers[0], $numbers[1], $numbers[3]]);
        $this->assertSame(['Module 3 bank: 2'], $this->table('questionbank', 3));
        $this->assertSame('Never', reports\questionbank::last_used(0));
        $this->assertSame('Today', reports\questionbank::last_used(time()));
    }

    /**
     * Random questions mark their category, and its sub categories when asked, as used.
     */
    public function test_random_categories(): void {
        global $DB;
        $categories = [10 => (object) ['id' => 10, 'parent' => 1], 11 => (object) ['id' => 11, 'parent' => 10],
            12 => (object) ['id' => 12, 'parent' => 1]];
        $DB->insert_record('question_set_references', ['usingcontextid' => 1, 'component' => 'mod_quiz',
            'questionarea' => 'slot', 'itemid' => 1, 'questionscontextid' => 1,
            'filtercondition' => json_encode(['filter' => ['category' => ['values' => [10],
                'filteroptions' => ['includesubcategories' => true]]]])]);
        $used = questionbank_dataset::random_categories($categories);
        sort($used);
        $this->assertSame([10, 11], $used);
    }

    /**
     * A learner deleted leaves no rows; a teacher deleted is no longer named.
     */
    public function test_delete_user(): void {
        global $DB;
        foreach (['assignments', 'grades', 'quizzes'] as $id) {
            dataset_registry::get_dataset($id)->delete_user((int) $this->learners[2]->id);
        }
        foreach ([assignments_dataset::TABLE, grades_dataset::TABLE, quizzes_dataset::TABLE] as $table) {
            $this->assertFalse($DB->record_exists($table, ['userid' => $this->learners[2]->id]), $table);
        }
        dataset_registry::get_dataset('assignments')->delete_user((int) $this->teacher->id);
        $this->assertFalse($DB->record_exists(assignments_dataset::TABLE, ['graderid' => $this->teacher->id]));
        $this->assertFalse($DB->record_exists(assignments_dataset::TABLE_ITEM, ['teacherid' => $this->teacher->id]));
    }
}
