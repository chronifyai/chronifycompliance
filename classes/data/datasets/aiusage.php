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

/**
 * AI usage: every action of the AI subsystem (Moodle 4.5 and later) with when, who, in which course, which action and
 * provider, whether it worked, its tokens and its error. Prompts and generated content are never read. A snapshot read
 * by action id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aiusage extends row_dataset {
    /** @var string AI actions. */
    public const TABLE = 'local_chronifycompliance_aiact';
    /** @var int Longest error text kept. */
    private const ERROR_LENGTH = 120;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'aiusage';
    }

    /**
     * Whether the AI subsystem is on this site.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('ai_action_register');
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [self::TABLE => ['user' => 'userid', 'others' => []]];
    }

    /**
     * Read actions after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        if (!self::is_installed()) {
            return [];
        }
        return array_values($DB->get_records_sql(
            "SELECT id AS rowkey, id, actionname, actionid, success, userid, contextid, provider, errorcode, errormessage,
                    timecreated
               FROM {ai_action_register} WHERE id > :after ORDER BY id",
            ['after' => $after],
            0,
            $limit
        ));
    }

    /**
     * Course of each context, 0 when the context is above any course.
     *
     * @param int[] $contextids
     * @return int[] Context id => course id.
     */
    private static function courses(array $contextids): array {
        global $DB;
        if (!$contextids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_values(array_unique($contextids)), SQL_PARAMS_NAMED);
        $like = $DB->sql_concat('cc.path', "'/%'");
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT c.id, MAX(cc.instanceid)
               FROM {context} c
               JOIN {context} cc ON cc.contextlevel = :level AND (c.path = cc.path OR c.path LIKE {$like})
              WHERE c.id {$insql}
           GROUP BY c.id",
            $params + ['level' => CONTEXT_COURSE]
        ));
    }

    /**
     * Tokens of the actions that record them.
     *
     * @param array $byaction Action name => action ids.
     * @return array "action-id" => tokens.
     */
    private static function tokens(array $byaction): array {
        global $DB;
        $dbman = $DB->get_manager();
        $out = [];
        foreach ($byaction as $action => $ids) {
            $table = 'ai_action_' . $action;
            if (
                !preg_match('/^[a-z_]+$/', $action) || !$dbman->table_exists($table)
                    || !isset($DB->get_columns($table)['prompttokens'])
            ) {
                continue;
            }
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $rows = $DB->get_records_select_menu(
                $table,
                "id {$insql}",
                $params,
                '',
                'id, COALESCE(prompttokens, 0) + COALESCE(completiontoken, 0)'
            );
            foreach ($rows as $id => $tokens) {
                $out[$action . '-' . $id] = (int) $tokens;
            }
        }
        return $out;
    }

    /**
     * Rows of a batch.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $courses = self::courses(array_map(fn($r) => (int) $r->contextid, $records));
        $byaction = [];
        foreach ($records as $r) {
            if ((int) $r->actionid > 0) {
                $byaction[(string) $r->actionname][] = (int) $r->actionid;
            }
        }
        $tokens = self::tokens($byaction);
        $rows = [];
        foreach ($records as $r) {
            $error = '';
            if (!(int) $r->success) {
                $error = trim((string) $r->errormessage) !== '' ? (string) $r->errormessage : (string) $r->errorcode;
                $error = \core_text::substr(trim(preg_replace('/\s+/', ' ', strip_tags($error))), 0, self::ERROR_LENGTH);
            }
            $rows[] = ['timecreated' => (int) $r->timecreated, 'courseid' => $courses[(int) $r->contextid] ?? 0,
                'userid' => (int) $r->userid, 'action' => \core_text::substr((string) $r->actionname, 0, 40),
                'provider' => \core_text::substr((string) $r->provider, 0, 100), 'success' => (int) (bool) $r->success,
                'tokens' => $tokens[$r->actionname . '-' . $r->actionid] ?? 0, 'error' => $error];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Actions, accounts that accepted the AI policy, and all accounts, today.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $policy = self::is_installed() && $DB->get_manager()->table_exists('ai_policy_register')
            ? (int) $DB->count_records_sql(
                "SELECT COUNT(DISTINCT p.userid) FROM {ai_policy_register} p
                   JOIN {user} u ON u.id = p.userid AND u.deleted = 0"
            ) : 0;
        return [
            'actions' => $DB->count_records(self::TABLE, ['pass' => $this->pass]),
            'policy' => $policy,
            'accounts' => $DB->count_records_select('user', 'deleted = 0 AND id <> :guest', ['guest' => (int) guest_user()->id]),
        ];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return self::is_installed() ? (int) $DB->get_field_sql('SELECT MAX(id) FROM {ai_action_register}') : 0;
    }
}
