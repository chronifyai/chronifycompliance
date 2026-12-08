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

namespace local_chronifycompliance\data\datasets;

use local_chronifycompliance\data\row_dataset;
use local_chronifycompliance\local\readiness as items;

/**
 * Course readiness: courses that start within the next 30 days, and running courses with learners, with their open
 * readiness items (local\readiness). A snapshot read course by course. No user ids.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readiness extends row_dataset {
    /** @var string Courses and their gaps. */
    public const TABLE = 'local_chronifycompliance_readycourse';
    /** @var string State: starts within the next 30 days. */
    public const SOON = 'soon';
    /** @var string State: started, not ended, with learners. */
    public const RUNNING = 'running';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'readiness';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [self::TABLE => ['user' => null, 'others' => []]];
    }

    /**
     * Courses in batches.
     *
     * @return int|null
     */
    public function get_max_batch(): ?int {
        return 200;
    }

    /**
     * Read courses that start soon or have started and not ended, after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $now = time();
        return array_values($DB->get_records_select(
            'course',
            'id > :after AND id <> :site AND startdate <= :soon AND (enddate = 0 OR enddate > :now)',
            ['after' => $after, 'site' => SITEID, 'soon' => $now + items::SOON_DAYS * DAYSECS, 'now' => $now],
            'id',
            'id AS rowkey, id, startdate, enddate, visible, enablecompletion',
            0,
            $limit
        ));
    }

    /**
     * Rows of a batch of courses.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $now = time();
        $rows = [];
        $courses = [];
        foreach ($records as $r) {
            $courses[(int) $r->id] = $r;
        }
        foreach (items::evaluate($records) as $courseid => $state) {
            $course = $courses[$courseid];
            $soon = items::starts_soon($course, $now);
            if (!$soon && !$state['learners']) {
                continue;
            }
            $gaps = array_keys($state['gaps']);
            $rows[] = ['courseid' => $courseid, 'startdate' => (int) $course->startdate,
                'state' => $soon ? self::SOON : self::RUNNING, 'teachers' => $state['teachers'], 'learners' => $state['learners'],
                'gaps' => count($gaps), 'items' => implode(',', $gaps)];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Courses starting soon, those not ready, and running courses not ready, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $p = ['pass' => $this->pass];
        return [
            'soon' => $DB->count_records(self::TABLE, $p + ['state' => self::SOON]),
            'notready' => $DB->count_records_select(
                self::TABLE,
                'pass = :pass AND state = :s AND gaps > 0',
                $p + ['s' => self::SOON]
            ),
            'runningnotready' => $DB->count_records_select(
                self::TABLE,
                'pass = :pass AND state = :s AND gaps > 0',
                $p + ['s' => self::RUNNING]
            ),
        ];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {course}');
    }
}
