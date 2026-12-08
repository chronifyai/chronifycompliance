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
use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\data\datasets\badges;
use local_chronifycompliance\data\datasets\feedback;
use local_chronifycompliance\data\datasets\forums;
use local_chronifycompliance\data\datasets\h5p;

/**
 * Engagement in one course: active learners week by week, forum posts and questions waiting for an answer, H5P,
 * feedback ratings and badges. Reads the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engagement {
    /** @var int Weeks of the active learners chart. */
    public const WEEKS = 13;
    /** @var int Days of forum posts counted. */
    public const POST_DAYS = 90;
    /** @var int Most unanswered questions listed. */
    public const MAX_UNANSWERED = 10;
    /** @var int Most feedback questions shown. */
    public const MAX_FEEDBACK = 5;

    /**
     * People active in the course each week, oldest first, the last week ending today. Teachers are left out.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array[] start (time the week starts) and count.
     */
    public static function weekly_active(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $tz = \core_date::get_server_timezone_object();
        $day = fn(int $time) => (int) (new \DateTime('@' . $time))->setTimezone($tz)->format('Ymd');
        $weeks = [];
        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            $start = $now - ($i + 1) * WEEKSECS + DAYSECS;
            $weeks[] = ['start' => $start, 'from' => $day($start), 'users' => []];
        }
        $teachers = $DB->get_fieldset_select(
            'local_chronifycompliance_gteacher',
            'teacherid',
            'pass = :pass AND courseid = :courseid',
            ['pass' => dataset::get_complete_pass('grading'), 'courseid' => $courseid]
        );
        $teachers = array_flip(array_map('intval', $teachers));
        $rows = $DB->get_recordset_select(
            activity::TABLE_ACTDAY,
            'courseid = :courseid AND day >= :from',
            ['courseid' => $courseid, 'from' => $weeks[0]['from']],
            '',
            'id, day, userid'
        );
        foreach ($rows as $row) {
            if (isset($teachers[(int) $row->userid])) {
                continue;
            }
            for ($w = self::WEEKS - 1; $w >= 0; $w--) {
                if ((int) $row->day >= $weeks[$w]['from']) {
                    $weeks[$w]['users'][(int) $row->userid] = true;
                    break;
                }
            }
        }
        $rows->close();
        return array_map(fn($w) => ['start' => $w['start'], 'count' => count($w['users'])], $weeks);
    }

    /**
     * How many weeks in a row the active learners went down (or up) to this week.
     *
     * @param int[] $counts Oldest first.
     * @return int Weeks down (negative for weeks up), 0 when flat.
     */
    public static function trend(array $counts): int {
        $counts = array_values($counts);
        $n = 0;
        for ($i = count($counts) - 1; $i > 0; $i--) {
            $diff = $counts[$i] <=> $counts[$i - 1];
            if ($diff === 0 || ($n && ($diff < 0) !== ($n > 0))) {
                break;
            }
            $n += $diff < 0 ? 1 : -1;
        }
        return $n;
    }

    /**
     * Counts: forum posts in 90 days and questions without an answer, H5P attempts, feedback responses with the
     * average rating, badges issued.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array posts, unanswered, h5p, responses, rating (null without ratings), badges.
     */
    public static function counts(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $fpass = dataset::get_complete_pass('forums');
        $posts = $DB->count_records_select(
            forums::TABLE,
            'pass = :pass AND courseid = :courseid AND created >= :from',
            ['pass' => $fpass, 'courseid' => $courseid, 'from' => $now - self::POST_DAYS * DAYSECS]
        );
        $unanswered = $DB->count_records_select(
            forums::TABLE,
            'pass = :pass AND courseid = :courseid AND isstart = 1 AND replytime = 0 AND created < :old',
            ['pass' => $fpass, 'courseid' => $courseid, 'old' => $now - forums::NO_REPLY]
        );
        $fbpass = dataset::get_complete_pass('feedback');
        $rating = $DB->get_field_sql(
            "SELECT AVG(rating) FROM {" . feedback::TABLE_RATING . "} WHERE pass = :pass AND courseid = :courseid",
            ['pass' => $fbpass, 'courseid' => $courseid]
        );
        return [
            'posts' => $posts,
            'unanswered' => $unanswered,
            'h5p' => $DB->count_records(h5p::TABLE, ['pass' => dataset::get_complete_pass('h5p'), 'courseid' => $courseid]),
            'responses' => $DB->count_records(feedback::TABLE, ['pass' => $fbpass, 'courseid' => $courseid]),
            'rating' => $rating === null || $rating === false ? null : round((float) $rating, 1),
            'badges' => $DB->count_records(badges::TABLE, ['pass' => dataset::get_complete_pass('badges'),
                'courseid' => $courseid]),
        ];
    }

    /**
     * Feedback questions with their ratings: very good (5), good (4), fair (3) and poor (1 or 2), most answered first.
     *
     * @param int $courseid
     * @return array[] question, counts (four numbers in that order) and answers.
     */
    public static function feedback(int $courseid): array {
        global $DB;
        // The query has no unique first column: read it as a list.
        $rows = $DB->get_recordset_sql(
            "SELECT question, rating, COUNT(1) AS n
               FROM {" . feedback::TABLE_RATING . "}
              WHERE pass = :pass AND courseid = :courseid
           GROUP BY question, rating",
            ['pass' => dataset::get_complete_pass('feedback'), 'courseid' => $courseid]
        );
        $questions = [];
        foreach ($rows as $row) {
            $q = (string) $row->question;
            $questions[$q] ??= ['question' => $q, 'counts' => [0, 0, 0, 0], 'answers' => 0];
            $slot = match ((int) $row->rating) {
                5 => 0,
                4 => 1,
                3 => 2,
                default => 3,
            };
            $questions[$q]['counts'][$slot] += (int) $row->n;
            $questions[$q]['answers'] += (int) $row->n;
        }
        $rows->close();
        $questions = array_values($questions);
        usort($questions, fn($a, $b) => [$b['answers'], $a['question']] <=> [$a['answers'], $b['question']]);
        return array_slice($questions, 0, self::MAX_FEEDBACK);
    }

    /**
     * Forum discussions started by someone with no reply from anyone else for three days, oldest first.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array list (discussionid, forum, userid, created) and total.
     */
    public static function unanswered(int $courseid, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $params = ['pass' => dataset::get_complete_pass('forums'), 'courseid' => $courseid,
            'old' => $now - forums::NO_REPLY];
        $where = 'p.pass = :pass AND p.courseid = :courseid AND p.isstart = 1 AND p.replytime = 0 AND p.created < :old';
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {" . forums::TABLE . "} p WHERE {$where}", $params);
        $rows = $DB->get_records_sql(
            "SELECT p.id, p.discussionid, p.userid, p.created, i.name AS forum, i.cmid
               FROM {" . forums::TABLE . "} p
          LEFT JOIN {" . forums::TABLE_ITEM . "} i ON i.pass = p.pass AND i.forumid = p.forumid
              WHERE {$where}
           ORDER BY p.created, p.id",
            $params,
            0,
            self::MAX_UNANSWERED
        );
        return ['list' => array_values($rows), 'total' => $total];
    }
}
