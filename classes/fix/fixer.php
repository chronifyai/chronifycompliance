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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\finding_store;

/**
 * The only component that changes data outside the plugin tables.
 *
 * Every fix is previewed again just before it is applied (so a stale preview is never applied),
 * runs in a transaction and is written to the fix log so it can be undone.
 * Permission checks are the caller's job (UI, web services, CLI --confirm).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fixer {
    /**
     * Preview the fix of a finding.
     *
     * @param int $findingid
     * @param array $params User parameters.
     * @return fix_preview
     */
    public static function preview(int $findingid, array $params = []): fix_preview {
        self::load_libraries();
        [$finding, $check] = self::load_fixable($findingid);
        return $check->preview_fix($finding, $params);
    }

    /**
     * Apply the fix of a finding.
     *
     * @param int $findingid
     * @param array $params User parameters, the same as for the preview.
     * @param int $userid User applying the fix.
     * @return fix_result
     */
    public static function apply(int $findingid, array $params, int $userid): fix_result {
        global $DB;
        self::load_libraries();
        [$finding, $check] = self::load_fixable($findingid);
        if ($finding->status !== finding::STATUS_OPEN) {
            throw new \moodle_exception('error:findingnotopen', 'local_chronifycompliance');
        }

        $transaction = $DB->start_delegated_transaction();
        $preview = $check->preview_fix($finding, $params);
        $result = $check->apply_fix($finding, $preview, $userid);
        if ($result->success) {
            $after = $result->after ?: $preview->after;
            $result->fixlogid = fix_log::record($finding, $preview->fixtype, $preview->before, $after, $userid);
            finding_store::set_status($finding->id, finding::STATUS_FIXED);
        }
        $transaction->allow_commit();

        if ($result->success) {
            self::after_change($finding->courseid);
            \local_chronifycompliance\plan\tasks::close_gone(\local_chronifycompliance\plan\tasks::BY_FIX);
            self::log_event(
                \local_chronifycompliance\event\fix_applied::class,
                (int) $result->fixlogid,
                $finding->courseid,
                $finding->checkid,
                (int) $finding->id
            );
        }
        return $result;
    }

    /**
     * Undo a fix.
     *
     * @param int $fixlogid
     * @param int $userid User undoing the fix.
     * @return fix_result
     */
    public static function undo(int $fixlogid, int $userid): fix_result {
        global $DB;
        self::load_libraries();
        $log = fix_log::get($fixlogid);
        if ($log->undone) {
            throw new \moodle_exception('error:fixalreadyundone', 'local_chronifycompliance');
        }
        $actions = [completion_reset::CHECKID, label_dismiss::CHECKID, activity_reset::CHECKID];
        $check = in_array($log->checkid, $actions, true) ? null : check_registry::get_check($log->checkid);
        if (!$check && !in_array($log->checkid, $actions, true)) {
            throw new \moodle_exception('error:checknotfound', 'local_chronifycompliance', '', $log->checkid);
        }

        $transaction = $DB->start_delegated_transaction();
        $before = json_decode((string) $log->valuebefore, true) ?: [];
        $after = json_decode((string) $log->valueafter, true) ?: [];
        if ($check) {
            $result = $check->undo_fix($log->fixtype, $before, $after, $log);
        } else if ($log->checkid === label_dismiss::CHECKID) {
            $result = label_dismiss::undo($after, time());
        } else if ($log->checkid === activity_reset::CHECKID) {
            $result = activity_reset::undo($before, (int) $log->courseid, (int) ($after['reset'] ?? 0));
        } else {
            $result = completion_reset::undo($before, $fixlogid);
        }
        if ($result->success) {
            fix_log::mark_undone($fixlogid, $userid);
            $finding = $log->findingid ? finding_store::get((int) $log->findingid, IGNORE_MISSING) : null;
            if ($finding && $finding->status === finding::STATUS_FIXED) {
                finding_store::set_status($finding->id, finding::STATUS_OPEN);
            }
            $result->fixlogid = $fixlogid;
        }
        $transaction->allow_commit();

        if ($result->success) {
            self::after_change((int) $log->courseid);
            self::log_event(
                \local_chronifycompliance\event\fix_undone::class,
                $fixlogid,
                (int) $log->courseid,
                $log->checkid,
                (int) $log->findingid
            );
        }
        return $result;
    }

    /**
     * Open a course again for one person whose renewal is due: one transaction, one fix log entry, undo.
     * Course completion and the activity completions the course needs are cleared; the past completion is kept.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $how history::DUE (nightly task) or history::NOW (an administrator)
     * @param int $byuserid Who chose it, 0 for the nightly task.
     * @param int|null $now
     * @return int|null Fix log id, null when the person had no completion to reset.
     */
    public static function reset_completion(int $courseid, int $userid, string $how, int $byuserid, ?int $now = null): ?int {
        global $DB;
        self::load_libraries();
        $now = $now ?? time();
        $transaction = $DB->start_delegated_transaction();
        $before = completion_reset::state($courseid, $userid);
        if ($before === null) {
            $transaction->allow_commit();
            return null;
        }
        $fixlogid = fix_log::record_action(
            $courseid,
            completion_reset::CHECKID,
            completion_reset::FIXTYPE,
            $before,
            ['reset' => $now, 'how' => $how],
            $byuserid
        );
        completion_reset::apply($courseid, $before, $how, $byuserid, $fixlogid, $now);
        $transaction->allow_commit();
        self::log_event(\local_chronifycompliance\event\fix_applied::class, $fixlogid, $courseid, completion_reset::CHECKID, 0);
        return $fixlogid;
    }

    /**
     * Clear one person's completion of one activity so they can take it again: one transaction, one fix log entry, undo.
     * Grades and attempts stay.
     *
     * @param int $courseid
     * @param int $cmid
     * @param int $userid
     * @param int $byuserid
     * @param int|null $now
     * @return int|null Fix log id, null when there was nothing to clear.
     */
    public static function reset_activity(int $courseid, int $cmid, int $userid, int $byuserid, ?int $now = null): ?int {
        global $DB;
        $now = $now ?? time();
        $transaction = $DB->start_delegated_transaction();
        $before = activity_reset::state($cmid, $userid);
        if ($before === null) {
            $transaction->allow_commit();
            return null;
        }
        $fixlogid = fix_log::record_action(
            $courseid,
            activity_reset::CHECKID,
            activity_reset::FIXTYPE,
            $before,
            ['reset' => $now, 'cmid' => $cmid],
            $byuserid
        );
        activity_reset::apply($courseid, $before);
        $transaction->allow_commit();
        self::log_event(\local_chronifycompliance\event\fix_applied::class, $fixlogid, $courseid, activity_reset::CHECKID, 0);
        return $fixlogid;
    }

    /**
     * Dismiss a label: a learner's risk in a course, or a content finding. One transaction and one fix log entry,
     * so it shows in the fix history and can be undone. Nothing in Moodle changes; the label shows again when a new
     * reason appears.
     *
     * @param string $kind label_dismiss::KIND_RISK or label_dismiss::KIND_CONTENT.
     * @param int $courseid
     * @param int $userid The learner, 0 for a content finding.
     * @param int $itemid Course module of a content finding, 0 for a risk label.
     * @param string[] $reasons The reasons shown when it was dismissed.
     * @param string $note
     * @param int $byuserid
     * @param int|null $now
     * @return int Fix log id.
     */
    public static function dismiss_label(
        string $kind,
        int $courseid,
        int $userid,
        int $itemid,
        array $reasons,
        string $note,
        int $byuserid,
        ?int $now = null
    ): int {
        global $DB;
        $now = $now ?? time();
        $transaction = $DB->start_delegated_transaction();
        $before = ['kind' => $kind, 'userid' => $userid, 'itemid' => $itemid, 'reasons' => $reasons];
        $fixlogid = fix_log::record_action(
            $courseid,
            label_dismiss::CHECKID,
            label_dismiss::FIXTYPE,
            $before,
            [],
            $byuserid
        );
        $dismissid = label_dismiss::apply($kind, $courseid, $userid, $itemid, $reasons, $note, $byuserid, $fixlogid, $now);
        $DB->set_field(
            'local_chronifycompliance_fixlog',
            'valueafter',
            json_encode(['dismissid' => $dismissid]),
            ['id' => $fixlogid]
        );
        $transaction->allow_commit();
        self::log_event(\local_chronifycompliance\event\fix_applied::class, $fixlogid, $courseid, label_dismiss::CHECKID, 0);
        return $fixlogid;
    }

    /**
     * Load a finding and its check, and make sure it can be fixed.
     *
     * @param int $findingid
     * @return array [finding, base_check]
     */
    private static function load_fixable(int $findingid): array {
        $finding = finding_store::get($findingid);
        $check = check_registry::get_check($finding->checkid);
        if (!$check) {
            throw new \moodle_exception('error:checknotfound', 'local_chronifycompliance', '', $finding->checkid);
        }
        if (!$check->can_fix($finding)) {
            throw new \moodle_exception('error:notfixable', 'local_chronifycompliance');
        }
        return [$finding, $check];
    }

    /**
     * Write a fix event to Moodle's log.
     *
     * @param string $class Event class.
     * @param int $fixlogid
     * @param int $courseid
     * @param string $checkid
     * @param int $findingid
     */
    private static function log_event(string $class, int $fixlogid, int $courseid, string $checkid, int $findingid): void {
        $context = $courseid === (int) SITEID ? \context_system::instance() : \context_course::instance($courseid);
        $class::create(['context' => $context, 'objectid' => $fixlogid,
            'other' => ['checkid' => $checkid, 'findingid' => $findingid]])->trigger();
    }

    /**
     * Refresh caches after a course was changed.
     *
     * @param int $courseid
     */
    private static function after_change(int $courseid): void {
        if ($courseid !== (int) SITEID) {
            rebuild_course_cache($courseid, true);
        }
        finding_store::invalidate_summary($courseid);
    }

    /**
     * Load the core libraries fixes use (grades, completion criteria). Audits load them through
     * audit_context; fixes can run from web services and the CLI without an audit.
     */
    private static function load_libraries(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->libdir . '/completionlib.php');
    }
}
