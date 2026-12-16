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

namespace local_chronifycompliance\plan;

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\local\scope;

/**
 * My plan: tasks from Chronify's answers and fix plans, from problems, or added by hand. A task tied to problems
 * closes by itself when none of them is open any more (the nightly scan, Check again or Fix it for me).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tasks {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_aitask';
    /** @var string To do. */
    public const TODO = 'todo';
    /** @var string Doing. */
    public const DOING = 'doing';
    /** @var string Done. */
    public const DONE = 'done';
    /** @var string Dropped. */
    public const DROPPED = 'dropped';
    /** @var string[] Statuses, in order. */
    public const STATUSES = [self::TODO, self::DOING, self::DONE, self::DROPPED];
    /** @var string Closed by the person. */
    public const BY_PERSON = 'person';
    /** @var string Closed by the nightly scan. */
    public const BY_SCAN = 'scan';
    /** @var string Closed by Check again. */
    public const BY_CHECK = 'check';
    /** @var string Closed by Fix it for me. */
    public const BY_FIX = 'fix';
    /** @var string From an answer of Chronify. */
    public const FROM_ANSWER = 'answer';
    /** @var string From a fix plan of Chronify. */
    public const FROM_PLAN = 'plan';
    /** @var string From a problem. */
    public const FROM_FINDING = 'finding';
    /** @var string Added by hand. */
    public const FROM_MANUAL = 'manual';
    /** @var int Days a new task is due in. */
    public const DUE_DAYS = 7;
    /** @var int Days a task closed by itself stays on the Open tab. */
    public const RECENT_DAYS = 7;
    /** @var int Days closed tasks are kept. */
    public const KEEP_DAYS = 365;
    /** @var int Most problems kept with one task. */
    public const MAX_FINDINGS = 500;
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Add a task, unless the same one is already open for the owner.
     *
     * @param array $data title, userid (owner), courseid, personid, courses, source, sourceid, sourcename, findings,
     *     duedate.
     * @param int $by Who adds it.
     * @param int|null $now
     * @return array [task id, whether it is new]
     */
    public static function add(array $data, int $by, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $owner = (int) ($data['userid'] ?? $by);
        $title = \core_text::substr(trim(clean_param((string) ($data['title'] ?? ''), PARAM_TEXT)), 0, 255);
        if ($title === '') {
            throw new \moodle_exception('plan:notitle', self::C);
        }
        $source = in_array($data['source'] ?? '', [self::FROM_ANSWER, self::FROM_PLAN, self::FROM_FINDING], true)
            ? $data['source'] : self::FROM_MANUAL;
        $sourceid = (int) ($data['sourceid'] ?? 0);
        if ($source !== self::FROM_MANUAL) {
            $same = $DB->get_record_select(
                self::TABLE,
                'userid = :userid AND source = :source AND sourceid = :sourceid AND status IN (:todo, :doing)',
                ['userid' => $owner, 'source' => $source, 'sourceid' => $sourceid, 'todo' => self::TODO,
                    'doing' => self::DOING],
                'id',
                IGNORE_MULTIPLE
            );
            if ($same) {
                return [(int) $same->id, false];
            }
        }
        $findings = array_slice(
            array_values(array_unique(array_filter(array_map('intval', $data['findings'] ?? [])))),
            0,
            self::MAX_FINDINGS
        );
        $id = $DB->insert_record(self::TABLE, (object) [
            'userid' => $owner,
            'createdby' => $by,
            'title' => $title,
            'courseid' => (int) ($data['courseid'] ?? 0),
            'personid' => (int) ($data['personid'] ?? 0),
            'courses' => (int) ($data['courses'] ?? 0),
            'source' => $source,
            'sourceid' => $sourceid,
            'sourcename' => isset($data['sourcename']) ? \core_text::substr((string) $data['sourcename'], 0, 255) : null,
            'findings' => $findings ? implode(',', $findings) : null,
            'duedate' => (int) ($data['duedate'] ?? $now + self::DUE_DAYS * DAYSECS),
            'status' => self::TODO,
            'closedhow' => null,
            'timeclosed' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        return [(int) $id, true];
    }

    /**
     * A task from an answer of Chronify: its fix plan, or its report.
     *
     * @param int $messageid
     * @param int $userid Whose chat it is.
     * @return array For add().
     * @throws \moodle_exception When the message is not theirs or has neither.
     */
    public static function from_message(int $messageid, int $userid): array {
        global $DB;
        $m = $DB->get_record(\local_chronifycompliance\ai\chat::MSG, ['id' => $messageid, 'userid' => $userid,
            'role' => 'assistant']);
        $blocks = $m ? (array) json_decode((string) $m->blocks, true) : [];
        if (!empty($blocks['plan'])) {
            $p = $blocks['plan'];
            $ids = array_values(array_unique(array_filter(array_merge(
                array_map('intval', $p['fix'] ?? []),
                [(int) ($p['finding'] ?? 0)]
            ))));
            [$courseid, $courses] = self::where($ids);
            $check = !empty($p['check']) ? check_registry::get_check((string) $p['check']) : null;
            return ['title' => (string) $p['title'], 'source' => self::FROM_PLAN, 'sourceid' => (int) $m->id,
                'sourcename' => $check ? $check->get_name() : null, 'findings' => $ids, 'courseid' => $courseid,
                'courses' => $courses];
        }
        if (!empty($blocks['report'])) {
            return ['title' => (string) $blocks['report']['title'], 'source' => self::FROM_ANSWER, 'sourceid' => (int) $m->id];
        }
        if ($m && trim((string) $m->text) !== '') {
            return ['title' => \core_text::substr(strtok(str_replace('**', '', (string) $m->text), "\n"), 0, 200),
                'source' => self::FROM_ANSWER, 'sourceid' => (int) $m->id];
        }
        throw new \moodle_exception('plan:notfound', self::C);
    }

    /**
     * A task from a problem the person may see.
     *
     * @param int $findingid
     * @param scope $scope
     * @return array For add().
     * @throws \moodle_exception When it is not there or not theirs to see.
     */
    public static function from_finding(int $findingid, scope $scope): array {
        $f = finding_store::get($findingid, IGNORE_MISSING);
        $check = $f ? check_registry::get_check($f->checkid) : null;
        if (!$f || !$check || ($f->courseid === SITEID ? !$scope->site : !$scope->allows_course($f->courseid))) {
            throw new \moodle_exception('plan:notfound', self::C);
        }
        return ['title' => \core_text::substr(html_to_text($f->get_message(), 0, false), 0, 255),
            'source' => self::FROM_FINDING, 'sourceid' => (int) $f->id, 'sourcename' => $check->get_name(),
            'findings' => [(int) $f->id], 'courseid' => (int) $f->courseid, 'courses' => 0];
    }

    /**
     * The course of some problems: one course, the site, or how many courses.
     *
     * @param int[] $findingids
     * @return array [course id (0 for several or none), courses when several]
     */
    private static function where(array $findingids): array {
        global $DB;
        if (!$findingids) {
            return [0, 0];
        }
        [$insql, $params] = $DB->get_in_or_equal($findingids, SQL_PARAMS_NAMED);
        $courses = $DB->get_fieldset_select(finding_store::TABLE, 'DISTINCT courseid', "id {$insql}", $params);
        return count($courses) === 1 ? [(int) reset($courses), 0] : [0, count($courses)];
    }

    /**
     * Whether a person may change a task: its owner, who added it, or someone who sees the whole site.
     *
     * @param \stdClass $task
     * @param int $userid
     * @param scope $scope
     * @return bool
     */
    public static function can_edit(\stdClass $task, int $userid, scope $scope): bool {
        return (int) $task->userid === $userid || (int) $task->createdby === $userid || $scope->site;
    }

    /**
     * Change a task's status.
     *
     * @param int $id
     * @param string $status One of STATUSES.
     * @param int $userid
     * @param scope $scope
     * @param int|null $now
     */
    public static function set_status(int $id, string $status, int $userid, scope $scope, ?int $now = null): void {
        global $DB;
        $now ??= time();
        $task = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        if (!in_array($status, self::STATUSES, true) || !self::can_edit($task, $userid, $scope)) {
            throw new \moodle_exception('plan:notfound', self::C);
        }
        $closed = in_array($status, [self::DONE, self::DROPPED], true);
        $DB->update_record(self::TABLE, (object) ['id' => $id, 'status' => $status,
            'closedhow' => $closed ? self::BY_PERSON : null, 'timeclosed' => $closed ? $now : 0, 'timemodified' => $now]);
    }

    /**
     * Close the open tasks whose problems are all gone.
     *
     * @param string $by BY_SCAN, BY_CHECK or BY_FIX.
     * @param int|null $now
     * @return int Tasks closed.
     */
    public static function close_gone(string $by, ?int $now = null): int {
        global $DB;
        $now ??= time();
        $open = $DB->get_records_select(
            self::TABLE,
            'status IN (:todo, :doing) AND findings IS NOT NULL',
            ['todo' => self::TODO, 'doing' => self::DOING],
            '',
            'id, findings'
        );
        $closed = 0;
        foreach ($open as $task) {
            $ids = array_filter(array_map('intval', explode(',', (string) $task->findings)));
            if (!$ids) {
                continue;
            }
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $params['open'] = finding::STATUS_OPEN;
            if (!$DB->record_exists_select(finding_store::TABLE, "id {$insql} AND status = :open", $params)) {
                $DB->update_record(self::TABLE, (object) ['id' => $task->id, 'status' => self::DONE, 'closedhow' => $by,
                    'timeclosed' => $now, 'timemodified' => $now]);
                $closed++;
            }
        }
        return $closed;
    }

    /**
     * Tasks of a tab.
     *
     * @param string $tab open (mine, with those closed by themselves this week), done (mine) or team (others' within what
     *     the person sees).
     * @param int $userid
     * @param scope $scope
     * @param int|null $now
     * @return \stdClass[]
     */
    public static function list(string $tab, int $userid, scope $scope, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $params = ['userid' => $userid, 'todo' => self::TODO, 'doing' => self::DOING, 'done' => self::DONE,
            'dropped' => self::DROPPED];
        if ($tab === 'done') {
            $where = 'userid = :userid AND status IN (:done, :dropped)';
            $order = 'timeclosed DESC, id DESC';
        } else if ($tab === 'team') {
            [$where, $more] = self::team_sql($userid, $scope);
            $params += $more;
            $order = "CASE WHEN status IN (:todo2, :doing2) THEN 0 ELSE 1 END, duedate, id";
            $params += ['todo2' => self::TODO, 'doing2' => self::DOING];
            $where .= ' AND (status IN (:todo, :doing) OR timeclosed >= :recent)';
            $params['recent'] = $now - self::RECENT_DAYS * DAYSECS;
        } else {
            $where = 'userid = :userid AND (status IN (:todo, :doing) OR (status = :done AND closedhow <> :person
                      AND timeclosed >= :recent))';
            $params += ['person' => self::BY_PERSON, 'recent' => $now - self::RECENT_DAYS * DAYSECS];
            $order = "CASE WHEN status IN (:todo2, :doing2) THEN 0 ELSE 1 END, duedate, id";
            $params += ['todo2' => self::TODO, 'doing2' => self::DOING];
        }
        return array_values($DB->get_records_select(self::TABLE, $where, $params, $order, '*', 0, 500));
    }

    /**
     * Where clause of others' tasks a person sees: everyone's for the whole site, otherwise those they added and those
     * about their courses.
     *
     * @param int $userid
     * @param scope $scope
     * @return array [sql, params]
     */
    private static function team_sql(int $userid, scope $scope): array {
        global $DB;
        if ($scope->site) {
            return ['userid <> :me', ['me' => $userid]];
        }
        $ids = $scope->course_ids() ?? [];
        if (!$ids) {
            return ['userid <> :me AND createdby = :me2', ['me' => $userid, 'me2' => $userid]];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values($ids), SQL_PARAMS_NAMED, 'tc');
        return ["userid <> :me AND (createdby = :me2 OR courseid {$insql})", $params + ['me' => $userid, 'me2' => $userid]];
    }

    /**
     * Counts of the tabs.
     *
     * @param int $userid
     * @param scope $scope
     * @param int|null $now
     * @return array open, done, team, week (open and due within a week, or with no date)
     */
    public static function counts(int $userid, scope $scope, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $open = ['userid' => $userid, 'todo' => self::TODO, 'doing' => self::DOING];
        [$team, $params] = self::team_sql($userid, $scope);
        return [
            'open' => $DB->count_records_select(self::TABLE, 'userid = :userid AND status IN (:todo, :doing)', $open),
            'week' => $DB->count_records_select(
                self::TABLE,
                'userid = :userid AND status IN (:todo, :doing) AND duedate <= :week',
                $open + ['week' => $now + self::DUE_DAYS * DAYSECS]
            ),
            'done' => $DB->count_records_select(
                self::TABLE,
                'userid = :userid AND status IN (:done, :dropped)',
                ['userid' => $userid, 'done' => self::DONE, 'dropped' => self::DROPPED]
            ),
            'team' => $DB->count_records_select(
                self::TABLE,
                $team . ' AND status IN (:todo, :doing)',
                $params + ['todo' => self::TODO, 'doing' => self::DOING]
            ),
        ];
    }

    /**
     * Open tasks of a person, for the side menu.
     *
     * @param int $userid
     * @return int
     */
    public static function open_count(int $userid): int {
        global $DB;
        return $DB->count_records_select(
            self::TABLE,
            'userid = :userid AND status IN (:todo, :doing)',
            ['userid' => $userid, 'todo' => self::TODO, 'doing' => self::DOING]
        );
    }

    /**
     * Forget tasks closed long ago.
     *
     * @param int $now
     * @return int
     */
    public static function cleanup(int $now): int {
        global $DB;
        $where = 'status IN (:done, :dropped) AND timeclosed < :before';
        $params = ['done' => self::DONE, 'dropped' => self::DROPPED, 'before' => $now - self::KEEP_DAYS * DAYSECS];
        $n = $DB->count_records_select(self::TABLE, $where, $params);
        $DB->delete_records_select(self::TABLE, $where, $params);
        return $n;
    }
}
