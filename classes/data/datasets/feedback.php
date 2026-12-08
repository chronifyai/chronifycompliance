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
 * Feedback: every response to a feedback activity (mod_feedback) and every answer to a rated multiple choice question,
 * as a rating from 1 to 5, with the question's wording so that the same question in different activities can be
 * added up. Who answered is never stored. Then one row per feedback activity. A snapshot of the responses, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends row_dataset {
    /** @var string Responses. */
    public const TABLE = 'local_chronifycompliance_fbresp';
    /** @var string Ratings. */
    public const TABLE_RATING = 'local_chronifycompliance_fbrate';
    /** @var string Activities. */
    public const TABLE_ITEM = 'local_chronifycompliance_fbitem';

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'feedback';
    }

    /**
     * Tables (no person columns: answers are kept without who gave them).
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => null, 'others' => []],
            self::TABLE_RATING => ['user' => null, 'others' => []],
            self::TABLE_ITEM => ['user' => null, 'others' => []],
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
     * Read responses after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT c.id AS rowkey, c.id, c.feedback, c.timemodified,
                       CASE WHEN f.course = :site AND c.courseid > 0 THEN c.courseid ELSE f.course END AS course
                  FROM {feedback_completed} c
                  JOIN {feedback} f ON f.id = c.feedback
                 WHERE c.id > :after
              ORDER BY c.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after, 'site' => SITEID], 0, $limit));
    }

    /**
     * Options of a rated multiple choice question: position (from 1) => value.
     *
     * @param string $presentation
     * @return int[]
     */
    public static function options(string $presentation): array {
        $text = $presentation;
        if (($pos = strpos($text, '>>>>>')) !== false) {
            $text = substr($text, $pos + 5);
        }
        if (($pos = strpos($text, '<<<<<')) !== false) {
            $text = substr($text, 0, $pos);
        }
        $options = [];
        foreach (explode('|', $text) as $i => $option) {
            [$value] = explode('####', $option . '####');
            $options[$i + 1] = (int) trim($value);
        }
        return $options;
    }

    /**
     * A chosen option as a rating from 1 to 5, spread over the question's own range of values.
     *
     * @param int[] $options
     * @param int $position
     * @return int|null
     */
    public static function rating(array $options, int $position): ?int {
        if (!isset($options[$position]) || count($options) < 2) {
            return null;
        }
        $min = min($options);
        $max = max($options);
        if ($max <= $min) {
            return null;
        }
        return (int) round(1 + ($options[$position] - $min) / ($max - $min) * 4);
    }

    /**
     * Rows of a batch: the responses and their ratings.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $responses = [];
        foreach ($records as $r) {
            $responses[] = ['feedbackid' => (int) $r->feedback, 'courseid' => (int) $r->course,
                'timemodified' => (int) $r->timemodified];
        }
        $byid = array_column($records, null, 'id');
        [$insql, $params] = $DB->get_in_or_equal(array_keys($byid), SQL_PARAMS_NAMED);
        $values = $DB->get_recordset_sql(
            "SELECT v.id, v.completed, v.value, i.id AS itemid, i.name, i.presentation
               FROM {feedback_value} v
               JOIN {feedback_item} i ON i.id = v.item AND i.typ = 'multichoicerated'
              WHERE v.completed {$insql}",
            $params
        );
        $options = [];
        $ratings = [];
        foreach ($values as $v) {
            $options[$v->itemid] = $options[$v->itemid] ?? self::options((string) $v->presentation);
            $rating = self::rating($options[$v->itemid], (int) $v->value);
            if ($rating === null) {
                continue;
            }
            $response = $byid[$v->completed];
            $ratings[] = ['feedbackid' => (int) $response->feedback, 'courseid' => (int) $response->course,
                'question' => \core_text::substr(trim(strip_tags((string) $v->name)), 0, 1333), 'rating' => $rating,
                'timemodified' => (int) $response->timemodified];
        }
        $values->close();
        return [self::TABLE => $responses, self::TABLE_RATING => $ratings];
    }

    /**
     * One row per feedback activity.
     */
    protected function finish_pass(): void {
        global $DB;
        $items = $DB->get_records_sql(
            "SELECT f.id, f.course, f.name, cm.id AS cmid
               FROM {feedback} f
               JOIN {modules} m ON m.name = 'feedback'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = f.id"
        );
        $rows = [];
        foreach ($items as $item) {
            $rows[] = ['pass' => $this->pass, 'feedbackid' => (int) $item->id, 'cmid' => (int) $item->cmid,
                'courseid' => (int) $item->course, 'name' => \core_text::substr((string) $item->name, 0, 1333)];
        }
        $DB->insert_records(self::TABLE_ITEM, $rows);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {feedback_completed}');
    }
}
