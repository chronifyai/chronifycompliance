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
 * Course starts soon: 3 days before a course starts, to the learners enrolled in it. Once.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class startsoon extends learner_base {
    /** @var int Days before the start. */
    public const DAYS = 3;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'startsoon';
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
        return ['firstname', 'course', 'duedate', 'link'];
    }

    /**
     * Learners of courses starting within 3 days.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $courses = $DB->get_records_select(
            'course',
            'id <> :site AND visible = 1 AND startdate > :now AND startdate <= :soon',
            ['site' => SITEID, 'now' => $now, 'soon' => $now + self::DAYS * DAYSECS],
            '',
            'id, fullname, startdate'
        );
        $courses = array_filter($courses, fn($c) => self::covers($settings, (int) $c->id));
        if (!$courses) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($courses), SQL_PARAMS_NAMED);
        [$notteacher, $tparams] = self::not_teacher('p');
        $rows = $DB->get_recordset_sql(
            "SELECT p.id, p.courseid, p.userid FROM {local_chronifycompliance_progress} p
              WHERE p.pass = :pass AND p.courseid {$insql} AND {$notteacher}",
            $params + $tparams + ['pass' => dataset::get_complete_pass('progress')]
        );
        $items = [];
        foreach ($rows as $row) {
            $course = $courses[(int) $row->courseid];
            $items[] = new item(
                'st' . $course->id . ':' . $course->startdate,
                [(int) $row->userid],
                ['course' => format_string($course->fullname), 'duedate' => self::date((int) $course->startdate)],
                self::course_url((int) $course->id),
                1,
                (int) $course->id
            );
        }
        $rows->close();
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['duedate' => self::date(time() + 3 * DAYSECS)]);
    }
}
