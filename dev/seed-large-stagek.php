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
 * Development tool: add data for the Stage K reports to the large test site made by seed-large-site.php and
 * seed-large-extras.php, to measure their datasets and pages. Per seed course (100 by default) it makes six pages, an
 * assignment, a quiz with five questions, a forum, a feedback activity and an H5P activity with Moodle's generators,
 * then adds rows in bulk with SQL for up to 2,000 learners per course: page views in the log, submissions and grades,
 * final grades, quiz attempts with their question attempts, forum discussions and replies, H5P attempts, feedback
 * answers, course completions, badges earned, learning plans with ratings, and private and group messages.
 * PostgreSQL only. Not part of the plugin release.
 *
 * Usage, from the Moodle directory (about 10 minutes for the defaults):
 *   php local/chronifycompliance/dev/seed-large-stagek.php [--courses=100] [--learners=2000]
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
require_once($CFG->dirroot . '/badges/tests/generator/lib.php');

[$options] = cli_get_params(['courses' => 100, 'learners' => 2000, 'from' => '']);
// Steps in order; --from=<step> starts there after an interrupted run (the activities are found again).
$steps = ['activities', 'views', 'submissions', 'grades', 'quizzes', 'forums', 'h5p', 'feedback', 'completions', 'badges',
    'competencies', 'messages'];
$from = (string) $options['from'];
$run = fn(string $step) => $from === '' || array_search($step, $steps, true) >= array_search($from, $steps, true);
if ($DB->get_dbfamily() !== 'postgres') {
    cli_error('This tool needs PostgreSQL.');
}
\core\session\manager::set_user(get_admin());
$CFG->noemailever = true;
$gen = new testing_data_generator();
$qgen = $gen->get_plugin_generator('core_question');
$start = microtime(true);
$say = fn(string $text) => mtrace(sprintf('%5ds  %s', round(microtime(true) - $start), $text));
$now = time();
$p = $CFG->prefix;

$courses = $DB->get_records_select('course', "shortname LIKE 'seed%'", null, 'id', 'id, fullname', 0, (int) $options['courses']);
if (!$courses) {
    cli_error('Run seed-large-site.php and seed-large-extras.php first.');
}
if ($from === '' && $DB->record_exists('page', ['course' => reset($courses)->id, 'name' => 'Stage K page 1'])) {
    cli_error('Already seeded. Use --from=<step> to go on after an interrupted run.');
}

