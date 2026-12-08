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
 * Inactive: to a learner who has not opened a course they are taking for 14 days (or never, 14 days after
 * enrolling). Once, until they come back.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class inactive extends learner_base {
    /** @var int Days away. */
    public const DAYS = 14;
    /** @var int Learners away longer than this are not told. */
    public const MAX_DAYS = 60;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'inactive';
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
        return ['firstname', 'course', 'progress', 'link'];
    }

    /**
     * Enrolments not opened for 14 to 60 days.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $before = $now - self::DAYS * DAYSECS;
        $after = $now - self::MAX_DAYS * DAYSECS;
        [$notteacher, $tparams] = self::not_teacher('{local_chronifycompliance_progress}');
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_progress',
            "pass = :pass AND timecompleted = 0 AND ((lastaccess > 0 AND lastaccess < :b1 AND lastaccess >= :a1)
                OR (lastaccess = 0 AND timeenrolled < :b2 AND timeenrolled >= :a2)) AND {$notteacher}",
            ['pass' => dataset::get_complete_pass('progress'), 'b1' => $before, 'a1' => $after, 'b2' => $before,
                'a2' => $after] + $tparams,
            '',
            'id, userid, courseid, progress'
        );
        $found = [];
        $courses = [];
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
            $items[] = new item('i' . $row->courseid, [(int) $row->userid], ['course' => $names[(int) $row->courseid] ?? '',
                'progress' => (int) $row->progress], self::course_url((int) $row->courseid), 1, (int) $row->courseid);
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
        return self::example($user, ['progress' => 20]);
    }
}
