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

use local_chronifycompliance\course\summary;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\notify\item;

/**
 * Stuck: to a learner who stopped at an activity a week ago or more without finishing the course, where they
 * stopped. Once per activity.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stuck extends learner_base {
    /** @var int Learners who stopped longer ago are left to Inactive. */
    public const MAX_DAYS = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'stuck';
    }

    /**
     * Daily.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'activity', 'link'];
    }

    /**
     * Learners who stopped 7 to 30 days ago.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $dpass = dataset::get_complete_pass('dropoff');
        [$notteacher, $tparams] = self::not_teacher('d');
        $rows = $DB->get_recordset_sql(
            "SELECT d.id, d.courseid, d.userid, d.furthest, s.name
               FROM {local_chronifycompliance_dropuser} d
               JOIN {local_chronifycompliance_progress} p ON p.pass = :ppass AND p.courseid = d.courseid
                    AND p.userid = d.userid AND p.timecompleted = 0
          LEFT JOIN {local_chronifycompliance_dropstep} s ON s.pass = d.pass AND s.courseid = d.courseid
                    AND s.position = d.furthest + 1
              WHERE d.pass = :pass AND d.lastseen < :before AND d.lastseen >= :after AND d.furthest < d.steps
                    AND {$notteacher}",
            ['pass' => $dpass, 'ppass' => dataset::get_complete_pass('progress'),
                'before' => $now - summary::STUCK_DAYS * DAYSECS, 'after' => $now - self::MAX_DAYS * DAYSECS] + $tparams
        );
        $courses = [];
        $found = [];
        foreach ($rows as $row) {
            if (self::covers($settings, (int) $row->courseid)) {
                $found[] = $row;
                $courses[] = (int) $row->courseid;
            }
        }
        $rows->close();
        $names = self::names($courses);
        $items = [];
        foreach ($found as $row) {
            $items[] = new item(
                's' . $row->courseid . ':' . $row->furthest,
                [(int) $row->userid],
                ['course' => $names[(int) $row->courseid] ?? '', 'activity' => format_string((string) $row->name)],
                self::course_url((int) $row->courseid),
                1,
                (int) $row->courseid
            );
        }
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['activity' => get_string('notify:exampleactivity', self::C)]);
    }
}
