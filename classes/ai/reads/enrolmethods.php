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
 * Prepared read: the enrolment methods of a course, with their state and how many people each enrols.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrolmethods extends read {
    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return 'enrolmethods';
    }

    /**
     * For the model.
     *
     * @return string
     */
    public function description(): string {
        return 'enrolmethods: the enrolment methods of a course (method, on or off, role given, people enrolled, start ' .
            'and end of enrolment). Needs course.';
    }

    /**
     * Card title.
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    public function title(array $args, context $context): string {
        return get_string('ai:read:enrolmethods:title', self::C, self::course($args, $context));
    }

    /**
     * Query.
     *
     * @param array $args
     * @param context $context
     * @return array
     */
    protected function sql(array $args, context $context): array {
        $from = 'FROM {enrol} e WHERE e.courseid = :courseid';
        return ["SELECT e.id, e.enrol, e.status, e.roleid, e.enrolstartdate, e.enrolenddate,
                        (SELECT COUNT(1) FROM {user_enrolments} ue WHERE ue.enrolid = e.id) AS people
                 {$from} ORDER BY e.sortorder", "SELECT COUNT(1) {$from}", ['courseid' => (int) $args['course']]];
    }

    /**
     * Row.
     *
     * @param \stdClass $r
     * @param context $context
     * @return array
     */
    protected function row(\stdClass $r, context $context): array {
        static $roles = null;
        $roles ??= role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL, true);
        return ['method' => get_string('pluginname', 'enrol_' . $r->enrol), 'on' => (int) $r->status === ENROL_INSTANCE_ENABLED,
            'role' => $roles[(int) $r->roleid] ?? '', 'people' => (int) $r->people,
            'enrolment_starts' => self::day((int) $r->enrolstartdate), 'enrolment_ends' => self::day((int) $r->enrolenddate)];
    }
}
