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

use local_chronifycompliance\data\datasets\aiusage as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * AI usage: how the AI features are used: actions, people, courses and tokens, and what fails. Prompts and answers are
 * never read. Shown when the AI subsystem exists (Moodle 4.5 and later). Built from the RepAIUsage design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aiusage extends designed_report {
    /** @var int Rows in each card. */
    private const ROWS = 5;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'aiusage';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 95;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'aiusage';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepAIUsage';
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_SITE;
    }

    /**
     * Shown when the AI subsystem exists.
     *
     * @return bool
     */
    public function is_available(): bool {
        return dataset::is_installed();
    }

    /**
     * The catalog watches failed actions.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Name of an action for people.
     *
     * @param string $action
     * @return string
     */
    public static function action_name(string $action): string {
        $key = 'action_' . $action;
        if (get_string_manager()->string_exists($key, 'core_ai')) {
            return get_string($key, 'core_ai');
        }
        return \core_text::strtoupper(\core_text::substr($action, 0, 1)) . str_replace('_', ' ', \core_text::substr($action, 1));
    }

    /**
     * Name of a provider for people.
     *
     * @param string $provider For example aiprovider_openai.
     * @return string
     */
    public static function provider_name(string $provider): string {
        if (get_string_manager()->string_exists('pluginname', $provider)) {
            return get_string('pluginname', $provider);
        }
        return $provider;
    }

    /**
     * Provider and action.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $s = fn($id) => get_string('report:aiusage:' . $id, 'local_chronifycompliance');
        $params = ['pass' => $this->pass()];
        $providers = [['value' => '', 'label' => $s('allproviders')]];
        foreach ($DB->get_fieldset_select(dataset::TABLE, 'DISTINCT provider', 'pass = :pass', $params) as $p) {
            $providers[] = ['value' => (string) $p, 'label' => self::provider_name((string) $p)];
        }
        $actions = [['value' => '', 'label' => $s('allactions')]];
        foreach ($DB->get_fieldset_select(dataset::TABLE, 'DISTINCT action', 'pass = :pass', $params) as $a) {
            $actions[] = ['value' => (string) $a, 'label' => self::action_name((string) $a)];
        }
        return [
            ['name' => 'provider', 'label' => $s('provider'),
                'options' => design::mark($providers, self::extra($filters, 'provider'))],
            ['name' => 'action', 'label' => $s('action'), 'options' => design::mark($actions, self::extra($filters, 'action'))],
        ];
    }

    /**
     * Condition for the filters, without the period.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        $where = "{$alias}.pass = :pass";
        $params = ['pass' => $this->pass()];
        if (($provider = self::extra($filters, 'provider')) !== '') {
            $where .= " AND {$alias}.provider = :provider";
            $params['provider'] = $provider;
        }
        if (($action = self::extra($filters, 'action')) !== '') {
            $where .= " AND {$alias}.action = :action";
            $params['action'] = $action;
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
        [$where, $params] = $this->where($filters, 'a');
        $table = '{' . dataset::TABLE . '}';
        $from = self::from_time($filters);
        $p = $params + ['from' => $from];
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS actions, COUNT(DISTINCT a.userid) AS people, COALESCE(SUM(a.tokens), 0) AS tokens,
                    COALESCE(SUM(CASE WHEN a.success = 0 THEN 1 ELSE 0 END), 0) AS failed
               FROM {$table} a WHERE {$where} AND a.timecreated >= :from",
            $p
        );
        $f->before = (int) $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$table} a WHERE {$where} AND a.timecreated >= :bfrom AND a.timecreated < :bto",
            $params + ['bfrom' => $from - $filters->period * DAYSECS, 'bto' => $from]
        );
        $f->days = array_fill(0, $filters->period, 0);
        $rs = $DB->get_recordset_sql(
            "SELECT FLOOR((a.timecreated - {$from}) / " . DAYSECS . ") AS d, COUNT(1) AS n
               FROM {$table} a WHERE {$where} AND a.timecreated >= :from
           GROUP BY FLOOR((a.timecreated - {$from}) / " . DAYSECS . ")",
            $p
        );
        foreach ($rs as $r) {
            if (isset($f->days[(int) $r->d])) {
                $f->days[(int) $r->d] = (int) $r->n;
            }
        }
        $rs->close();
        $f->kinds = $DB->get_records_sql_menu(
            "SELECT a.action, COUNT(1) FROM {$table} a WHERE {$where} AND a.timecreated >= :from
           GROUP BY a.action ORDER BY COUNT(1) DESC",
            $p,
            0,
            self::ROWS
        );
        $f->errors = $DB->get_records_sql_menu(
            "SELECT a.error, COUNT(1) FROM {$table} a
              WHERE {$where} AND a.timecreated >= :from AND a.success = 0 AND a.error IS NOT NULL AND a.error <> ''
           GROUP BY a.error ORDER BY COUNT(1) DESC",
            $p,
            0,
            self::ROWS
        );
        $totals = self::totals_before('aiusage', 0);
        $f->policy = $totals['policy'] ?? null;
        $f->accounts = $totals['accounts'] ?? null;
        $f->from = $from;
        return $f;
    }

    /**
     * Tokens in short form: 1.9 M, 512 K.
     *
     * @param int $tokens
     * @return string
     */
    public static function tokens(int $tokens): string {
        if ($tokens >= 1000000) {
            return self::number($tokens / 1000000, 1) . ' M';
        }
        if ($tokens >= 10000) {
            return self::number($tokens / 1000) . ' K';
        }
        return self::number($tokens);
    }

    /**
     * Headline: actions and the failed share.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->actions) {
            return get_string('report:aiusage:headline:none', $component, $filters->period);
        }
        return get_string('report:aiusage:headline', $component, ['actions' => self::number($f->actions),
            'days' => $filters->period, 'failed' => (int) round($f->failed / $f->actions * 100)]);
    }

    /**
     * Actions, people, tokens, failed.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:aiusage:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $actions = (int) $f->actions;
        $sub = '';
        if ($f->before > 0) {
            $pct = (int) round(($actions - $f->before) / $f->before * 100);
            $sub = $pct === 0 ? $s('actions:same') : $s('actions:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
        }
        $policy = $f->accounts ? $s('people:policy', (int) round($f->policy / $f->accounts * 100)) : '';
        return [
            ['label' => $s('actions'), 'value' => self::number($actions), 'sub' => $sub, 'tone' => 'info'],
            ['label' => $s('people'), 'value' => self::number($f->people), 'sub' => $policy, 'tone' => 'info'],
            ['label' => $s('tokens'), 'value' => self::tokens((int) $f->tokens), 'sub' => $s('tokens:sub'), 'tone' => 'info'],
            ['label' => $s('failed'), 'value' => $actions ? round($f->failed / $actions * 100) . '%' : '-',
                'sub' => $actions ? $s('failed:sub', self::number($f->failed)) : '', 'tone' => 'warn'],
        ];
    }

    /**
     * Actions per day; actions by type and most common errors.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:aiusage:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $kinds = [];
        foreach ($f->kinds as $action => $n) {
            $kinds[] = [self::action_name((string) $action), (int) $n, self::number($n), 'ink'];
        }
        $errors = [];
        foreach ($f->errors as $error => $n) {
            $errors[] = [(string) $error, (int) $n, self::number($n), $errors ? 'ink' : 'warn'];
        }
        $provider = self::extra($filters, 'provider');
        return [
            ['ratio' => null, 'cards' => [[
                'title' => $s('card:days'), 'sub' => $provider === '' ? $s('card:days:sub') : self::provider_name($provider),
                'note' => '', 'chart' => design::line($f->days, self::day_ticks($f->from, $filters->period), 170),
            ]]],
            ['ratio' => '3fr 2fr', 'cards' => [
                ['title' => $s('card:kinds'), 'sub' => $s('card:kinds:sub'), 'note' => $kinds ? '' : $s('card:empty'),
                    'chart' => design::hbars($kinds, 130)],
                ['title' => $s('card:errors'), 'sub' => $s('card:errors:sub'), 'note' => $errors ? '' : $s('card:errors:none'),
                    'chart' => design::hbars($errors, 150)],
            ]],
        ];
    }

    /**
     * One row per course with actions in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:aiusage:col:' . $name, $component);
        [$where, $params] = $this->where($filters, 'a');
        $from = self::from_time($filters);
        $table = '{' . dataset::TABLE . '}';
        // Values go inline: the same condition repeats in every column.
        $inline = str_replace(':pass', (string) $this->pass(), $where);
        foreach (['provider', 'action'] as $name) {
            if (isset($params[$name])) {
                // Filter values are cleaned to letters, digits, _ and -.
                $value = preg_match('/^[A-Za-z0-9_-]+$/', $params[$name]) ? $params[$name] : '-';
                $inline = str_replace(':' . $name, "'{$value}'", $inline);
            }
        }
        $same = "{$inline} AND a.courseid = {alias}.id AND a.timecreated >= {$from}";
        return [
            'table' => 'course',
            'joins' => ['LEFT JOIN {course_categories} lcccat ON lcccat.id = {alias}.category'],
            'where' => "EXISTS (SELECT 1 FROM {$table} a WHERE {$same})",
            'params' => [],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => '{alias}.fullname',
                    'format' => fn($v) => self::course_text($v),
                    'link' => ['url' => '/local/chronifycompliance/course.php', 'param' => 'id', 'field' => '{alias}.id']],
                ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => 'lcccat.name',
                    'format' => fn($v) => format_string((string) $v, true, ['context' => \context_system::instance()])],
                ['name' => 'actions', 'title' => $title('actions'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT COUNT(1) FROM {$table} a WHERE {$same})"],
                ['name' => 'people', 'title' => $title('people'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT COUNT(DISTINCT a.userid) FROM {$table} a WHERE {$same})"],
                ['name' => 'tokens', 'title' => $title('tokens'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT COALESCE(SUM(a.tokens), 0) FROM {$table} a WHERE {$same})"],
                ['name' => 'failed', 'title' => $title('failed'), 'type' => self::INT, 'right' => true,
                    'field' => "(SELECT 100 * SUM(CASE WHEN a.success = 0 THEN 1 ELSE 0 END) / COUNT(1)
                                   FROM {$table} a WHERE {$same})",
                    'format' => fn($v) => (int) $v . '%'],
            ],
            'sort' => ['actions', SORT_DESC],
        ];
    }

    /**
     * Reports about the whole site are for leaders only.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [];
    }
}
