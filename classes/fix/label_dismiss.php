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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;

/**
 * Dismissed labels: a learner's risk label in a course, or a content finding, set aside by someone who knows why.
 *
 * A dismissal is a fix log entry, so it shows in the fix history and can be undone. It holds until a new reason
 * appears (the progress refresh ends it then) and is kept 12 months after it ends.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class label_dismiss {
    /** @var string Action name in the fix log, in place of a check id. */
    public const CHECKID = 'labeldismiss';
    /** @var string Fix type in the fix log. */
    public const FIXTYPE = 'dismiss';
    /** @var string Table of dismissals. */
    public const TABLE = 'local_chronifycompliance_dismiss';
    /** @var string A learner's risk label in a course. */
    public const KIND_RISK = 'risk';
    /** @var string A content finding on an activity. */
    public const KIND_CONTENT = 'content';
    /** @var int Days an ended dismissal is kept. */
    public const KEEP_DAYS = 365;

    /**
     * Record a dismissal and mark the learner's current progress row, inside the fixer's transaction.
     *
     * @param string $kind KIND_RISK or KIND_CONTENT.
     * @param int $courseid
     * @param int $userid The learner, 0 for a content finding.
     * @param int $itemid Course module of a content finding, 0 for a risk label.
     * @param string[] $reasons The reasons shown when it was dismissed.
     * @param string $note
     * @param int $byuserid
     * @param int $fixlogid
     * @param int $now
     * @return int Dismissal id.
     */
    public static function apply(
        string $kind,
        int $courseid,
        int $userid,
        int $itemid,
        array $reasons,
        string $note,
        int $byuserid,
        int $fixlogid,
        int $now
    ): int {
        global $DB;
        $DB->set_field_select(
            self::TABLE,
            'timeended',
            $now,
            'kind = :kind AND courseid = :courseid AND userid = :userid AND itemid = :itemid AND timeended = 0',
            ['kind' => $kind, 'courseid' => $courseid, 'userid' => $userid, 'itemid' => $itemid]
        );
        $id = (int) $DB->insert_record(self::TABLE, (object) [
            'kind' => $kind,
            'courseid' => $courseid,
            'userid' => $userid,
            'itemid' => $itemid,
            'reasons' => $reasons ? \core_text::substr(implode(',', $reasons), 0, 60) : null,
            'note' => trim($note) === '' ? null : trim($note),
            'byuserid' => $byuserid,
            'fixlogid' => $fixlogid,
            'timecreated' => $now,
            'timeended' => 0,
        ]);
        if ($kind === self::KIND_RISK) {
            self::mark_progress($courseid, $userid, 1);
        }
        return $id;
    }

    /**
     * Undo a dismissal: it ends, and the learner's label shows again.
     *
     * @param array $after What apply() recorded in the fix log.
     * @param int $now
     * @return fix_result
     */
    public static function undo(array $after, int $now): fix_result {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => (int) ($after['dismissid'] ?? 0)]);
        if (!$record) {
            return new fix_result(false, [], get_string('dismiss:undo:gone', 'local_chronifycompliance'));
        }
        if (!(int) $record->timeended) {
            $DB->set_field(self::TABLE, 'timeended', $now, ['id' => $record->id]);
        }
        if ($record->kind === self::KIND_RISK) {
            self::mark_progress((int) $record->courseid, (int) $record->userid, 0);
        }
        return new fix_result(true);
    }

    /**
     * The dismissal holding now for a label, if any.
     *
     * @param string $kind
     * @param int $courseid
     * @param int $userid
     * @param int $itemid
     * @return \stdClass|null
     */
    public static function current(string $kind, int $courseid, int $userid, int $itemid = 0): ?\stdClass {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['kind' => $kind, 'courseid' => $courseid, 'userid' => $userid,
            'itemid' => $itemid, 'timeended' => 0], 'id DESC', '*', 0, 1);
        return $records ? reset($records) : null;
    }

    /**
     * Earlier dismissals of a label, newest first.
     *
     * @param string $kind
     * @param int $courseid
     * @param int $userid
     * @param int $itemid
     * @param int $limit
     * @return \stdClass[]
     */
    public static function history(string $kind, int $courseid, int $userid, int $itemid = 0, int $limit = 5): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['kind' => $kind, 'courseid' => $courseid, 'userid' => $userid,
            'itemid' => $itemid], 'id DESC', '*', 0, $limit));
    }

    /**
     * Forget dismissals that ended over KEEP_DAYS ago (cleanup task).
     *
     * @param int $now
     * @return int Rows deleted.
     */
    public static function cleanup(int $now): int {
        global $DB;
        $before = $now - self::KEEP_DAYS * DAYSECS;
        $count = $DB->count_records_select(self::TABLE, 'timeended > 0 AND timeended < :before', ['before' => $before]);
        if ($count) {
            $DB->delete_records_select(self::TABLE, 'timeended > 0 AND timeended < :before', ['before' => $before]);
        }
        return $count;
    }

    /**
     * Set the dismissed flag on the learner's row of the current progress pass.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $value
     */
    private static function mark_progress(int $courseid, int $userid, int $value): void {
        global $DB;
        $pass = dataset::get_complete_pass('progress');
        if ($pass) {
            $DB->set_field(progress::TABLE, 'dismissed', $value, ['pass' => $pass, 'courseid' => $courseid,
                'userid' => $userid]);
        }
    }
}
