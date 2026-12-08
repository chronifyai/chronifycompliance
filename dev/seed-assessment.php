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

/**
 * Development tool: add assessment data to a test site for the Assignments, Grades, Quizzes and Question bank
 * reports: a few courses with teachers and learners, assignments with submissions waiting and graded, quizzes with
 * questions and finished attempts, unused and hidden questions, and final course grades. Times are spread over the
 * last 90 days. Uses Moodle's data generators, so it works on every database. Not part of the plugin release.
 *
 * Usage, from the Moodle directory:
 *   php local/chronifycompliance/dev/seed-assessment.php --learners=40
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(getcwd() . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/vendor/autoload.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

[$options] = cli_get_params(['learners' => 40]);
\core\session\manager::set_user(get_admin());
$CFG->noemailever = true;
mt_srand(42);
$gen = new testing_data_generator();
$qgen = $gen->get_plugin_generator('core_question');
$quizgen = $gen->get_plugin_generator('mod_quiz');
$now = time();
$ago = fn(float $days) => (int) ($now - $days * DAYSECS);

$categories = [];
foreach (['Compliance', 'Skills', 'Leadership'] as $name) {
    $categories[$name] = $DB->get_field('course_categories', 'id', ['name' => $name])
        ?: $gen->create_category(['name' => $name])->id;
}
$teachers = [];
foreach ([['Maria', 'Lopez'], ['Daniel', 'Okafor'], ['Priya', 'Nair'], ['Tom', 'Becker'], ['Chen', 'Wei']] as [$first, $last]) {
    $username = 'assess_' . strtolower($first);
    $teachers[] = $DB->get_record('user', ['username' => $username])
        ?: $gen->create_user(['username' => $username, 'firstname' => $first, 'lastname' => $last]);
}
$learners = [];
for ($i = 1; $i <= (int) $options['learners']; $i++) {
    $username = 'assess_learner' . $i;
    $learners[] = $DB->get_record('user', ['username' => $username]) ?: $gen->create_user(['username' => $username]);
}

// Course => [category, teacher, assignments, quiz, typical grade, typical days to grade].
$plan = [
    'Leadership Foundations' => ['Leadership', 4, ['Case study 2', 'Team plan'], 'Final assessment', 72, 6.8],
    'Code of Conduct 2026' => ['Compliance', 3, ['Final essay'], 'Scenario quiz', 71, 4.2],
    'Fire safety refresher' => ['Compliance', 2, ['Risk assessment upload'], 'Knowledge check', 88, 2.6],
    'New Starter Induction' => ['Skills', 0, ['Reflection log'], 'Welcome check', 81, 0.9],
    'Excel for Analysts' => ['Skills', 1, ['Spreadsheet task'], 'Formulas test', 94, 1.8],
    'Statistics refresher' => ['Skills', 1, ['Data exercise'], 'Module 3 check', 49, 1.8],
];
$truefalse = ['What counts as personal data?', 'First action on a fire alarm', 'Which retention period applies to HR files?',
    'Select every lawful basis that fits', 'Order the escalation steps', 'Is a postcode personal data?'];
foreach ($plan as $fullname => [$category, $t, $assignments, $quizname, $typical, $gradedays]) {
    $shortname = 'assess_' . substr(md5($fullname), 0, 8);
    if ($DB->record_exists('course', ['shortname' => $shortname])) {
        mtrace("Skipping {$fullname}: already seeded");
        continue;
    }
    $course = $gen->create_course(['fullname' => $fullname, 'shortname' => $shortname, 'category' => $categories[$category]]);
    $teacher = $teachers[$t];
    $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
    foreach ($learners as $learner) {
        $gen->enrol_user($learner->id, $course->id, 'student');
    }

    foreach ($assignments as $name) {
        $due = $ago(mt_rand(5, 40));
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => $name, 'duedate' => $due,
            'assignsubmission_onlinetext_enabled' => 1]);
        foreach ($learners as $learner) {
            if (mt_rand(1, 100) > 80) {
                continue;
            }
            $submitted = $ago(mt_rand(0, 6000) / 100);
            $sid = $DB->insert_record('assign_submission', ['assignment' => $assign->id, 'userid' => $learner->id,
                'timecreated' => $submitted, 'timemodified' => $submitted, 'timestarted' => $submitted,
                'status' => 'submitted', 'groupid' => 0, 'attemptnumber' => 0, 'latest' => 1]);
            $age = ($now - $submitted) / DAYSECS;
            $days = max(0.1, $gradedays * (0.5 + mt_rand(0, 100) / 100));
            if ($age > $days && mt_rand(1, 100) <= 85) {
                $DB->insert_record('assign_grades', ['assignment' => $assign->id, 'userid' => $learner->id,
                    'timecreated' => $submitted + (int) ($days * DAYSECS), 'timemodified' => $submitted + (int) ($days * DAYSECS),
                    'grader' => $teacher->id, 'grade' => mt_rand(40, 100), 'attemptnumber' => 0]);
            }
            unset($sid);
        }
    }

    // Questions: some in the quiz, some unused, one hidden.
    $context = context_course::instance($course->id);
    $cat = $qgen->create_question_category(['contextid' => $context->id, 'name' => $quizname . ' bank']);
    $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => $quizname, 'sumgrades' => 0, 'grade' => 100]);
    $slots = 0;
    foreach ($truefalse as $i => $text) {
        $question = $qgen->create_question('truefalse', null, ['category' => $cat->id, 'name' => $text]);
        if ($i < 4) {
            quiz_add_quiz_question($question->id, $quiz);
            $slots++;
        }
    }
    $qgen->create_question('shortanswer', null, ['category' => $cat->id, 'name' => 'Spare short answer']);
    $old = $qgen->create_question('multichoice', null, ['category' => $cat->id, 'name' => 'Old multiple choice']);
    $DB->set_field('question_versions', 'status', 'hidden', ['questionid' => $old->id]);
    $quizobj = \mod_quiz\quiz_settings::create($quiz->id);
    \mod_quiz\grade_calculator::create($quizobj)->recompute_quiz_sumgrades();
    $DB->set_field('grade_items', 'gradepass', 50, ['itemtype' => 'mod', 'itemmodule' => 'quiz', 'iteminstance' => $quiz->id]);

    $skill = $typical / 100;
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > 85) {
            continue;
        }
        $tries = mt_rand(1, 100) <= 70 ? 1 : mt_rand(2, 4);
        $start = $ago(mt_rand(100, 8500) / 100);
        // Attempts start as the current user.
        \core\session\manager::set_user($learner);
        for ($n = 1; $n <= $tries; $n++) {
            $attempt = $quizgen->create_attempt($quiz->id, $learner->id);
            $responses = [];
            for ($slot = 1; $slot <= $slots; $slot++) {
                $right = mt_rand(1, 100) <= (int) ($skill * 100) - $slot * 6 + $n * 8;
                $responses[$slot] = $right ? 'True' : 'False';
            }
            $finish = min($now - 60, $start + mt_rand(300, 1500));
            // The generator's submit_responses() only runs in unit tests: post the answers through the attempt API.
            $quba = question_engine::load_questions_usage_by_activity($attempt->uniqueid);
            $post = [];
            foreach ($responses as $slot => $answer) {
                $qa = $quba->get_question_attempt($slot);
                $post[$qa->get_qt_field_name('answer')] = $answer === 'True' ? '1' : '0';
                $post[$qa->get_control_field_name('sequencecheck')] = (string) $qa->get_sequence_check_count();
            }
            $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
            $attemptobj->process_submitted_actions($finish - 10, false, $post);
            $attemptobj->process_finish($finish, false);
            $DB->set_field('quiz_attempts', 'timestart', $start, ['id' => $attempt->id]);
            $start = min($now - 120, $finish + mt_rand(1, 4) * DAYSECS);
        }
    }

    \core\session\manager::set_user(get_admin());

    // Final course grades.
    $item = grade_item::fetch_course_item($course->id);
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > 90) {
            continue;
        }
        $grade = max(0, min(100, $typical + mt_rand(-25, 20)));
        $time = $ago(mt_rand(0, 8500) / 100);
        $max = (float) $DB->get_field('grade_items', 'grademax', ['id' => $item->id]) ?: 100;
        $record = ['itemid' => $item->id, 'userid' => $learner->id, 'rawgrade' => null, 'finalgrade' => $grade / 100 * $max,
            'rawgrademax' => $max, 'rawgrademin' => 0, 'timecreated' => $time, 'timemodified' => $time];
        if ($id = $DB->get_field('grade_grades', 'id', ['itemid' => $item->id, 'userid' => $learner->id])) {
            $DB->update_record('grade_grades', ['id' => $id] + $record);
        } else {
            $DB->insert_record('grade_grades', $record);
        }
    }
    mtrace("Seeded {$fullname}");
}
mtrace('Done. Refresh the assignments, grades, quizzes and questionbank datasets to see the reports.');
