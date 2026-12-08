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

use local_chronifycompliance\data\datasets\badges as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Badges: which badges are earned, how often, and which are never earned. Built from the RepBadges design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class badges extends designed_report {
    /** @var string[] Badge type choices: value => badge types. */
    private const TYPES = ['' => [1, 2], 'site' => [1], 'course' => [2]];

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'badges';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 36;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'badges';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepBadges';
    }

    /**
     * The catalog watches badges earned.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'down'];
    }

    /**
     * Badge types chosen.
     *
     * @param filters $filters
     * @return int[]
     */
    private static function types(filters $filters): array {
        return self::TYPES[self::extra($filters, 'type')] ?? self::TYPES[''];
    }

    /**
     * Badge type.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $component = 'local_chronifycompliance';
        $options = [];
        foreach (array_keys(self::TYPES) as $value) {
            $options[] = ['value' => $value, 'label' => get_string('report:badges:type:' . ($value ?: 'all'), $component)];
        }
        $current = array_key_exists(self::extra($filters, 'type'), self::TYPES) ? self::extra($filters, 'type') : '';
        return [['name' => 'type', 'label' => get_string('report:badges:type', $component),
            'options' => design::mark($options, $current)]];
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
        [$typesql, $params] = $DB->get_in_or_equal(self::types($filters), SQL_PARAMS_NAMED, 'type');
        $params['pass'] = $this->pass();
        $from = self::from_time($filters);
        $now = time();
        $issued = '{' . dataset::TABLE . '}';
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS earned, COUNT(DISTINCT i.userid) AS people
               FROM {$issued} i WHERE i.pass = :pass AND i.type {$typesql} AND i.dateissued >= :from",
            $params + ['from' => $from]
        );
        $f->before = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$issued} i
              WHERE i.pass = :pass AND i.type {$typesql} AND i.dateissued >= :before AND i.dateissued < :to",
            $params + ['before' => $from - $filters->period * DAYSECS, 'to' => $from]
        );
        $items = '{' . dataset::TABLE_ITEM . '}';
        $f->available = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$items} b WHERE b.pass = :pass AND b.type {$typesql} AND b.active = 1",
            $params
        );
        $f->never = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$items} b WHERE b.pass = :pass AND b.type {$typesql} AND b.active = 1 AND b.issued = 0",
            $params
        );
        $f->top = $DB->get_records_sql(
            "SELECT i.badgeid, COUNT(1) AS earned, MAX(b.name) AS name
               FROM {$issued} i
               JOIN {$items} b ON b.pass = i.pass AND b.badgeid = i.badgeid
              WHERE i.pass = :pass AND i.type {$typesql} AND i.dateissued >= :from
           GROUP BY i.badgeid
           ORDER BY COUNT(1) DESC, i.badgeid",
            $params + ['from' => $from],
            0,
            5
        );
        $weeks = max(2, (int) ceil(($now - $from) / WEEKSECS));
        $f->weeks = array_fill(0, $weeks, 0);
        $start = $now - $weeks * WEEKSECS;
        $rows = $DB->get_records_sql(
            "SELECT FLOOR((i.dateissued - {$start}) / " . WEEKSECS . ") AS week, COUNT(1) AS earned
               FROM {$issued} i
              WHERE i.pass = :pass AND i.type {$typesql} AND i.dateissued >= :start
           GROUP BY FLOOR((i.dateissued - {$start}) / " . WEEKSECS . ")",
            $params + ['start' => $start]
        );
        foreach ($rows as $row) {
            $week = (int) $row->week;
            if ($week >= 0 && $week < $weeks) {
                $f->weeks[$week] = (int) $row->earned;
            }
        }
        $f->labels = [];
        $month = (new \DateTime('@' . $start))->setTimezone(\core_date::get_server_timezone_object())
            ->modify('first day of next month midnight');
        while ($month->getTimestamp() <= $now && count($f->labels) < 12) {
            $f->labels[] = self::month_label($month->getTimestamp());
            $month->modify('+1 month');
        }
        return $f;
    }

    /**
     * Headline: badges earned in the period.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->earned) {
            return get_string('report:badges:headline:none', $component, $filters->period);
        }
        return get_string('report:badges:headline', $component, ['earned' => self::number($f->earned), 'days' => $filters->period]);
    }

    /**
     * Earned, people with a badge, available, never earned.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:badges:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $sub = '';
        $tone = 'info';
        if ((int) $f->before > 0) {
            $pct = (int) round(((int) $f->earned - (int) $f->before) / (int) $f->before * 100);
            $sub = $pct === 0 ? $s('earned:same') : $s('earned:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
            $tone = $pct > 0 ? 'ok' : ($pct < 0 ? 'warn' : 'info');
        }
        return [
            ['label' => $s('earned'), 'value' => self::number($f->earned), 'sub' => $sub, 'tone' => $tone],
            ['label' => $s('people'), 'value' => self::number($f->people), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('available'), 'value' => self::number($f->available), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('never'), 'value' => self::number($f->never), 'sub' => $f->never ? $s('never:sub') : '',
                'tone' => 'warn'],
        ];
    }

    /**
     * Most earned, and earned each week.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:badges:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $rows = [];
        foreach (array_values($f->top) as $i => $badge) {
            $rows[] = [self::course_text($badge->name), (int) $badge->earned, self::number($badge->earned),
                $i === 0 ? 'accent' : 'ink'];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $s('card:top'), 'sub' => $s('card:top:sub'), 'note' => '', 'chart' => design::hbars($rows, 160)],
                ['title' => $s('card:weeks'), 'sub' => $s('card:weeks:sub'), 'note' => '',
                    'chart' => design::line($f->weeks, $f->labels, 170)],
            ],
        ]];
    }

    /**
     * One row per badge.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        global $DB;
        [$typesql, $params] = $DB->get_in_or_equal(self::types($filters), SQL_PARAMS_NAMED, 'type');
        $pass = $this->pass();
        $from = self::from_time($filters);
        $component = 'local_chronifycompliance';
        $title = fn(string $name) => new \lang_string('report:badges:col:' . $name, $component);
        return [
            'table' => dataset::TABLE_ITEM,
            'joins' => [],
            'where' => "{alias}.pass = :pass AND {alias}.type {$typesql}",
            'params' => $params + ['pass' => $pass],
            'columns' => [
                ['name' => 'badge', 'title' => $title('badge'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/badges/overview.php', 'param' => 'id', 'field' => '{alias}.badgeid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'type', 'title' => $title('type'), 'type' => self::TEXT, 'field' => '{alias}.type',
                    'format' => fn($v) => get_string('report:badges:kind:' . ((int) $v === 1 ? 'site' : 'course'), $component)],
                ['name' => 'period', 'title' => $title('period'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(1) FROM {" . dataset::TABLE . "} lcci WHERE lcci.pass = {$pass}
                                   AND lcci.badgeid = {alias}.badgeid AND lcci.dateissued >= {$from})"],
                ['name' => 'total', 'title' => $title('total'), 'type' => self::INT, 'field' => '{alias}.issued'],
                ['name' => 'last', 'title' => $title('last'), 'type' => self::INT, 'right' => true, 'field' => '{alias}.lastissued',
                    'format' => fn($v) => self::last_used((int) $v)],
                ['name' => 'criteria', 'title' => $title('criteria'), 'type' => self::TEXT, 'field' => '{alias}.criteria',
                    'format' => fn($v) => (string) $v],
            ],
            'sort' => ['period', SORT_DESC],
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
