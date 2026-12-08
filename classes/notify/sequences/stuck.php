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

use local_chronifycompliance\course\summary;
use local_chronifycompliance\data\dataset;

/**
 * Stuck: learners who stopped at an activity 7 days ago or more. Joins a week after they stopped; reminders at 7 and
 * 14 days, a note to the teacher at 21.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stuck extends sequence {
    /** @var int Learners who stopped longer ago are left to Inactive. */
    public const MAX_DAYS = 45;

    /**
     * Key.
     *
     * @return string
     */
    public function get_key(): string {
        return 'stuck';
    }

    /**
     * Steps.
     *
     * @return array[]
     */
    protected function default_steps(): array {
        return [[7, self::TO_LEARNER], [14, self::TO_LEARNER], [21, self::TO_TEACHER]];
    }

    /**
     * Stopped a week ago or more before the end, not complete.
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
        $rows = $DB->get_recordset_sql(
            "SELECT d.id, d.userid, d.courseid, d.lastseen, s.name, p.nextmins
               FROM {local_chronifycompliance_dropuser} d
               JOIN {local_chronifycompliance_progress} p ON p.pass = :ppass AND p.courseid = d.courseid
                    AND p.userid = d.userid AND p.timecompleted = 0
          LEFT JOIN {local_chronifycompliance_dropstep} s ON s.pass = d.pass AND s.courseid = d.courseid
                    AND s.position = d.furthest + 1
              WHERE d.pass = :pass AND d.courseid {$insql} AND d.lastseen < :before AND d.lastseen >= :after
                    AND d.furthest < d.steps",
            $params + ['pass' => dataset::get_complete_pass('dropoff'), 'ppass' => dataset::get_complete_pass('progress'),
                'before' => $now - summary::STUCK_DAYS * DAYSECS, 'after' => $now - self::MAX_DAYS * DAYSECS]
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row->userid . '-' . $row->courseid] = ['userid' => (int) $row->userid, 'courseid' => (int) $row->courseid,
                'anchor' => (int) $row->lastseen, 'facts' => ['activity' => format_string((string) $row->name),
                'left' => max(0, (int) $row->nextmins) * MINSECS]];
        }
        $rows->close();
        return membership::without_teachers($out);
    }
}
