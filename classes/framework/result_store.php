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

namespace local_chronifycompliance\framework;

/**
 * Stored framework results (local_chronifycompliance_fwresult): one row per framework and control, replaced on each
 * evaluation.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class result_store {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_fwresult';

    /**
     * Replace the results of a framework.
     *
     * @param framework $framework
     * @param array $results From evaluator::evaluate().
     * @param int|null $now
     */
    public static function save(framework $framework, array $results, ?int $now = null): void {
        global $DB;
        $now ??= time();
        $rows = [];
        foreach ($results as $controlid => $result) {
            $rows[] = [
                'framework' => $framework->id,
                'revision' => $framework->revision,
                'controlid' => $controlid,
                'status' => $result['status'],
                'evidence' => json_encode($result['checks']),
                'timeevaluated' => $now,
            ];
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, ['framework' => $framework->id]);
        $DB->insert_records(self::TABLE, $rows);
        $transaction->allow_commit();
    }

    /**
     * Stored results of a framework.
     *
     * @param string $frameworkid
     * @return array Control id => [status, checks, timeevaluated, revision].
     */
    public static function get(string $frameworkid): array {
        global $DB;
        $results = [];
        foreach ($DB->get_records(self::TABLE, ['framework' => $frameworkid], 'id') as $row) {
            $results[$row->controlid] = [
                'status' => $row->status,
                'checks' => (array) json_decode((string) $row->evidence, true),
                'timeevaluated' => (int) $row->timeevaluated,
                'revision' => $row->revision,
            ];
        }
        return $results;
    }

    /**
     * Number of controls per status, and when the framework was last evaluated.
     *
     * @param string $frameworkid
     * @return array [counts => status => n, timeevaluated => int|null]
     */
    public static function get_summary(string $frameworkid): array {
        global $DB;
        $counts = array_fill_keys(evaluator::STATUSES, 0);
        $sql = "SELECT status, COUNT(1) AS n, MAX(timeevaluated) AS t
                  FROM {" . self::TABLE . "}
                 WHERE framework = :framework
              GROUP BY status";
        $time = null;
        foreach ($DB->get_records_sql($sql, ['framework' => $frameworkid]) as $row) {
            $counts[$row->status] = (int) $row->n;
            $time = max((int) $time, (int) $row->t);
        }
        return ['counts' => $counts, 'timeevaluated' => $time];
    }

    /**
     * Remove results of frameworks that are not given (no longer shipped or no longer chosen).
     *
     * @param string[] $keep Framework ids to keep.
     * @return int Rows removed.
     */
    public static function delete_others(array $keep): int {
        global $DB;
        $params = [];
        $where = '1 = 1';
        if ($keep) {
            [$notin, $params] = $DB->get_in_or_equal($keep, SQL_PARAMS_NAMED, 'fw', false);
            $where = "framework {$notin}";
        }
        $count = $DB->count_records_select(self::TABLE, $where, $params);
        $DB->delete_records_select(self::TABLE, $where, $params);
        return $count;
    }
}