// Learners per course: the first enrolled users, numbered from 1.
$DB->execute("DROP TABLE IF EXISTS tmp_lcc_learners");
$DB->execute("CREATE TABLE tmp_lcc_learners AS
    SELECT courseid, userid, rn FROM (
        SELECT courseid, userid, ROW_NUMBER() OVER (PARTITION BY courseid ORDER BY userid) AS rn
          FROM (SELECT DISTINCT e.courseid, ue.userid
                  FROM {$p}user_enrolments ue JOIN {$p}enrol e ON e.id = ue.enrolid
                 WHERE e.courseid IN (" . implode(',', array_keys($courses)) . ")) d) x
     WHERE rn <= " . (int) $options['learners']);
$DB->execute("CREATE INDEX tmp_lcc_learners_c ON tmp_lcc_learners (courseid, rn)");
$say('Learners: ' . $DB->count_records_sql('SELECT COUNT(1) FROM tmp_lcc_learners'));

// Roles: learners are students, the first enrolled user teaches.
$student = $DB->get_field('role', 'id', ['shortname' => 'student']);
$teacher = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
$run('activities') && $DB->execute("INSERT INTO {$p}role_assignments (roleid, contextid, userid, timemodified,
    modifierid, component, itemid, sortorder)
    SELECT CASE WHEN l.rn = 1 THEN {$teacher} ELSE {$student} END, ctx.id, l.userid, {$now}, 2, '', 0, 0
      FROM tmp_lcc_learners l JOIN {$p}context ctx ON ctx.instanceid = l.courseid AND ctx.contextlevel = 50");
$say('Roles');

// Activities with Moodle's generators.
$ids = ['page' => [], 'assign' => [], 'quiz' => [], 'forum' => [], 'feedback' => [], 'h5p' => [], 'questions' => []];
foreach ($run('activities') ? $courses : [] as $course) {
    $DB->update_record('course', ['id' => $course->id, 'enablecompletion' => 1, 'startdate' => $now - 200 * DAYSECS,
        'enddate' => $now - 200 * DAYSECS + (30 + $course->id % 3 * 30) * DAYSECS]);
    for ($i = 1; $i <= 6; $i++) {
        $ids['page'][$course->id][] = $gen->create_module('page', ['course' => $course->id, 'name' => 'Stage K page ' . $i])->cmid;
    }
    $ids['assign'][$course->id] = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Case study',
        'duedate' => $now - 20 * DAYSECS]);
    $quiz = $gen->create_module('quiz', ['course' => $course->id, 'name' => 'Knowledge check', 'sumgrades' => 0, 'grade' => 100]);
    $category = $qgen->create_question_category(['contextid' => context_course::instance($course->id)->id]);
    for ($i = 1; $i <= 5; $i++) {
        $question = $qgen->create_question('truefalse', null, ['category' => $category->id, 'name' => 'Question ' . $i]);
        quiz_add_quiz_question($question->id, $quiz);
        $ids['questions'][$quiz->id][] = $question->id;
    }
    \mod_quiz\grade_calculator::create(\mod_quiz\quiz_settings::create($quiz->id))->recompute_quiz_sumgrades();
    $ids['quiz'][$course->id] = $quiz;
    $ids['forum'][$course->id] = $gen->create_module('forum', ['course' => $course->id, 'name' => 'Questions']);
    $feedback = $gen->create_module('feedback', ['course' => $course->id, 'name' => 'Survey']);
    foreach (['The course met its goals', 'The content was clear', 'The length was right', 'I would recommend it'] as $n => $q) {
        $ids['feedback'][$course->id][] = [$feedback->id, $DB->insert_record('feedback_item', ['feedback' => $feedback->id,
            'template' => 0, 'name' => $q, 'label' => '', 'presentation' => 'r>>>>>1####1|2####2|3####3|4####4|5####5',
            'typ' => 'multichoicerated', 'hasvalue' => 1, 'position' => $n + 1, 'required' => 0, 'dependitem' => 0,
            'dependvalue' => '', 'options' => ''])];
    }
    $ids['h5p'][$course->id] = $gen->create_module('h5pactivity', ['course' => $course->id, 'name' => 'Interactive check']);
    \grade_item::fetch_course_item($course->id);
}
if (!$run('activities')) {
    // Find the activities of the earlier run.
    foreach ($courses as $course) {
        $ids['page'][$course->id] = [];
        for ($i = 1; $i <= 6; $i++) {
            $ids['page'][$course->id][] = (int) $DB->get_field_sql(
                "SELECT cm.id FROM {page} x JOIN {modules} m ON m.name = 'page'
                JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = x.id WHERE x.course = ? AND x.name = ?",
                [$course->id, 'Stage K page ' . $i]
            );
        }
        $ids['assign'][$course->id] = $DB->get_record('assign', ['course' => $course->id, 'name' => 'Case study']);
        $quiz = $DB->get_record('quiz', ['course' => $course->id, 'name' => 'Knowledge check']);
        $quiz->cmid = get_coursemodule_from_instance('quiz', $quiz->id)->id;
        $ids['quiz'][$course->id] = $quiz;
        $ids['questions'][$quiz->id] = array_values($DB->get_fieldset_sql("SELECT qv.questionid FROM {quiz_slots} s
            JOIN {question_references} r ON r.itemid = s.id AND r.component = 'mod_quiz' AND r.questionarea = 'slot'
            JOIN {question_versions} qv ON qv.questionbankentryid = r.questionbankentryid
           WHERE s.quizid = ? ORDER BY s.slot", [$quiz->id]));
        $ids['forum'][$course->id] = $DB->get_record('forum', ['course' => $course->id, 'name' => 'Questions']);
        $feedbackid = $DB->get_field('feedback', 'id', ['course' => $course->id, 'name' => 'Survey']);
        foreach ($DB->get_fieldset_select('feedback_item', 'id', 'feedback = ? ORDER BY position', [$feedbackid]) as $itemid) {
            $ids['feedback'][$course->id][] = [$feedbackid, (int) $itemid];
        }
        $ids['h5p'][$course->id] = $DB->get_record('h5pactivity', ['course' => $course->id, 'name' => 'Interactive check']);
    }
}
$say('Activities');

if ($run('views')) {
    // Page views in the log: each learner reaches a random number of pages in order.
    foreach ($ids['page'] as $courseid => $cms) {
        foreach ($cms as $n => $cmid) {
            $ctx = context_module::instance($cmid)->id;
            $DB->execute("INSERT INTO {$p}logstore_standard_log (eventname, component, action, target, crud, edulevel, contextid,
                    contextlevel, contextinstanceid, userid, courseid, anonymous, timecreated, origin)
                SELECT '\\mod_page\\event\\course_module_viewed', 'mod_page', 'viewed', 'course_module', 'r', 2,
                    {$ctx}, 70, {$cmid},
                       l.userid, l.courseid, 0, {$now} - ((l.rn * 7919) % 80) * 86400 + {$n} * 3600, 'web'
                  FROM tmp_lcc_learners l
                 WHERE l.courseid = {$courseid} AND (l.rn * 31) % 7 >= {$n}");
        }
    }
    $say('Page views');
}

if ($run('submissions')) {
    // Assignment submissions (60%), graded after 1 to 6 days (75%).
    foreach ($ids['assign'] as $courseid => $assign) {
        $DB->execute("INSERT INTO {$p}assign_submission (assignment, userid, timecreated, timemodified, timestarted,
            status, groupid,
                attemptnumber, latest)
            SELECT {$assign->id}, l.userid, t, t, t, 'submitted', 0, 0, 1
              FROM (SELECT userid, rn, {$now} - ((rn * 104729) % 7776000) AS t FROM tmp_lcc_learners
                     WHERE courseid = {$courseid} AND rn % 5 < 3) l");
        $DB->execute("INSERT INTO {$p}assign_grades (assignment, userid, timecreated, timemodified, grader, grade, attemptnumber)
            SELECT s.assignment, s.userid, s.timemodified + (1 + s.userid % 6) * 86400, s.timemodified + (1 + s.userid % 6) * 86400,
                   (SELECT userid FROM tmp_lcc_learners WHERE courseid = {$courseid} AND rn = 1), 40 + s.userid % 60, 0
              FROM {$p}assign_submission s
             WHERE s.assignment = {$assign->id} AND s.userid % 4 <> 0 AND s.timemodified + (1 + s.userid % 6) * 86400 < {$now}");
    }
    $say('Submissions');
}

if ($run('grades')) {
    // Final grades (90%).
    $DB->execute("INSERT INTO {$p}grade_grades (itemid, userid, finalgrade, rawgrademax, rawgrademin, timecreated, timemodified)
        SELECT gi.id, l.userid, gi.grademax * (30 + (l.rn * 37) % 70) / 100.0, gi.grademax, 0,
               {$now} - ((l.rn * 7) % 300) * 86400, {$now} - ((l.rn * 7) % 300) * 86400
          FROM tmp_lcc_learners l JOIN {$p}grade_items gi ON gi.courseid = l.courseid AND gi.itemtype = 'course'
         WHERE l.rn % 10 <> 0
           AND NOT EXISTS (SELECT 1 FROM {$p}grade_grades g WHERE g.itemid = gi.id AND g.userid = l.userid)");
    $say('Final grades');
}

if ($run('quizzes')) {
    // Quiz attempts (60%, a second attempt for a third of them), with question usages and five question attempts each.
    foreach ($ids['quiz'] as $courseid => $quiz) {
        $ctx = context_module::instance($quiz->cmid)->id;
        foreach ([1, 2] as $attempt) {
            $where = "courseid = {$courseid} AND rn % 5 < 3" . ($attempt === 2 ? ' AND rn % 3 = 0' : '');
            $DB->execute("DROP TABLE IF EXISTS tmp_lcc_att");
            $DB->execute("CREATE TABLE tmp_lcc_att AS SELECT userid, rn, nextval('{$p}question_usages_id_seq') AS usageid,
                {$now} - ((rn * 7907 + {$attempt}) % 7776000) AS t FROM tmp_lcc_learners WHERE {$where}");
            $DB->execute("INSERT INTO {$p}question_usages (id, contextid, component, preferredbehaviour)
                SELECT usageid, {$ctx}, 'mod_quiz', 'deferredfeedback' FROM tmp_lcc_att");
            $DB->execute("INSERT INTO {$p}quiz_attempts (quiz, userid, attempt, uniqueid, layout, currentpage, preview, state,
                    timestart, timefinish, timemodified, timemodifiedoffline, sumgrades)
                SELECT {$quiz->id}, userid, {$attempt}, usageid, '1,2,3,4,5,0', 0, 0, 'finished', t - 600, t, t, 0,
                       ((rn * 13 + {$attempt}) % 6)
                  FROM tmp_lcc_att");
            foreach ($ids['questions'][$quiz->id] as $slot => $questionid) {
                $s = $slot + 1;
                $DB->execute("INSERT INTO {$p}question_attempts (questionusageid, slot, behaviour, questionid, variant, maxmark,
                        minfraction, maxfraction, flagged, questionsummary, rightanswer, responsesummary, timemodified)
                    SELECT usageid, {$s}, 'deferredfeedback', {$questionid}, 1, 1, 0, 1, 0, '', 'True', '', t FROM tmp_lcc_att");
            }
            $DB->execute("INSERT INTO {$p}question_attempt_steps (questionattemptid, sequencenumber, state, fraction, timecreated,
                    userid)
                SELECT qa.id, 1,
                    CASE WHEN (a.rn + qa.slot * 3) % 10 < 3 + qa.slot THEN 'gradedright' ELSE 'gradedwrong' END, 0, a.t,
                       a.userid
                  FROM tmp_lcc_att a JOIN {$p}question_attempts qa ON qa.questionusageid = a.usageid");
        }
    }
    $DB->execute("DROP TABLE IF EXISTS tmp_lcc_att");
    $say('Quiz attempts');
}

if ($run('forums')) {
    // Forum discussions (40%) with up to three replies.
    foreach ($ids['forum'] as $courseid => $forum) {
        $DB->execute("INSERT INTO {$p}forum_discussions (course, forum, name, firstpost, userid, groupid, assessed, timemodified,
                usermodified, timestart, timeend, pinned, timelocked)
            SELECT {$courseid}, {$forum->id}, 'Question ' || rn, 0, userid, -1, 0, {$now} - ((rn * 7841) % 7776000),
                userid, 0, 0, 0, 0
              FROM tmp_lcc_learners WHERE courseid = {$courseid} AND rn % 5 < 2");
        $DB->execute("INSERT INTO {$p}forum_posts (discussion, parent, userid, created, modified, mailed, subject, message,
                messageformat, messagetrust, attachment, totalscore, mailnow, deleted, privatereplyto, wordcount, charcount)
            SELECT d.id, 0, d.userid, d.timemodified, d.timemodified, 1, d.name, 'Question', 1, 0, '', 0, 0, 0, 0, 1, 8
              FROM {$p}forum_discussions d WHERE d.forum = {$forum->id}");
        $DB->execute("UPDATE {$p}forum_discussions d SET firstpost = (SELECT p.id FROM {$p}forum_posts p WHERE p.discussion = d.id)
             WHERE d.forum = {$forum->id}");
        $DB->execute("INSERT INTO {$p}forum_posts (discussion, parent, userid, created, modified, mailed, subject, message,
                messageformat, messagetrust, attachment, totalscore, mailnow, deleted, privatereplyto, wordcount, charcount)
            SELECT d.id, d.firstpost,
                (SELECT userid FROM tmp_lcc_learners WHERE courseid = {$courseid} AND rn = 1 + (d.id + r) % 50),
                   d.timemodified + (2 + (d.id * r) % 60) * 3600, d.timemodified, 1, 'Re', 'Reply', 1, 0, '', 0, 0, 0, 0, 1, 5
              FROM {$p}forum_discussions d CROSS JOIN generate_series(1, 3) r
             WHERE d.forum = {$forum->id} AND (d.id + r) % 4 <> 0 AND d.timemodified + (2 + (d.id * r) % 60) * 3600 < {$now}");
    }
    $say('Forum posts');
}

if ($run('h5p')) {
    // H5P attempts (60%), finished half the time.
    foreach ($ids['h5p'] as $courseid => $h5p) {
        $DB->execute("INSERT INTO {$p}h5pactivity_attempts (h5pactivityid, userid, attempt, timecreated, timemodified, rawscore,
                maxscore, scaled, duration, completion, success)
            SELECT {$h5p->id}, userid, 1, t, t, CASE WHEN rn % 2 = 0 THEN rn % 11 ELSE 0 END,
                CASE WHEN rn % 2 = 0 THEN 10 ELSE 0 END,
                   0, 300, CASE WHEN rn % 2 = 0 THEN 1 ELSE 0 END, CASE WHEN rn % 2 = 0 THEN 1 ELSE 0 END
              FROM (SELECT userid, rn, {$now} - ((rn * 6151) % 7776000) AS t FROM tmp_lcc_learners
                     WHERE courseid = {$courseid} AND rn % 5 < 3) l");
    }
    $say('H5P attempts');
}

if ($run('feedback')) {
    // Feedback responses (25%) with four rated answers each.
    foreach ($ids['feedback'] as $courseid => $items) {
        $feedbackid = $items[0][0];
        $DB->execute("INSERT INTO {$p}feedback_completed (feedback, userid, timemodified, random_response,
            anonymous_response, courseid)
            SELECT {$feedbackid}, 0, {$now} - ((rn * 5821) % 7776000), rn, 1, 0
              FROM tmp_lcc_learners WHERE courseid = {$courseid} AND rn % 4 = 0");
        foreach ($items as [, $itemid]) {
            $DB->execute("INSERT INTO {$p}feedback_value (course_id, item, completed, tmp_completed, value)
                SELECT 0, {$itemid}, c.id, 0, (1 + (c.random_response * {$itemid}) % 5)::text
                  FROM {$p}feedback_completed c WHERE c.feedback = {$feedbackid}");
        }
    }
    $say('Feedback');
}

if ($run('completions')) {
    // Course completions (30%) with enrolment times, and renewal periods for a fifth of the courses.
    $DB->execute("INSERT INTO {$p}course_completions (userid, course, timeenrolled, timestarted, timecompleted, reaggregate)
        SELECT l.userid, l.courseid, t - (1 + (l.rn * 11) % 60) * 86400, t - (1 + (l.rn * 11) % 60) * 86400, t, 0
          FROM (SELECT courseid, userid, rn, {$now} - ((rn * 3571) % 31536000) AS t FROM tmp_lcc_learners WHERE rn % 10 < 3) l
         WHERE NOT EXISTS (SELECT 1 FROM {$p}course_completions cc WHERE cc.userid = l.userid AND cc.course = l.courseid)");
    $renewals = [];
    foreach (array_slice(array_keys($courses), 0, (int) ceil(count($courses) / 5)) as $courseid) {
        $renewals[$courseid] = 12;
    }
    \local_chronifycompliance\local\renewals::set($renewals);
    $say('Completions');
}

if ($run('badges')) {
    // Badges: one per course and ten site badges, earned by a share of learners.
    $badgegen = $gen->get_plugin_generator('core_badges');
    $badges = [];
    for ($i = 1; $i <= 10; $i++) {
        $badges[] = [$badgegen->create_badge(['name' => 'Site badge ' . $i, 'type' => 1, 'status' => 1])->id, 0];
    }
    foreach ($courses as $course) {
        $badges[] = [$badgegen->create_badge(['name' => 'Course badge', 'type' => 2, 'status' => 1, 'courseid' => $course->id])->id,
            $course->id];
    }
    foreach ($badges as [$badgeid, $courseid]) {
        $DB->execute("INSERT INTO {$p}badge_criteria (badgeid, criteriatype, method) VALUES ({$badgeid}, 2, 1)");
        $from = $courseid ? "tmp_lcc_learners WHERE courseid = {$courseid} AND rn % 3 = 0"
            : "(SELECT DISTINCT userid, userid AS rn FROM tmp_lcc_learners) u WHERE (userid + {$badgeid}) % 20 = 0";
        $DB->execute("INSERT INTO {$p}badge_issued (badgeid, userid, uniquehash, dateissued, visible, issuernotified)
            SELECT {$badgeid}, userid, md5({$badgeid} || '-' || userid), {$now} - ((rn * 4013) % 7776000), 1, 0 FROM {$from}");
    }
    $say('Badges');
}

if ($run('competencies')) {
    // Competencies: three frameworks of ten, a template each, plans for learners and ratings.
    $scale = $gen->create_scale(['scale' => 'Not yet,Nearly,Competent,Expert']);
    $config = json_encode([['scaleid' => $scale->id], ['id' => 1, 'scaledefault' => 1, 'proficient' => 0],
        ['id' => 3, 'scaledefault' => 0, 'proficient' => 1], ['id' => 4, 'scaledefault' => 0, 'proficient' => 1]]);
    foreach (['Care', 'Leadership', 'Digital'] as $f => $name) {
        $framework = new \core_competency\competency_framework(0, (object) ['shortname' => $name . ' large',
            'idnumber' => 'large-' . $name, 'scaleid' => $scale->id, 'scaleconfiguration' => $config,
            'contextid' => context_system::instance()->id, 'visible' => 1, 'description' => '', 'descriptionformat' => 1]);
        $framework->create();
        $template = new \core_competency\template(0, (object) ['shortname' => $name . ' plan',
            'contextid' => context_system::instance()->id, 'visible' => 1, 'description' => '', 'descriptionformat' => 1]);
        $template->create();
        for ($c = 1; $c <= 10; $c++) {
            $competency = new \core_competency\competency(0, (object) ['shortname' => $name . ' skill ' . $c,
                'idnumber' => 'large-' . $name . $c, 'competencyframeworkid' => $framework->get('id'), 'description' => '',
                'descriptionformat' => 1]);
            $competency->create();
            $DB->insert_record('competency_templatecomp', ['templateid' => $template->get('id'),
                'competencyid' => $competency->get('id'), 'sortorder' => $c, 'timecreated' => $now, 'timemodified' => $now,
                'usermodified' => 2]);
        }
        $tid = $template->get('id');
        $DB->execute("INSERT INTO {$p}competency_plan (name, description, descriptionformat, userid, templateid,
            origtemplateid, status,
                duedate, reviewerid, timecreated, timemodified, usermodified)
            SELECT '{$name} plan', '', 1, userid, {$tid}, NULL, 1, 0, NULL, {$now}, {$now}, 2
              FROM (SELECT DISTINCT userid FROM tmp_lcc_learners) u WHERE (userid + {$f}) % 3 = 0");
        $DB->execute("INSERT INTO {$p}competency_usercomp (userid, competencyid, status, reviewerid, proficiency,
            grade, timecreated,
                timemodified, usermodified)
            SELECT p.userid, tc.competencyid, 0, NULL, CASE WHEN (p.userid + tc.competencyid) % 10 < 5 THEN 1 ELSE 0 END, 3,
                   {$now}, {$now}, 2
              FROM {$p}competency_plan p JOIN {$p}competency_templatecomp tc ON tc.templateid = p.templateid
             WHERE p.templateid = {$tid} AND (p.userid + tc.competencyid) % 10 < 7");
    }
    $say('Competencies');
}

if ($run('messages')) {
    // Messages: private conversations between learners and with the teacher, ten messages each, most read; one group each.
    $DB->execute("DROP TABLE IF EXISTS tmp_lcc_conv");
    $DB->execute("CREATE TABLE tmp_lcc_conv AS
        SELECT nextval('{$p}message_conversations_id_seq') AS id, a.userid AS one,
               CASE WHEN a.rn % 4 = 0 THEN t.userid ELSE b.userid END AS two
          FROM tmp_lcc_learners a
          JOIN tmp_lcc_learners b ON b.courseid = a.courseid AND b.rn = a.rn + 1
          JOIN tmp_lcc_learners t ON t.courseid = a.courseid AND t.rn = 1
         WHERE a.rn % 8 IN (0, 3) AND a.rn > 1");
    $DB->execute("INSERT INTO {$p}message_conversations (id, type, convhash, enabled, timecreated)
        SELECT id, 1, md5('lcc' || id), 1, {$now} FROM tmp_lcc_conv");
    $DB->execute("INSERT INTO {$p}message_conversation_members (conversationid, userid, timecreated)
        SELECT id, one, {$now} FROM tmp_lcc_conv UNION ALL SELECT id, two, {$now} FROM tmp_lcc_conv");
    $DB->execute("INSERT INTO {$p}messages (useridfrom, conversationid, subject, fullmessage, fullmessageformat, fullmessagehtml,
            smallmessage, timecreated)
        SELECT CASE WHEN n % 2 = 0 THEN one ELSE two END, id, '', 'x', 0, '', 'x', {$now} - ((id * 7 + n * 104723) % 31536000)
          FROM tmp_lcc_conv CROSS JOIN generate_series(1, 10) n");
    $DB->execute("INSERT INTO {$p}message_user_actions (userid, messageid, action, timecreated)
        SELECT CASE WHEN m.useridfrom = c.one THEN c.two ELSE c.one END, m.id, 1, m.timecreated + (1 + m.id % 200) * 3600
          FROM {$p}messages m JOIN tmp_lcc_conv c ON c.id = m.conversationid WHERE m.id % 10 <> 0");
    $DB->execute("DROP TABLE IF EXISTS tmp_lcc_conv");
    $say('Messages');
}

$DB->execute("DROP TABLE IF EXISTS tmp_lcc_learners");
$say('Done. Measure with measure-refresh.php --dataset=<id> and measure-performance.php.');
