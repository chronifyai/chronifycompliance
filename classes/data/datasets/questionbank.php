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
 * Question bank: the latest version of every question with its type, category, course, whether it is hidden, whether
 * a quiz uses it (directly or through a random question from its category) and when it was last answered. Then one
 * row per category. A snapshot of the question bank entries, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class questionbank extends row_dataset {
    /** @var string Questions. */
    public const TABLE = 'local_chronifycompliance_qbq';
    /** @var string Categories. */
    public const TABLE_CATEGORY = 'local_chronifycompliance_qbcat';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'questionbank';
    }

    /**
     * Tables and their person columns (none: questions are not about people).
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => null, 'others' => []],
            self::TABLE_CATEGORY => ['user' => null, 'others' => []],
        ];
    }

    /**
     * Nothing about people is stored.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
    }

    /**
     * Read question bank entries after the high water mark, with their latest version.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT qbe.id AS rowkey, qbe.questioncategoryid, q.id AS questionid, q.qtype, q.timemodified,
                       qv.status,
                       CASE WHEN ctx.contextlevel = :course THEN ctx.instanceid
                            WHEN ctx.contextlevel = :module THEN cm.course
                            ELSE 0 END AS courseid,
                       CASE WHEN EXISTS (SELECT 1 FROM {question_references} r
                                          WHERE r.questionbankentryid = qbe.id AND r.component = 'mod_quiz'
                                            AND r.questionarea = 'slot') THEN 1 ELSE 0 END AS used,
                       (SELECT MAX(qa.timemodified)
                          FROM {question_attempts} qa
                          JOIN {question_versions} av ON av.questionid = qa.questionid
                         WHERE av.questionbankentryid = qbe.id) AS lastused
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {context} ctx ON ctx.id = qc.contextid
             LEFT JOIN {course_modules} cm ON ctx.contextlevel = :module2 AND cm.id = ctx.instanceid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                       AND qv.version = (SELECT MAX(v.version) FROM {question_versions} v
                                          WHERE v.questionbankentryid = qbe.id)
                  JOIN {question} q ON q.id = qv.questionid
                 WHERE qbe.id > :after
              ORDER BY qbe.id";
        $params = ['after' => $after, 'course' => CONTEXT_COURSE, 'module' => CONTEXT_MODULE, 'module2' => CONTEXT_MODULE];
        return array_values($DB->get_records_sql($sql, $params, 0, $limit));
    }

    /**
     * Rows of a batch (random questions of older sites and sub questions are left out).
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $rows = [];
        foreach ($records as $r) {
            if ($r->qtype === 'random') {
                continue;
            }
            $rows[] = [
                'questionid' => (int) $r->questionid,
                'categoryid' => (int) $r->questioncategoryid,
                'courseid' => (int) $r->courseid,
                'qtype' => (string) $r->qtype,
                'hidden' => (int) ($r->status === 'hidden'),
                'used' => (int) $r->used,
                'lastused' => (int) $r->lastused,
                'timemodified' => (int) $r->timemodified,
            ];
        }
        return [self::TABLE => $rows];
    }

    /**
     * Mark questions used through random questions, and write one row per category.
     */
    protected function finish_pass(): void {
        global $DB;
        $categories = $DB->get_records_sql(
            "SELECT qc.id, qc.parent, qc.name, qc.contextid,
                    CASE WHEN ctx.contextlevel = :course THEN ctx.instanceid
                         WHEN ctx.contextlevel = :module THEN cm.course
                         ELSE 0 END AS courseid
               FROM {question_categories} qc
               JOIN {context} ctx ON ctx.id = qc.contextid
          LEFT JOIN {course_modules} cm ON ctx.contextlevel = :module2 AND cm.id = ctx.instanceid
              WHERE qc.parent <> 0",
            ['course' => CONTEXT_COURSE, 'module' => CONTEXT_MODULE, 'module2' => CONTEXT_MODULE]
        );
        $used = self::random_categories($categories);
        foreach (array_chunk($used, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $params['pass'] = $this->pass;
            $DB->set_field_select(self::TABLE, 'used', 1, "pass = :pass AND categoryid {$insql}", $params);
        }
        $rows = [];
        foreach ($categories as $category) {
            $rows[] = ['pass' => $this->pass, 'categoryid' => (int) $category->id, 'courseid' => (int) $category->courseid,
                'contextid' => (int) $category->contextid, 'name' => \core_text::substr((string) $category->name, 0, 255)];
        }
        $DB->insert_records(self::TABLE_CATEGORY, $rows);
    }

    /**
     * Categories that random questions in quizzes draw from, with their sub categories when the quiz asks for them.
     *
     * @param \stdClass[] $categories Categories by id, with parent.
     * @return int[]
     */
    public static function random_categories(array $categories): array {
        global $DB;
        $children = [];
        foreach ($categories as $category) {
            $children[(int) $category->parent][] = (int) $category->id;
        }
        $used = [];
        $conditions = $DB->get_recordset('question_set_references', ['component' => 'mod_quiz'], '', 'id, filtercondition');
        foreach ($conditions as $condition) {
            $filter = json_decode((string) $condition->filtercondition, true);
            if (!is_array($filter)) {
                continue;
            }
            $ids = $filter['filter']['category']['values'] ?? [];
            if (!empty($filter['questioncategoryid'])) {
                $ids[] = $filter['questioncategoryid'];
            }
            $sub = !empty($filter['filter']['category']['filteroptions']['includesubcategories'])
                || !empty($filter['includingsubcategories']);
            $stack = array_map('intval', (array) $ids);
            while ($stack) {
                $id = array_pop($stack);
                if ($id <= 0 || isset($used[$id])) {
                    continue;
                }
                $used[$id] = $id;
                if ($sub) {
                    array_push($stack, ...($children[$id] ?? []));
                }
            }
        }
        $conditions->close();
        return array_values($used);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {question_bank_entries}');
    }
}
