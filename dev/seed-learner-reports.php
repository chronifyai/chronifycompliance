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
 * Development tool: add data to a test site for the Drop off points, Time to complete, Certifications and renewals,
 * Badges and Competencies reports. Run dev/seed-assessment.php first: it uses the courses and learners it creates.
 * Adds pages to each course with views in the standard log, course completions, renewal periods, badges and
 * competency frameworks with learning plans. Not part of the plugin release.
 *
 * Usage, from the Moodle directory:
 *   php local/chronifycompliance/dev/seed-learner-reports.php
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
require_once($CFG->dirroot . '/badges/tests/generator/lib.php');

\core\session\manager::set_user(get_admin());
$CFG->noemailever = true;
mt_srand(7);
$gen = new testing_data_generator();
$now = time();
$ago = fn(float $days) => (int) ($now - $days * DAYSECS);
$courses = $DB->get_records_select('course', "shortname LIKE 'assess_%'", null, 'id');
$learners = array_values($DB->get_records_select('user', "username LIKE 'assess_learner%'", null, 'id'));
if (!$courses || !$learners) {
    cli_error('Run dev/seed-assessment.php first.');
}
$seeded = $DB->record_exists('page', ['name' => 'Welcome video', 'course' => reset($courses)->id]);

// Course => [expected days, typical days to complete, renewal months].
$plan = ['Fire safety refresher' => [30, 2, 12], 'Code of Conduct 2026' => [30, 5, 12], 'New Starter Induction' => [30, 9, 0],
    'Excel for Analysts' => [60, 21, 0], 'Leadership Foundations' => [60, 41, 24], 'Statistics refresher' => [30, 12, 12]];
$steps = ['Welcome video', 'Module 1 reading', 'Module 1 quiz', 'Module 2 reading', 'Module 3 quiz', 'Module 4 case study',
    'Final assessment', 'Course feedback'];
$renewals = [];
foreach ($seeded ? [] : $courses as $course) {
    [$expected, $typical, $months] = $plan[$course->fullname] ?? [30, 10, 0];
    $DB->update_record('course', ['id' => $course->id, 'startdate' => $ago(200), 'enddate' => $ago(200) + $expected * DAYSECS,
        'enablecompletion' => 1]);
    if ($months) {
        $renewals[$course->id] = $months;
    }
    // Pages in course order, and their views: most learners stop at one step.
    $cms = [];
    foreach ($steps as $name) {
        $cms[] = $gen->create_module('page', ['course' => $course->id, 'name' => $name]);
    }
    $wall = mt_rand(3, 5);
    foreach ($learners as $learner) {
        $reach = count($steps);
        if (mt_rand(1, 100) <= 45) {
            $reach = mt_rand(1, 100) <= 70 ? $wall : mt_rand(1, count($steps) - 1);
        }
        $time = $ago(mt_rand(20, 80));
        foreach (array_slice($cms, 0, $reach) as $cm) {
            $context = context_module::instance($cm->cmid);
            $time += mt_rand(1, 36) * HOURSECS;
            $DB->insert_record('logstore_standard_log', ['eventname' => '\\mod_page\\event\\course_module_viewed',
                'component' => 'mod_page', 'action' => 'viewed', 'target' => 'course_module', 'objecttable' => 'page',
                'objectid' => $cm->id, 'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id,
                'contextlevel' => CONTEXT_MODULE, 'contextinstanceid' => $cm->cmid, 'userid' => $learner->id,
                'courseid' => $course->id, 'anonymous' => 0, 'timecreated' => min($now - 60, $time), 'origin' => 'web']);
        }
        // Completion for those who reached the end.
        if ($reach === count($steps)) {
            $enrolled = $ago(mt_rand(5, 420));
            $took = max(0.2, $typical * (0.4 + mt_rand(0, 140) / 100));
            $done = min($now - 60, $enrolled + (int) ($took * DAYSECS));
            $record = ['userid' => $learner->id, 'course' => $course->id, 'timeenrolled' => $enrolled, 'timestarted' => $enrolled,
                'timecompleted' => $done, 'reaggregate' => 0];
            if ($id = $DB->get_field('course_completions', 'id', ['userid' => $learner->id, 'course' => $course->id])) {
                $DB->update_record('course_completions', ['id' => $id] + $record);
            } else {
                $DB->insert_record('course_completions', $record);
            }
        }
    }
    mtrace("Pages, views and completions: {$course->fullname}");
}
if ($renewals) {
    \local_chronifycompliance\local\renewals::set($renewals);
}

