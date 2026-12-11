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
 * Prepared read: the log of a course in a date range, each event with who and when.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courselog extends read {
    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return 'courselog';
    }

    /**
     * Needs from.
     *
     * @return bool
     */
    public function needs_dates(): bool {
        return true;
    }

    /**
     * For the model.
     *
     * @return string
     */
    public function description(): string {
        return 'courselog: log entries of a course in a date range (time, person, what happened, where), newest first, ' .
            'optionally one person. Needs course and from; keep the range short.';
    }

    /**
     * Card title.
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    public function title(array $args, context $context): string {
        return get_string('ai:read:courselog:title', self::C, (object) ['course' => self::course($args, $context),
            'from' => userdate((int) $args['from'], get_string('strftimedate', 'langconfig')),
            'to' => userdate((int) $args['to'], get_string('strftimedate', 'langconfig'))]);
    }

    /**
     * Query.
     *
     * @param array $args
     * @param context $context
     * @return array
     */
    protected function sql(array $args, context $context): array {
        // Anonymous events are left out; with them out, the log's course, anonymous and time index answers the range.
        $where = 'l.courseid = :courseid AND l.anonymous = 0 AND l.timecreated >= :from AND l.timecreated <= :to
                  AND l.userid > 0';
        $params = ['courseid' => (int) $args['course'], 'from' => $args['from'], 'to' => $args['to']];
        if (!empty($args['person'])) {
            $where .= ' AND l.userid = :userid';
            $params['userid'] = (int) $args['person'];
        }
        $from = "FROM {logstore_standard_log} l WHERE {$where}";
        return ["SELECT l.id, l.userid, l.eventname, l.component, l.contextinstanceid, l.contextlevel, l.timecreated
                 {$from} ORDER BY l.timecreated DESC, l.id DESC", "SELECT COUNT(1) {$from}", $params];
    }

    /**
     * Row.
     *
     * @param \stdClass $r
     * @param context $context
     * @return array
     */
    protected function row(\stdClass $r, context $context): array {
        $event = substr(strrchr((string) $r->eventname, '\\') ?: (string) $r->eventname, 1);
        return ['time' => date('Y-m-d H:i', (int) $r->timecreated), 'person' => $context->name((object) ['id' => $r->userid]),
            'what' => str_replace('_', ' ', $event), 'where' => (string) $r->component];
    }
}
