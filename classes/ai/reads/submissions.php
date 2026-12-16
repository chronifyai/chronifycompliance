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

namespace local_chronifycompliance\ai\reads;

use local_chronifycompliance\ai\context;

/**
 * Prepared read: the latest assignment submissions in a course, with their status and whether they are graded.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submissions extends read {
    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return 'submissions';
    }

    /**
     * For the model.
     *
     * @return string
     */
    public function description(): string {
        return 'submissions: each person\'s latest submission to each assignment of a course (person, assignment, status, ' .
            'day changed, graded or not), optionally one person and a date range. Needs course.';
    }

    /**
     * Card title.
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    public function title(array $args, context $context): string {
        return get_string('ai:read:submissions:title', self::C, self::course($args, $context));
    }

    /**
     * Query.
     *
     * @param array $args
     * @param context $context
     * @return array
     */
    protected function sql(array $args, context $context): array {
        $where = 'a.course = :courseid AND s.latest = 1 AND s.timemodified >= :from AND s.timemodified <= :to';
        $params = ['courseid' => (int) $args['course'], 'from' => $args['from'], 'to' => $args['to']];
        if (!empty($args['person'])) {
            $where .= ' AND s.userid = :userid';
            $params['userid'] = (int) $args['person'];
        }
        $from = "FROM {assign_submission} s JOIN {assign} a ON a.id = s.assignment JOIN {user} u ON u.id = s.userid
                WHERE {$where}";
        return ["SELECT s.id, s.userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                        u.alternatename, a.name, s.status, s.timemodified,
                        (SELECT MAX(g.grade) FROM {assign_grades} g WHERE g.assignment = s.assignment
                            AND g.userid = s.userid AND g.attemptnumber = s.attemptnumber) AS grade
                 {$from} ORDER BY s.timemodified DESC, s.id DESC", "SELECT COUNT(1) {$from}", $params];
    }

    /**
     * Row.
     *
     * @param \stdClass $r
     * @param context $context
     * @return array
     */
    protected function row(\stdClass $r, context $context): array {
        return ['person' => $context->name($r), 'assignment' => format_string($r->name), 'status' => (string) $r->status,
            'changed' => self::day((int) $r->timemodified), 'graded' => $r->grade !== null && (float) $r->grade >= 0];
    }
}