// Badges: two site badges and one per course, one never earned.
$badgegen = $gen->get_plugin_generator('core_badges');
$badges = [];
$names = $DB->record_exists('badge', ['name' => 'Mentor']) ? [] : ['Compliance champion' => 1, 'First course done' => 1,
    'Mentor' => 1, 'Never earned yet' => 1];
foreach ($names as $name => $type) {
    $badges[$name] = $badgegen->create_badge(['name' => $name, 'type' => $type, 'status' => 1]);
}
foreach ($names ? $courses : [] as $course) {
    $badges[$course->fullname] = $badgegen->create_badge(['name' => $course->fullname, 'type' => 2, 'status' => 1,
        'courseid' => $course->id]);
}
$weights = ['Compliance champion' => 70, 'First course done' => 50, 'Mentor' => 5, 'Never earned yet' => 0];
foreach ($badges as $name => $badge) {
    $DB->insert_record('badge_criteria', ['badgeid' => $badge->id, 'criteriatype' => isset($weights[$name]) ? 2 : 4,
        'method' => 1]);
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > ($weights[$name] ?? 35)) {
            continue;
        }
        $DB->insert_record('badge_issued', ['badgeid' => $badge->id, 'userid' => $learner->id,
            'uniquehash' => sha1($badge->id . '-' . $learner->id), 'dateissued' => $ago(mt_rand(0, 8900) / 100), 'visible' => 1,
            'issuernotified' => 0]);
    }
}
mtrace('Badges');

// Competencies: three frameworks, a learning plan template each, plans and ratings.
$cgen = $gen->get_plugin_generator('core_competency');
// The generator's create_framework() only runs in unit tests: make the scale and framework here.
$scale = $gen->create_scale(['scale' => 'Not yet,Nearly,Competent,Expert']);
$scaleconfig = json_encode([['scaleid' => $scale->id], ['id' => 1, 'scaledefault' => 1, 'proficient' => 0],
    ['id' => 3, 'scaledefault' => 0, 'proficient' => 1], ['id' => 4, 'scaledefault' => 0, 'proficient' => 1]]);
$frameworks = ['Care certificate' => [['Report a safeguarding concern', 75], ['Handle food safely', 60], ['Record care notes', 70]],
    'Leadership' => [['Lead a difficult conversation', 25], ['Plan a team week', 55], ['Give useful feedback', 45]],
    'Digital skills' => [['Analyse data with formulas', 30], ['Keep passwords safe', 80], ['Share files securely', 65]]];
if ($DB->record_exists('competency_framework', ['shortname' => 'Leadership'])) {
    $frameworks = [];
}
foreach ($frameworks as $fname => $competencies) {
    $framework = new \core_competency\competency_framework(0, (object) ['shortname' => $fname,
        'idnumber' => 'seed-' . md5($fname), 'scaleid' => $scale->id, 'scaleconfiguration' => $scaleconfig,
        'contextid' => context_system::instance()->id, 'visible' => 1, 'description' => '', 'descriptionformat' => FORMAT_HTML]);
    $framework->create();
    $template = $cgen->create_template(['shortname' => $fname . ' plan']);
    $created = [];
    foreach ($competencies as [$cname, $proficient]) {
        $competency = $cgen->create_competency(['competencyframeworkid' => $framework->get('id'), 'shortname' => $cname,
            'idnumber' => 'seed-' . md5($cname)]);
        $cgen->create_template_competency(['templateid' => $template->get('id'), 'competencyid' => $competency->get('id')]);
        $created[] = [$competency, $proficient];
    }
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > 70) {
            continue;
        }
        $cgen->create_plan(['userid' => $learner->id, 'templateid' => $template->get('id'), 'status' => 1]);
        foreach ($created as [$competency, $proficient]) {
            $roll = mt_rand(1, 100);
            if ($roll <= $proficient) {
                $cgen->create_user_competency(['userid' => $learner->id, 'competencyid' => $competency->get('id'),
                    'proficiency' => 1, 'grade' => 3]);
            } else if ($roll <= $proficient + (100 - $proficient) / 2) {
                $cgen->create_user_competency(['userid' => $learner->id, 'competencyid' => $competency->get('id'),
                    'proficiency' => 0, 'grade' => 1]);
            }
        }
    }
}
mtrace('Competencies');
mtrace('Done. Refresh moduleviews, then dropoff, completiontime, certifications, badges and competencies.');
