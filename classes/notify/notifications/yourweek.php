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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\notify\item;

/**
 * Your week: on Monday morning, to each learner with courses in progress, up to three of them with the next step,
 * about how long it takes and the due date, soonest due first. Off by default; the courses it covers can be chosen.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class yourweek extends learner_base {
    /** @var int Courses listed. */
    public const SHOWN = 3;
    /** @var int A course counts when the learner was there in the last this many days, or it is due within them. */
    public const DAYS = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'yourweek';
    }

    /**
     * Weekly.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::WEEKLY;
    }

    /**
     * Monday at 8:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 8, 'weekday' => 1] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'count', 'courses', 'link'];
    }

    /**
     * One item per learner with courses in progress.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $week = 'w' . date('oW', $now);
        $items = [];
        foreach (self::weeks($settings, $now) as $userid => $courses) {
            $items[] = self::to_item($week, $userid, $courses);
        }
        return $items;
    }

    /**
     * Each learner's courses in progress, soonest due first.
     *
     * @param array $settings
     * @param int $now
     * @param int $userid One learner only, 0 for all.
     * @return array userid => [[courseid, name, next, minutes, due, progress]]
     */
    public static function weeks(array $settings, int $now, int $userid = 0): array {
        global $DB;
        [$notteacher, $tparams] = self::not_teacher('p');
        $params = ['pass' => dataset::get_complete_pass('progress'), 'opass' => dataset::get_complete_pass('overdue'),
            'since' => $now - self::DAYS * DAYSECS, 'until' => $now + self::DAYS * DAYSECS] + $tparams;
        $one = '';
        if ($userid) {
            $one = 'AND p.userid = :userid';
            $params['userid'] = $userid;
        }
        $rows = $DB->get_recordset_sql(
            "SELECT p.id, p.userid, p.courseid, p.progress, p.nextcmid, p.nextmins, MIN(o.due) AS due
               FROM {local_chronifycompliance_progress} p
          LEFT JOIN {local_chronifycompliance_odue} o ON o.pass = :opass AND o.courseid = p.courseid AND o.userid = p.userid
                    AND o.timecompleted = 0
              WHERE p.pass = :pass AND p.timecompleted = 0 {$one} AND {$notteacher}
           GROUP BY p.id, p.userid, p.courseid, p.progress, p.nextcmid, p.nextmins, p.lastaccess
             HAVING p.lastaccess >= :since OR MIN(o.due) <= :until",
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            if (self::covers($settings, (int) $row->courseid)) {
                $out[(int) $row->userid][] = $row;
            }
        }
        $rows->close();
        $courseids = [];
        foreach ($out as $list) {
            foreach ($list as $row) {
                $courseids[] = (int) $row->courseid;
            }
        }
        $names = self::names($courseids);
        foreach ($out as $uid => $list) {
            usort($list, fn($a, $b) => [(int) $a->due ?: PHP_INT_MAX, (int) $b->progress]
                <=> [(int) $b->due ?: PHP_INT_MAX, (int) $a->progress]);
            $out[$uid] = array_map(fn($r) => ['courseid' => (int) $r->courseid, 'name' => $names[(int) $r->courseid] ?? '',
                'nextcmid' => (int) $r->nextcmid, 'minutes' => (int) $r->nextmins, 'due' => (int) $r->due,
                'progress' => (int) $r->progress], $list);
        }
        return $out;
    }

    /** @var array Activity names by course module, kept for the run. */
    private static array $cmnames = [];

    /**
     * An activity's name, from the course's modinfo once per course.
     *
     * @param int $courseid
     * @param int $cmid
     * @return string
     */
    private static function cm_name(int $courseid, int $cmid): string {
        if (!$cmid) {
            return '';
        }
        if (!isset(self::$cmnames[$courseid])) {
            self::$cmnames[$courseid] = [];
            foreach (get_fast_modinfo($courseid, -1)->cms as $id => $cm) {
                self::$cmnames[$courseid][$id] = format_string($cm->name);
            }
        }
        return self::$cmnames[$courseid][$cmid] ?? '';
    }

    /**
     * The item for one learner.
     *
     * @param string $key
     * @param int $userid
     * @param array $courses
     * @return item
     */
    private static function to_item(string $key, int $userid, array $courses): item {
        $lines = [];
        foreach (array_slice($courses, 0, self::SHOWN) as $c) {
            $a = (object) ['course' => $c['name'], 'next' => self::cm_name($c['courseid'], $c['nextcmid']),
                'minutes' => $c['minutes'], 'due' => $c['due'] ? userdate($c['due'], get_string('strftimedateshort', 'langconfig'))
                : '', 'progress' => $c['progress']];
            $line = get_string('notify:yourweek:line', self::C, $a);
            if ($a->next !== '') {
                $line .= ' ' . get_string($a->minutes > 0 ? 'notify:yourweek:nextmins' : 'notify:yourweek:next', self::C, $a);
            }
            if ($a->due !== '') {
                $line .= ' ' . get_string('notify:yourweek:due', self::C, $a);
            }
            $lines[] = '- ' . $line;
        }
        if (count($courses) > self::SHOWN) {
            $lines[] = get_string('notify:yourweek:more', self::C, count($courses) - self::SHOWN);
        }
        return new item(
            $key,
            [$userid],
            ['count' => count($courses), 'courses' => implode("\n", $lines)],
            new \moodle_url('/my/courses.php'),
            1,
            count($courses) === 1 ? $courses[0]['courseid'] : 0
        );
    }

    /**
     * The person's own week when they have one, else an example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        $weeks = self::weeks([], time(), (int) $user->id);
        if (!empty($weeks[(int) $user->id])) {
            return self::to_item('sample', (int) $user->id, $weeks[(int) $user->id]);
        }
        return new item('sample', [(int) $user->id], ['count' => 2, 'courses' => get_string(
            'notify:yourweek:examplecourses',
            self::C
        )], new \moodle_url('/my/courses.php'));
    }
}
