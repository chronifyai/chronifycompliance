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

namespace local_chronifycompliance\notify\sequences;

use local_chronifycompliance\data\dataset;

/**
 * Not started: learners enrolled who have not opened the course. Joins on enrolment; reminders 3 and 7 days after,
 * a note to the teacher at 14.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notstarted extends sequence {
    /** @var int Learners enrolled longer ago are left to Inactive. */
    public const MAX_DAYS = 60;

    /**
     * Key.
     *
     * @return string
     */
    public function get_key(): string {
        return 'notstarted';
    }

    /**
     * Steps.
     *
     * @return array[]
     */
    protected function default_steps(): array {
        return [[3, self::TO_LEARNER], [7, self::TO_LEARNER], [14, self::TO_TEACHER]];
    }

    /**
     * Enrolled, never opened, not complete.
     *
     * @param int[] $courseids
     * @param int $now
     * @return array
     */
    public function candidates(array $courseids, int $now): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_progress',
            "pass = :pass AND courseid {$insql} AND lastaccess = 0 AND timecompleted = 0 AND done = 0
                AND timeenrolled > :after AND timeenrolled <= :now",
            $params + ['pass' => dataset::get_complete_pass('progress'), 'after' => $now - self::MAX_DAYS * DAYSECS,
                'now' => $now],
            '',
            'id, userid, courseid, timeenrolled, nextcmid'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row->userid . '-' . $row->courseid] = ['userid' => (int) $row->userid, 'courseid' => (int) $row->courseid,
                'anchor' => (int) $row->timeenrolled, 'facts' => ['next' => membership::cm_name((int) $row->nextcmid)]];
        }
        $rows->close();
        return membership::without_teachers($out);
    }
}
