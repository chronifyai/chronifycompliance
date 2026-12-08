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

namespace local_chronifycompliance\report\reports;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\completiontime;
use local_chronifycompliance\data\datasets\feedback as fb;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Feedback and surveys: a summary of the answers to course feedback activities, totals only. Built from the RepFeedback
 * design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback extends designed_report {
    /** @var int Questions in the chart. */
    private const QUESTION_ROWS = 4;
    /** @var int Activities offered in the dropdown. */
    private const MAX_ACTIVITIES = 300;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'feedback';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 124;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'feedback';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepFeedback';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_ENGAGEMENT;
    }

    /**
     * The catalog watches the share rated poor.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Course or category, and feedback activity.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        [$scope, $params] = design::scope_sql($filters, 'courseid');
        $items = $DB->get_records_select(
            fb::TABLE_ITEM,
            "pass = :pass AND {$scope}",
            $params + ['pass' => $this->pass()],
            'name, feedbackid',
            'id, feedbackid, name',
            0,
            self::MAX_ACTIVITIES
        );
        $options = [['value' => '', 'label' => get_string('report:feedback:allactivities', $component)]];
        foreach ($items as $item) {
            $options[] = ['value' => (string) $item->feedbackid, 'label' => self::course_text($item->name)];
        }
        return [
            design::scope_select($filters),
            ['name' => 'activity', 'label' => get_string('report:feedback:activity', $component),
                'options' => design::mark($options, self::extra($filters, 'activity'))],
        ];
    }

    /**
     * Condition for the filters on a table with feedbackid and courseid.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scope, $params] = design::scope_sql($filters, "{$alias}.courseid");
        $where = "{$alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        if (($activity = (int) self::extra($filters, 'activity')) > 0) {
            $where .= " AND {$alias}.feedbackid = :activity";
            $params['activity'] = $activity;
        }
        return [$where, $params];
    }

    /**
     * Figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function figures(filters $filters): \stdClass {
        return $this->once('figures', $filters, fn() => $this->compute_figures($filters));
    }

    /**
     * Work out the figures of the page.
     *
     * @param filters $filters
     * @return \stdClass
     */
    private function compute_figures(filters $filters): \stdClass {
        global $DB;
        $from = self::from_time($filters);
        [$where, $params] = $this->where($filters, 'r');
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS responses, COUNT(DISTINCT r.feedbackid) AS activities
               FROM {" . fb::TABLE . "} r WHERE {$where} AND r.timemodified >= :from",
            $params + ['from' => $from]
        );
        $f->before = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {" . fb::TABLE . "} r WHERE {$where} AND r.timemodified >= :before AND r.timemodified < :to",
            $params + ['before' => $from - $filters->period * DAYSECS, 'to' => $from]
        );
        $f->completions = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {" . completiontime::TABLE . "} t
              WHERE t.pass = :tpass AND t.timecompleted >= :from
                AND t.courseid IN (SELECT DISTINCT r.courseid FROM {" . fb::TABLE . "} r WHERE {$where})",
            $params + ['tpass' => dataset::get_complete_pass('completiontime'), 'from' => $from]
        );
        $rate = $DB->get_record_sql(
            "SELECT COUNT(1) AS n, AVG(1.0 * r.rating) AS average,
                    COALESCE(SUM(CASE WHEN r.rating <= 2 THEN 1 ELSE 0 END), 0) AS poor
               FROM {" . fb::TABLE_RATING . "} r WHERE {$where} AND r.timemodified >= :from",
            $params + ['from' => $from]
        );
        $f->ratings = (int) $rate->n;
        $f->average = $rate->average;
        $f->poor = (int) $rate->poor;
        $f->questions = $DB->get_records_sql(
            "SELECT r.question, COUNT(1) AS n, COUNT(DISTINCT r.feedbackid) AS activities, AVG(1.0 * r.rating) AS average,
                    COALESCE(SUM(CASE WHEN r.rating = 5 THEN 1 ELSE 0 END), 0) AS r5,
                    COALESCE(SUM(CASE WHEN r.rating = 4 THEN 1 ELSE 0 END), 0) AS r4,
                    COALESCE(SUM(CASE WHEN r.rating = 3 THEN 1 ELSE 0 END), 0) AS r3,
                    COALESCE(SUM(CASE WHEN r.rating <= 2 THEN 1 ELSE 0 END), 0) AS r12
               FROM {" . fb::TABLE_RATING . "} r WHERE {$where} AND r.timemodified >= :from
           GROUP BY r.question",
            $params + ['from' => $from]
        );
        return $f;
    }

    /**
     * Headline: the average rating.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!$f->ratings) {
            return get_string('report:feedback:headline:none', $component);
        }
        return get_string('report:feedback:headline', $component, ['average' => self::number($f->average, 1),
            'activities' => self::number($f->activities)]);
    }

    /**
     * Responses, response rate, average rating, rated poor.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:feedback:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $sub = '';
        $tone = 'info';
        if ((int) $f->before > 0) {
            $pct = (int) round(((int) $f->responses - (int) $f->before) / (int) $f->before * 100);
            $sub = $pct === 0 ? $s('responses:same') : $s('responses:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
            $tone = $pct > 0 ? 'ok' : ($pct < 0 ? 'warn' : 'info');
        }
        return [
            ['label' => $s('responses'), 'value' => self::number($f->responses), 'sub' => $sub, 'tone' => $tone],
            ['label' => $s('rate'),
                'value' => $f->completions ? min(100, (int) round($f->responses / $f->completions * 100)) . '%' : '-',
                'sub' => $s('rate:sub'), 'tone' => 'info'],
            ['label' => $s('average'), 'value' => $f->ratings ? $s('outof', self::number($f->average, 1)) : '-', 'sub' => '',
                'tone' => 'info'],
            ['label' => $s('poor'), 'value' => $f->ratings ? (int) round($f->poor / $f->ratings * 100) . '%' : '-',
                'sub' => $s('poor:sub'), 'tone' => 'warn'],
        ];
    }

    /**
     * Answers to the rating questions: questions asked in more than one activity (matched by their wording) first.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:feedback:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $questions = array_values($f->questions);
        usort($questions, fn($a, $b) => [(int) $b->activities > 1, (int) $b->n] <=> [(int) $a->activities > 1, (int) $a->n]);
        $questions = array_slice($questions, 0, self::QUESTION_ROWS);
        $rows = [];
        $lowest = null;
        foreach ($questions as $q) {
            $rows[] = [(string) $q->question, [(int) $q->r5, (int) $q->r4, (int) $q->r3, (int) $q->r12]];
            if (!$lowest || (float) $q->average < (float) $lowest->average) {
                $lowest = $q;
            }
        }
        $legend = [[$s('legend:5'), 'ink'], [$s('legend:4'), 'accent'], [$s('legend:3'), 'pale'], [$s('legend:12'), 'crit']];
        return [[
            'ratio' => null,
            'cards' => [[
                'title' => $s('card:questions'),
                'sub' => $s('card:questions:sub'),
                'note' => count($rows) > 1 ? $s('card:questions:note', (string) $lowest->question) : '',
                'chart' => design::stack($rows, $legend),
            ]],
        ]];
    }

    /**
     * One row per feedback activity with responses in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $pass = $this->pass();
        $from = self::from_time($filters);
        $tpass = dataset::get_complete_pass('completiontime');
        $resp = "FROM {" . fb::TABLE . "} lccr WHERE lccr.pass = {$pass} AND lccr.feedbackid = {alias}.feedbackid
                   AND lccr.timemodified >= {$from}";
        $rate = "FROM {" . fb::TABLE_RATING . "} lccg WHERE lccg.pass = {$pass} AND lccg.feedbackid = {alias}.feedbackid
                   AND lccg.timemodified >= {$from}";
        $done = "(SELECT COUNT(1) FROM {" . completiontime::TABLE . "} lcct WHERE lcct.pass = {$tpass}
                    AND lcct.courseid = {alias}.courseid AND lcct.timecompleted >= {$from})";
        $title = fn(string $name) => new \lang_string('report:feedback:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => fb::TABLE_ITEM,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => $where . " AND EXISTS (SELECT 1 {$resp})",
            'params' => $params,
            'columns' => [
                ['name' => 'activity', 'title' => $title('activity'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/mod/feedback/view.php', 'param' => 'id', 'field' => '{alias}.cmid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'responses', 'title' => $title('responses'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(1) {$resp})"],
                ['name' => 'rate', 'title' => $title('rate'), 'type' => self::PERCENT,
                    'field' => "CASE WHEN {$done} = 0 THEN NULL WHEN (SELECT COUNT(1) {$resp}) >= {$done} THEN 100
                                     ELSE 100.0 * (SELECT COUNT(1) {$resp}) / {$done} END"],
                ['name' => 'average', 'title' => $title('average'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT AVG(1.0 * lccg.rating) {$rate})",
                    'format' => fn($v) => $v === null ? '' : self::number((float) $v, 1)],
                ['name' => 'poor', 'title' => $title('poor'), 'type' => self::PERCENT,
                    'field' => "(SELECT 100.0 * SUM(CASE WHEN lccg.rating <= 2 THEN 1 ELSE 0 END) / COUNT(1) {$rate})"],
            ],
            'sort' => ['average', SORT_ASC],
        ];
    }
}
