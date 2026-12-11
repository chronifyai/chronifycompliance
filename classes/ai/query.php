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

namespace local_chronifycompliance\ai;

/**
 * Queries Chronify writes (level 2 live reads): the checker that runs before the person sees a query, and the run after
 * they allow it once. A query must be one SELECT of learning records named in {table} notation, about one course the
 * person may see (:courseid, filled in by the plugin), with no writes, waits, files, comments or second statements.
 * Rows of people outside the person's scope are left out; at most MAX_ROWS rows and TIMEOUT seconds.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class query {
    /** @var string Capability to allow a query Chronify wrote. */
    public const CAPABILITY = 'local/chronifycompliance:useaiquery';
    /** @var int Most rows read. */
    public const MAX_ROWS = 1000;
    /** @var int Most seconds a query may run. */
    public const TIMEOUT = 10;
    /** @var int Longest query, in characters. */
    public const MAX_LENGTH = 4000;
    /** @var string[] Tables a query may read: learning records, never passwords, sessions, keys or configuration. */
    public const TABLES = ['course', 'course_categories', 'course_modules', 'modules', 'course_sections', 'course_completions',
        'course_modules_completion', 'course_completion_crit_compl', 'course_completion_criteria', 'enrol', 'user_enrolments',
        'role_assignments', 'role', 'context', 'user', 'groups', 'groups_members', 'groupings', 'grade_items', 'grade_grades',
        'quiz', 'quiz_attempts', 'quiz_grades', 'assign', 'assign_submission', 'assign_grades', 'forum', 'forum_discussions',
        'forum_posts', 'scorm', 'scorm_scoes', 'scorm_attempt', 'scorm_scoes_value', 'scorm_element', 'lesson', 'lesson_grades',
        'h5pactivity', 'h5pactivity_attempts', 'feedback', 'feedback_completed', 'badge', 'badge_issued', 'page', 'resource',
        'url', 'label', 'book', 'choice', 'choice_answers', 'glossary', 'glossary_entries', 'workshop', 'workshop_submissions',
        'logstore_standard_log'];
    /** @var string[] Named parameters the plugin fills in. */
    public const PARAMS = ['courseid', 'from', 'to', 'person'];
    /** @var string[] Words a query may not use: writes, waits, files, other databases and second statements. */
    public const FORBIDDEN = ['insert', 'update', 'delete', 'drop', 'alter', 'create', 'truncate', 'grant', 'revoke', 'replace',
        'merge', 'call', 'exec', 'execute', 'do', 'copy', 'into', 'outfile', 'dumpfile', 'load_file', 'lock', 'unlock', 'set',
        'reset', 'show', 'describe', 'explain', 'analyze', 'vacuum', 'handler', 'prepare', 'deallocate', 'listen', 'notify',
        'with', 'union', 'intersect', 'except', 'for', 'sleep', 'pg_sleep', 'pg_sleep_for', 'pg_sleep_until', 'benchmark',
        'waitfor', 'pg_read_file', 'pg_read_binary_file', 'pg_ls_dir', 'pg_stat_file', 'lo_import', 'lo_export', 'dblink',
        'pg_terminate_backend', 'pg_cancel_backend', 'current_setting', 'set_config', 'version', 'database', 'user', 'system_user',
        'session_user', 'current_user', 'information_schema', 'pg_catalog', 'pg_class', 'pg_tables', 'mysql', 'performance_schema',
        'sys', 'sqlite_master', 'get_lock', 'release_lock', 'master_pos_wait', 'sys_exec', 'sys_eval'];
    /** @var string[] Columns a query may not read: secrets and contact details. */
    public const COLUMNS = ['password', 'secret', 'token', 'salt', 'apikey', 'sesskey', 'email', 'phone1', 'phone2', 'address',
        'idnumber', 'lastip', 'skype', 'icq', 'aim', 'yahoo', 'msn', 'url', 'moodlenetprofile', 'imagealt', 'description',
        'calendartype', 'policyagreed', 'secret', 'auth', 'confirmed', 'mnethostid'];

    /**
     * Check a query before the person sees it.
     *
     * @param string $sql
     * @return array [ok (bool), reason (refused: what in words), tables read]
     */
    public static function check(string $sql): array {
        $sql = trim($sql);
        $refuse = fn(string $why) => [false, $why, []];
        if ($sql === '' || \core_text::strlen($sql) > self::MAX_LENGTH) {
            return $refuse('it is empty or too long');
        }
        if (preg_match('/--|\/\*|\*\/|#/', $sql)) {
            return $refuse('it has comments');
        }
        // Text in quotes is data: take it out before looking at the words.
        $bare = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", '0', $sql);
        if (str_contains($bare, '"') || str_contains($bare, chr(96)) || str_contains($bare, "'")) {
            return $refuse('it quotes names or leaves a quote open');
        }
        $bare = rtrim($bare, " \t\n\r;");
        if (str_contains($bare, ';')) {
            return $refuse('it has more than one statement');
        }
        if (!preg_match('/^\s*select\b/i', $bare)) {
            return $refuse('it does not start with SELECT');
        }
        if (preg_match('/\bmdl_/i', $bare)) {
            return $refuse('it names tables without the {table} notation');
        }
        preg_match_all('/[a-z_][a-z0-9_]*/i', preg_replace('/\{[a-z0-9_]+\}|:[a-z]+/i', ' ', $bare), $m);
        $words = array_map('strtolower', $m[0]);
        foreach (self::FORBIDDEN as $word) {
            if (in_array($word, $words, true)) {
                return $refuse('it uses ' . strtoupper($word));
            }
        }
        foreach (self::COLUMNS as $column) {
            if (in_array($column, $words, true)) {
                return $refuse('it reads ' . $column);
            }
        }
        // Every column chosen by name: no star outside COUNT(*).
        if (preg_match('/(?<!count\()\*(?!\))/i', str_replace(' ', '', $bare))) {
            return $refuse('it reads every column with *');
        }
        preg_match_all('/\{([a-z0-9_]+)\}/i', $bare, $t);
        $tables = array_values(array_unique(array_map('strtolower', $t[1])));
        if (!$tables) {
            return $refuse('it reads no table');
        }
        foreach ($tables as $table) {
            if (!in_array($table, self::TABLES, true)) {
                return $refuse('it reads the table ' . $table);
            }
        }
        preg_match_all('/:([a-z_]+)/i', $bare, $p);
        foreach (array_unique($p[1]) as $param) {
            if (!in_array($param, self::PARAMS, true)) {
                return $refuse('it uses the parameter :' . $param);
            }
        }
        if (!in_array('courseid', $p[1], true)) {
            return $refuse('it is not about one course (:courseid)');
        }
        if (preg_match('/\blimit\b|\boffset\b|\bfetch\b|\btop\b/i', $bare)) {
            return $refuse('it sets its own limit');
        }
        return [true, '', $tables];
    }

    /**
     * Run a checked query, read only, within the person's scope.
     *
     * @param string $sql Checked with check().
     * @param array $args courseid, from, to, person (checked against the scope)
     * @param context $context
     * @return result
     */
    public static function run(string $sql, array $args, context $context): result {
        global $DB;
        [$ok, $why] = self::check($sql);
        if (!$ok) {
            return result::error('Refused: ' . $why . '.');
        }
        $sql = rtrim(trim($sql), ';');
        preg_match_all('/:([a-z_]+)/i', $sql, $p);
        $params = [];
        foreach (array_unique($p[1]) as $name) {
            $params[$name] = (int) ($args[$name] ?? ($name === 'to' ? $context->now : 0));
        }
        $family = $DB->get_dbfamily();
        if ($family === 'mysql') {
            $sql = preg_replace('/^\s*select\b/i', 'SELECT /*+ MAX_EXECUTION_TIME(' . (self::TIMEOUT * 1000) . ') */', $sql);
        }
        $rows = [];
        $read = 0;
        // Its own transaction, read only with a time limit on PostgreSQL (not inside a transaction already started).
        $own = !$DB->is_transaction_started();
        $transaction = $DB->start_delegated_transaction();
        try {
            if ($family === 'postgres' && $own) {
                $DB->execute('SET TRANSACTION READ ONLY');
                $DB->execute('SET LOCAL statement_timeout = ' . (self::TIMEOUT * 1000));
            }
            foreach ($DB->get_recordset_sql($sql, $params, 0, self::MAX_ROWS) as $record) {
                $read++;
                $row = (array) $record;
                if (isset($row['userid']) && !$context->scope->site && !$context->scope->allows_user((int) $row['userid'])) {
                    continue;
                }
                $rows[] = array_map(fn($v) => is_numeric($v) ? $v + 0 : $v, $row);
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            try {
                $transaction->rollback($e);
            } catch (\Throwable $ignored) {
                // The error is what the model hears about.
                unset($ignored);
            }
            return result::error('The query could not run: ' . \core_text::substr($e->getMessage(), 0, 200));
        }
        $r = (new result())->page($rows, ['limit' => result::MAX_ROWS]);
        $r->figures = ['rows_read' => $read, 'rows' => count($rows), 'limit_reached' => $read >= self::MAX_ROWS];
        $r->notes[] = 'Read with a query Chronify wrote, after the plugin checked it and the person allowed it once.';
        $r->dataof = $context->now;
        $r->source(get_string('ai:query:source', 'local_chronifycompliance'), context::url(
            'course.php',
            ['id' => (int) $args['courseid']]
        ));
        return $r;
    }
}
