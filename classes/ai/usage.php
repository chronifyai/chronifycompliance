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
 * The log of requests to the connected AI, and the limits it is checked against.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class usage {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_ailog';
    /** @var string Kind: an answer to a question. */
    public const ANSWER = 'answer';
    /** @var string Kind: Test connection. */
    public const TEST = 'test';
    /** @var string Limit reached: questions of the person today. */
    public const LIMIT_DAY = 'day';
    /** @var string Limit reached: tokens of the site this month. */
    public const LIMIT_MONTH = 'month';
    /** @var int Days the counts are kept. */
    public const KEEP_DAYS = 365;

    /**
     * Log a request.
     *
     * @param array $values userid, kind, provider, model, question, tools (names), livereads, livestate, tokensin, tokensout,
     *     dropped (figures the number check left out), names, status, error.
     * @param int|null $now
     * @return int Id.
     */
    public static function record(array $values, ?int $now = null): int {
        global $DB;
        $tools = array_values(array_unique((array) ($values['tools'] ?? [])));
        return (int) $DB->insert_record(self::TABLE, (object) [
            'userid' => (int) ($values['userid'] ?? 0),
            'kind' => (string) ($values['kind'] ?? self::ANSWER),
            'provider' => (string) ($values['provider'] ?? ''),
            'model' => \core_text::substr((string) ($values['model'] ?? ''), 0, 100),
            'question' => isset($values['question']) ? \core_text::substr((string) $values['question'], 0, 2000) : null,
            'tools' => count((array) ($values['tools'] ?? [])),
            'toolnames' => $tools ? \core_text::substr(implode(',', $tools), 0, 1333) : null,
            'livereads' => (int) ($values['livereads'] ?? 0),
            'livestate' => isset($values['livestate']) ? \core_text::substr((string) $values['livestate'], 0, 255) : null,
            'tokensin' => (int) ($values['tokensin'] ?? 0),
            'tokensout' => (int) ($values['tokensout'] ?? 0),
            'dropped' => (int) ($values['dropped'] ?? 0),
            'names' => (int) (bool) ($values['names'] ?? true),
            'namecount' => (int) ($values['namecount'] ?? 0),
            'calls' => !empty($values['calls']) ? \core_text::substr(
                json_encode(array_slice((array) $values['calls'], 0, 20)),
                0,
                4000
            ) : null,
            'status' => (string) ($values['status'] ?? 'ok'),
            'error' => isset($values['error']) && $values['error'] !== ''
                ? \core_text::substr((string) $values['error'], 0, 255) : null,
            'timecreated' => $now ?? time(),
        ]);
    }

    /**
     * Start of the current month.
     *
     * @param int $now
     * @return int
     */
    public static function month_start(int $now): int {
        $date = (new \DateTime('@' . $now))->setTimezone(\core_date::get_server_timezone_object());
        return $date->modify('first day of this month midnight')->getTimestamp();
    }

    /**
     * Questions a person asked since midnight.
     *
     * @param int $userid
     * @param int $now
     * @return int
     */
    public static function asked_today(int $userid, int $now): int {
        global $DB;
        return $DB->count_records_select(
            self::TABLE,
            'userid = :userid AND kind = :kind AND timecreated >= :since',
            ['userid' => $userid, 'kind' => self::ANSWER, 'since' => usergetmidnight($now)]
        );
    }

    /**
     * Tokens of the whole site this month.
     *
     * @param int $now
     * @return int
     */
    public static function month_tokens(int $now): int {
        global $DB;
        return (int) $DB->get_field_sql(
            'SELECT COALESCE(SUM(tokensin + tokensout), 0) FROM {' . self::TABLE . '} WHERE timecreated >= :since',
            ['since' => self::month_start($now)]
        );
    }

    /**
     * Which limit stops the person from asking now, if any.
     *
     * @param int $userid
     * @param int|null $now
     * @return string|null LIMIT_DAY, LIMIT_MONTH or null.
     */
    public static function limit_reached(int $userid, ?int $now = null): ?string {
        $now ??= time();
        if (self::month_tokens($now) >= (int) settings::get('aimonthtokens')) {
            return self::LIMIT_MONTH;
        }
        if (self::asked_today($userid, $now) >= (int) settings::get('aiperday')) {
            return self::LIMIT_DAY;
        }
        return null;
    }

    /**
     * Forget question text after the days kept, and every row after a year.
     *
     * @param int $now
     * @return int Rows removed.
     */
    public static function cleanup(int $now): int {
        global $DB;
        $old = ['before' => $now - (int) settings::get('aikeepdays') * DAYSECS];
        $DB->set_field_select(self::TABLE, 'question', null, 'question IS NOT NULL AND timecreated < :before', $old);
        // What was read goes with the question.
        $DB->set_field_select(self::TABLE, 'calls', null, 'calls IS NOT NULL AND timecreated < :before', $old);
        $where = 'timecreated < :before';
        $params = ['before' => $now - self::KEEP_DAYS * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, $where, $params);
        $DB->delete_records_select(self::TABLE, $where, $params);
        return $count;
    }
}
