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
 * Development tool: add data to a test site for the Forums, H5P content, Feedback and surveys and Messages reports.
 * Run dev/seed-assessment.php first: it uses the courses, teachers and learners it creates. Adds a forum with
 * discussions and replies, an H5P activity with attempts, a feedback activity with rated answers and private and
 * group messages to each course. Not part of the plugin release.
 *
 * Usage, from the Moodle directory:
 *   php local/chronifycompliance/dev/seed-engagement.php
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

\core\session\manager::set_user(get_admin());
$CFG->noemailever = true;
mt_srand(11);
$gen = new testing_data_generator();
$forumgen = $gen->get_plugin_generator('mod_forum');
$now = time();
$ago = fn(float $days) => (int) ($now - $days * DAYSECS);
$courses = $DB->get_records_select('course', "shortname LIKE 'assess_%'", null, 'id');
$learners = array_values($DB->get_records_select('user', "username LIKE 'assess_learner%'", null, 'id'));
if (!$courses || !$learners) {
    cli_error('Run dev/seed-assessment.php first.');
}
if ($DB->record_exists('forum', ['name' => 'Questions for the tutor', 'course' => reset($courses)->id])) {
    cli_error('Already seeded.');
}

// H5P libraries the activities use.
$libraries = [];
foreach (['Interactive Video', 'Course Presentation', 'Branching Scenario', 'Question Set', 'Drag and Drop'] as $i => $title) {
    $libraries[] = $DB->insert_record('h5p_libraries', ['machinename' => 'H5P.Seed' . $i, 'title' => $title,
        'majorversion' => 1, 'minorversion' => 0, 'patchversion' => 0, 'runnable' => 1, 'fullscreen' => 0, 'embedtypes' => 'iframe',
        'enabled' => 1]);
}
$questions = ['The course met its goals', 'The content was clear', 'The length was right', 'I would recommend it'];
$presentation = 'r>>>>>1####Very poor|2####Poor|3####Fair|4####Good|5####Very good';
$i = 0;
foreach ($courses as $course) {
    $teacherid = (int) $DB->get_field_sql(
        "SELECT ra.userid FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid AND r.shortname = 'editingteacher'
           JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level AND ctx.instanceid = :course",
        ['level' => CONTEXT_COURSE, 'course' => $course->id],
        IGNORE_MULTIPLE
    );
    $speed = 2 + ($i % 4) * 8;

    // Forum: discussions by learners, most answered by the teacher after some hours.
    $forum = $gen->create_module('forum', ['course' => $course->id, 'name' => 'Questions for the tutor', 'type' => 'general']);
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > 40) {
            continue;
        }
        $created = $ago(mt_rand(0, 8900) / 100);
        $discussion = $forumgen->create_discussion(['course' => $course->id, 'forum' => $forum->id, 'userid' => $learner->id,
            'timemodified' => $created]);
        $DB->set_field('forum_posts', 'created', $created, ['discussion' => $discussion->id]);
        if (mt_rand(1, 100) <= 82 && $teacherid) {
            $reply = min($now - 60, $created + (int) ($speed * (0.3 + mt_rand(0, 150) / 100) * HOURSECS));
            $post = $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
                'userid' => $teacherid]);
            $DB->set_field('forum_posts', 'created', $reply, ['id' => $post->id]);
            for ($n = mt_rand(0, 3); $n > 0; $n--) {
                $more = $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $post->id,
                    'userid' => $learners[array_rand($learners)]->id]);
                $DB->set_field('forum_posts', 'created', min($now - 30, $reply + mt_rand(1, 48) * HOURSECS), ['id' => $more->id]);
            }
        }
    }

    // H5P: one activity with a content type, attempts finished more or less often.
    $h5p = $gen->create_module('h5pactivity', ['course' => $course->id, 'name' => 'Spot the hazard ' . ($i + 1)]);
    $file = $DB->get_record_select('files', "contextid = :ctx AND component = 'mod_h5pactivity' AND filearea = 'package'
        AND filename <> '.'", ['ctx' => context_module::instance($h5p->cmid)->id]);
    if ($file) {
        $DB->insert_record('h5p', ['jsoncontent' => '{}', 'mainlibraryid' => $libraries[$i % count($libraries)],
            'displayoptions' => 0, 'pathnamehash' => $file->pathnamehash, 'contenthash' => $file->contenthash,
            'timecreated' => $now, 'timemodified' => $now]);
    }
    $finish = 35 + ($i % 5) * 12;
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > 75) {
            continue;
        }
        $done = mt_rand(1, 100) <= $finish;
        $time = $ago(mt_rand(0, 8000) / 100);
        $DB->insert_record('h5pactivity_attempts', ['h5pactivityid' => $h5p->id, 'userid' => $learner->id, 'attempt' => 1,
            'timecreated' => $time, 'timemodified' => $time, 'rawscore' => $done ? mt_rand(5, 10) : 0, 'maxscore' => $done ? 10 : 0,
            'scaled' => $done ? 0.8 : 0, 'duration' => 300, 'completion' => $done ? 1 : 0, 'success' => $done ? 1 : 0]);
    }

    // Feedback: four shared rated questions; the length question scores lowest in long courses.
    $feedback = $gen->create_module('feedback', ['course' => $course->id, 'name' => 'End of course survey']);
    $items = [];
    foreach ($questions as $position => $question) {
        $items[$question] = $DB->insert_record('feedback_item', ['feedback' => $feedback->id, 'template' => 0, 'name' => $question,
            'label' => '', 'presentation' => $presentation, 'typ' => 'multichoicerated', 'hasvalue' => 1,
            'position' => $position + 1, 'required' => 0, 'dependitem' => 0, 'dependvalue' => '', 'options' => '']);
    }
    foreach ($learners as $learner) {
        if (mt_rand(1, 100) > 50) {
            continue;
        }
        $completed = $DB->insert_record('feedback_completed', ['feedback' => $feedback->id, 'userid' => $learner->id,
            'timemodified' => $ago(mt_rand(0, 8000) / 100), 'random_response' => 0, 'anonymous_response' => 1, 'courseid' => 0]);
        foreach ($items as $question => $itemid) {
            $base = $question === 'The length was right' ? 3 + ($i % 2) : 4;
            $DB->insert_record('feedback_value', ['course_id' => 0, 'item' => $itemid, 'completed' => $completed,
                'tmp_completed' => 0,
                'value' => (string) max(1, min(5, $base + mt_rand(-2, 1)))]);
        }
    }

    // Messages: learners write to each other and to the teacher; the teacher answers; one group conversation.
    $senders = array_slice($learners, ($i * 5) % count($learners), 12);
    foreach ($senders as $learner) {
        $to = mt_rand(1, 100) <= 40 && $teacherid ? $teacherid : (int) $learners[array_rand($learners)]->id;
        if ($to === (int) $learner->id) {
            continue;
        }
        $hash = sha1($learner->id . '-' . $to . '-' . $i);
        $conversation = $DB->insert_record('message_conversations', ['type' => 1, 'convhash' => $hash,
            'enabled' => 1, 'timecreated' => $now]);
        $DB->insert_record('message_conversation_members', ['conversationid' => $conversation, 'userid' => $learner->id,
            'timecreated' => $now]);
        $DB->insert_record('message_conversation_members', ['conversationid' => $conversation, 'userid' => $to,
            'timecreated' => $now]);
        for ($n = mt_rand(3, 25); $n > 0; $n--) {
            $fromme = mt_rand(0, 1) === 1;
            $time = $ago(mt_rand(0, 8900) / 100);
            $message = $DB->insert_record('messages', ['useridfrom' => $fromme ? $learner->id : $to,
                'conversationid' => $conversation,
                'subject' => '', 'fullmessage' => 'Seed', 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '',
                'smallmessage' => 'Seed', 'timecreated' => $time]);
            if (mt_rand(1, 100) <= 90) {
                $DB->insert_record('message_user_actions', ['userid' => $fromme ? $to : $learner->id, 'messageid' => $message,
                    'action' => 1, 'timecreated' => $time + mt_rand(1, 6) * HOURSECS]);
            }
        }
    }
    $group = $gen->create_group(['courseid' => $course->id, 'name' => 'Study group']);
    $conversation = $DB->insert_record('message_conversations', ['type' => 2, 'component' => 'core_group', 'itemtype' => 'groups',
        'itemid' => $group->id, 'contextid' => context_course::instance($course->id)->id, 'enabled' => 1, 'timecreated' => $now]);
    foreach (array_slice($senders, 0, 5) as $learner) {
        $DB->insert_record('message_conversation_members', ['conversationid' => $conversation, 'userid' => $learner->id,
            'timecreated' => $now]);
        for ($n = mt_rand(1, 6); $n > 0; $n--) {
            $DB->insert_record('messages', ['useridfrom' => $learner->id, 'conversationid' => $conversation, 'subject' => '',
                'fullmessage' => 'Seed', 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '', 'smallmessage' => 'Seed',
                'timecreated' => $ago(mt_rand(0, 8900) / 100)]);
        }
    }
    mtrace("Forum, H5P, feedback and messages: {$course->fullname}");
    $i++;
}
mtrace('Done. Refresh the forums, h5p, feedback and messages datasets to see the reports.');
