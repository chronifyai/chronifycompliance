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
 * Stuck learners: daily, to the teachers of a course where 3 or more learners stopped at the same activity a week
 * ago or more. Once per activity they stop at.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class stucklearners extends teacher_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'stucklearners';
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
        return ['firstname', 'course', 'count', 'activity', 'link'];
    }

    /**
     * The activity where most learners of each course stopped.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $dpass = dataset::get_complete_pass('dropoff');
        $rows = $DB->get_recordset_sql(
            "SELECT d.courseid, d.furthest, COUNT(1) AS n
               FROM {local_chronifycompliance_dropuser} d
               JOIN {local_chronifycompliance_progress} p ON p.pass = :ppass AND p.courseid = d.courseid
                    AND p.userid = d.userid AND p.timecompleted = 0
              WHERE d.pass = :pass AND d.lastseen < :before AND d.furthest < d.steps
           GROUP BY d.courseid, d.furthest
             HAVING COUNT(1) >= :min",
            ['pass' => $dpass, 'ppass' => dataset::get_complete_pass('progress'),
                'before' => $now - summary::STUCK_DAYS * DAYSECS, 'min' => summary::STUCK_LEARNERS]
        );
        $stuck = [];
        foreach ($rows as $row) {
            $c = (int) $row->courseid;
            if (self::covers($settings, $c) && (!isset($stuck[$c]) || (int) $row->n > $stuck[$c]['count'])) {
                $stuck[$c] = ['count' => (int) $row->n, 'position' => (int) $row->furthest + 1];
            }
        }
        $rows->close();
        $found = [];
        foreach ($stuck as $courseid => $s) {
            $step = $DB->get_record('local_chronifycompliance_dropstep', ['pass' => $dpass, 'courseid' => $courseid,
                'position' => $s['position']], 'id, name', IGNORE_MULTIPLE);
            $found[$courseid] = ['key' => 's' . $courseid . ':' . $s['position'],
                'a' => ['count' => $s['count'], 'activity' => $step ? format_string($step->name) : '']];
        }
        return self::to_teachers($settings, $found);
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['count' => 14, 'activity' => get_string('notify:exampleactivity', self::C)]);
    }

    /**
     * Learners stuck.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $count = array_sum(array_map(fn($i) => $i->a['count'], $this->find([], $now)));
        return ['value' => $count, 'display' => (string) $count];
    }
}
