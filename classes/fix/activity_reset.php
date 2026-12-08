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

namespace local_chronifycompliance\fix;

/**
 * Clears one person's completion of one activity, so they can take it again (for example after the activity changed
 * since their attempt). Grades and attempts stay. Called only by the fixer, inside its transaction; undo puts the
 * completion back while the person has not been marked again.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_reset {
    /** @var string Check id of the fix log entries (not a check). */
    public const CHECKID = 'suggestreset';
    /** @var string Fix type. */
    public const FIXTYPE = 'activityreset';

    /**
     * The completion a reset would remove, null when there is none.
     *
     * @param int $cmid
     * @param int $userid
     * @return array|null
     */
    public static function state(int $cmid, int $userid): ?array {
        global $DB;
        $row = $DB->get_record('course_modules_completion', ['coursemoduleid' => $cmid, 'userid' => $userid]);
        return $row ? (array) $row : null;
    }

    /**
     * Clear it. The caller holds a transaction.
     *
     * @param int $courseid
     * @param array $before
     */
    public static function apply(int $courseid, array $before): void {
        global $DB;
        $DB->delete_records('course_modules_completion', ['id' => $before['id']]);
        self::purge($courseid, (int) $before['userid']);
    }

    /**
     * Put it back, unless the person was marked again since.
     *
     * @param array $before
     * @param int $courseid
     * @param int $since Time of the reset.
     * @return fix_result
     */
    public static function undo(array $before, int $courseid, int $since): fix_result {
        global $DB;
        if (!$before) {
            return new fix_result(false, [], get_string('suggest:undo:nothing', 'local_chronifycompliance'));
        }
        $now = $DB->get_record('course_modules_completion', ['coursemoduleid' => $before['coursemoduleid'],
            'userid' => $before['userid']]);
        if ($now && (int) $now->timemodified >= $since) {
            return new fix_result(false, [], get_string('suggest:undo:started', 'local_chronifycompliance'));
        }
        if ($now) {
            $DB->delete_records('course_modules_completion', ['id' => $now->id]);
        }
        unset($before['id']);
        $DB->insert_record('course_modules_completion', (object) $before);
        self::purge($courseid, (int) $before['userid']);
        return new fix_result(true);
    }

    /**
     * Forget Moodle's cached completion of the person in the course.
     *
     * @param int $courseid
     * @param int $userid
     */
    private static function purge(int $courseid, int $userid): void {
        \cache::make('core', 'completion')->delete($userid . '_' . $courseid);
        \cache::make('core', 'coursecompletion')->delete($userid . '_' . $courseid);
    }
}
