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

use local_chronifycompliance\data\datasets\messages as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Messages: how much people message each other and their teachers. Counts only: what a message says is never read.
 * Built from the RepMessages design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class messages extends designed_report {
    /** @var string[] Kinds: value in the Between dropdown => kind. */
    private const KINDS = ['learners' => dataset::LEARNER_LEARNER, 'toteacher' => dataset::LEARNER_TEACHER,
        'fromteacher' => dataset::TEACHER_LEARNER, 'groups' => dataset::GROUP];

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'messages';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 126;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'messages';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepMessages';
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
     * The catalog watches messages unread after 7 days.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Course or category, and who messages whom.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $component = 'local_chronifycompliance';
        $options = [['value' => '', 'label' => get_string('report:messages:everyone', $component)]];
        foreach (array_keys(self::KINDS) as $value) {
            $options[] = ['value' => $value, 'label' => get_string('report:messages:kind:' . $value, $component)];
        }
        $current = isset(self::KINDS[self::extra($filters, 'between')]) ? self::extra($filters, 'between') : '';
        return [
            design::scope_select($filters),
            ['name' => 'between', 'label' => get_string('report:messages:between', $component),
                'options' => design::mark($options, $current)],
        ];
    }

    /**
     * Condition for the filters.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scope, $params] = design::scope_sql($filters, "{$alias}.courseid");
        $where = "{$alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        if ($kind = self::KINDS[self::extra($filters, 'between')] ?? 0) {
            $where .= " AND {$alias}.kind = :kind";
            $params['kind'] = $kind;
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
        global $DB;
        [$where, $params] = $this->where($filters, 'm');
        $from = self::from_time($filters);
        $table = '{' . dataset::TABLE . '}';
        $f = $DB->get_record_sql(
            "SELECT COALESCE(SUM(m.messages), 0) AS messages, COUNT(DISTINCT m.userid) AS people,
                    COALESCE(SUM(m.older), 0) AS older, COALESCE(SUM(m.unread), 0) AS unread,
                    COALESCE(SUM(CASE WHEN m.kind = :toteacher THEN m.messages ELSE 0 END), 0) AS toteacher
               FROM {$table} m WHERE {$where} AND m.day >= :from",
            $params + ['from' => $from, 'toteacher' => dataset::LEARNER_TEACHER]
        );
        $f->before = (int) $DB->get_field_sql(
            "SELECT COALESCE(SUM(m.messages), 0) FROM {$table} m WHERE {$where} AND m.day >= :before AND m.day < :to",
            $params + ['before' => $from - $filters->period * DAYSECS, 'to' => $from]
        );
        $f->days = $DB->get_records_sql_menu(
            "SELECT m.day, SUM(m.messages) FROM {$table} m WHERE {$where} AND m.day >= :from GROUP BY m.day",
            $params + ['from' => $from]
        );
        $f->kinds = $DB->get_records_sql_menu(
            "SELECT m.kind, SUM(m.messages) FROM {$table} m WHERE {$where} AND m.day >= :from GROUP BY m.kind",
            $params + ['from' => $from]
        );
        $f->from = $from;
        return $f;
    }

    /**
     * Headline: messages sent in the period.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->messages) {
            return get_string('report:messages:headline:none', $component, $filters->period);
        }
        return get_string('report:messages:headline', $component, ['messages' => self::number($f->messages),
            'days' => $filters->period]);
    }

    /**
     * Messages sent, people messaging, to a teacher, unread after 7 days.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:messages:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $messages = (int) $f->messages;
        $sub = '';
        if ($f->before > 0) {
            $pct = (int) round(($messages - $f->before) / $f->before * 100);
            $sub = $pct === 0 ? $s('sent:same') : $s('sent:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
        }
        return [
            ['label' => $s('sent'), 'value' => self::number($messages), 'sub' => $sub, 'tone' => 'info'],
            ['label' => $s('people'), 'value' => self::number($f->people), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('toteacher'), 'value' => $messages ? (int) round($f->toteacher / $messages * 100) . '%' : '-',
                'sub' => '', 'tone' => 'info'],
            ['label' => $s('unread'), 'value' => (int) $f->older ? (int) round($f->unread / $f->older * 100) . '%' : '-',
                'sub' => $s('unread:sub'), 'tone' => 'warn'],
        ];
    }

    /**
     * Messages per day, and who messages whom.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:messages:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $total = array_sum(array_map('intval', $f->kinds)) ?: 1;
        $rows = [];
        foreach (self::KINDS as $value => $kind) {
            $pct = (int) round((int) ($f->kinds[$kind] ?? 0) / $total * 100);
            $rows[] = [$s('kind:' . $value), $pct, $pct . '%', $kind === dataset::LEARNER_TEACHER ? 'accent' : 'ink'];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $s('card:days'), 'sub' => $s('card:days:sub'), 'note' => '',
                    'chart' => design::line(
                        self::per_day($f->from, $filters->period, $f->days),
                        self::day_ticks($f->from, $filters->period),
                        170
                    )],
                ['title' => $s('card:kinds'), 'sub' => $s('card:kinds:sub'), 'note' => '', 'chart' => design::hbars($rows, 150)],
            ],
        ]];
    }

    /**
     * One row per course with messages.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, '{alias}.courseid');
        $pass = $this->pass();
        $from = self::from_time($filters);
        $sub = "FROM {" . dataset::TABLE . "} lccm WHERE lccm.pass = {$pass} AND lccm.courseid = {alias}.courseid
                  AND lccm.day >= {$from}";
        if ($kind = self::KINDS[self::extra($filters, 'between')] ?? 0) {
            $sub .= " AND lccm.kind = {$kind}";
        }
        $teacher = dataset::LEARNER_TEACHER;
        $title = fn(string $name) => new \lang_string('report:messages:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE_COURSE,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'LEFT JOIN {course_categories} lcck ON lcck.id = lccc.category'],
            'where' => "{alias}.pass = :pass AND {$scope} AND EXISTS (SELECT 1 {$sub})",
            'params' => $params + ['pass' => $pass],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'link' => ['url' => '/course/view.php', 'param' => 'id', 'field' => '{alias}.courseid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => 'lcck.name',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'messages', 'title' => $title('messages'), 'type' => self::INT,
                    'field' => "(SELECT SUM(lccm.messages) {$sub})"],
                ['name' => 'people', 'title' => $title('people'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(DISTINCT lccm.userid) {$sub})"],
                ['name' => 'toteacher', 'title' => $title('toteacher'), 'type' => self::PERCENT,
                    'field' => "(SELECT 100.0 * SUM(CASE WHEN lccm.kind = {$teacher} THEN lccm.messages ELSE 0 END)
                                        / SUM(lccm.messages) {$sub})"],
                ['name' => 'unread', 'title' => $title('unread'), 'type' => self::PERCENT,
                    'field' => "(SELECT CASE WHEN SUM(lccm.older) > 0 THEN 100.0 * SUM(lccm.unread) / SUM(lccm.older) END {$sub})"],
            ],
            'sort' => ['messages', SORT_DESC],
        ];
    }
}
