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

use local_chronifycompliance\data\datasets\forums as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Forums: busy forums, posts with no reply, and how long replies take. Built from the RepForums design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forums extends designed_report {
    /** @var string[] Forum types in the dropdown, in Moodle's order. */
    private const TYPES = ['general', 'news', 'qanda', 'blog', 'single', 'eachuser'];

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'forums';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 120;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'forums';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepForums';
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
     * The catalog watches posts with no reply.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * Forum type chosen, or ''.
     *
     * @param filters $filters
     * @return string
     */
    private static function type(filters $filters): string {
        $type = self::extra($filters, 'type');
        return in_array($type, self::TYPES, true) ? $type : '';
    }

    /**
     * Course or category, and forum type.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        $component = 'local_chronifycompliance';
        $options = [['value' => '', 'label' => get_string('report:forums:alltypes', $component)]];
        foreach (self::TYPES as $type) {
            $options[] = ['value' => $type, 'label' => get_string('report:forums:type:' . $type, $component)];
        }
        return [
            design::scope_select($filters),
            ['name' => 'type', 'label' => get_string('report:forums:type', $component),
                'options' => design::mark($options, self::type($filters))],
        ];
    }

    /**
     * Condition on posts for the filters.
     *
     * @param filters $filters
     * @return array [sql, params] for the alias p.
     */
    private function where(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, 'p.courseid');
        $where = "p.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        if ($type = self::type($filters)) {
            $where .= " AND p.forumid IN (SELECT fi.forumid FROM {" . dataset::TABLE_ITEM . "} fi
                                         WHERE fi.pass = :ipass AND fi.type = :type)";
            $params += ['ipass' => $this->pass(), 'type' => $type];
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
        [$where, $params] = $this->where($filters);
        $table = '{' . dataset::TABLE . '}';
        $now = time();
        $from = self::from_time($filters);
        $before = $from - $filters->period * DAYSECS;
        $noreply = "p.forumid NOT IN (SELECT fn.forumid FROM {" . dataset::TABLE_ITEM . "} fn
                                       WHERE fn.pass = :npass AND fn.type = 'news')";
        $f = $DB->get_record_sql(
            "SELECT COUNT(1) AS posts, COALESCE(SUM(p.isstart), 0) AS started
               FROM {$table} p WHERE {$where} AND p.created >= :from",
            $params + ['from' => $from]
        );
        $f->postsbefore = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$table} p WHERE {$where} AND p.created >= :before AND p.created < :to",
            $params + ['before' => $before, 'to' => $from]
        );
        $f->noreply = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$table} p
              WHERE {$where} AND {$noreply} AND p.isstart = 1 AND p.replytime = 0 AND p.created >= :from AND p.created < :old",
            $params + ['npass' => $this->pass(), 'from' => $from, 'old' => $now - dataset::NO_REPLY]
        );
        $f->noreplybefore = $DB->count_records_sql(
            "SELECT COUNT(1) FROM {$table} p
              WHERE {$where} AND {$noreply} AND p.isstart = 1 AND p.created >= :before AND p.created < :old
                AND (p.replytime = 0 OR p.created + p.replytime > :to)",
            $params + ['npass' => $this->pass(), 'before' => $before, 'old' => $from - dataset::NO_REPLY, 'to' => $from]
        );
        $f->median = self::median(
            'p.replytime',
            "FROM {$table} p WHERE {$where} AND p.isstart = 1 AND p.replytime > 0 AND p.created >= :from",
            $params + ['from' => $from]
        );
        $bucket = "FLOOR((p.created - {$from}) / " . DAYSECS . ")";
        $days = $DB->get_records_sql_menu(
            "SELECT {$bucket} AS day, COUNT(1) FROM {$table} p WHERE {$where} AND p.created >= :from GROUP BY {$bucket}",
            $params + ['from' => $from]
        );
        $f->days = $days;
        $f->from = $from;
        return $f;
    }

    /**
     * Headline: posts with no reply.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if (!(int) $f->posts) {
            return get_string('report:forums:headline:none', $component);
        }
        if (!(int) $f->noreply) {
            return get_string('report:forums:headline:allreplied', $component);
        }
        return get_string('report:forums:headline', $component, self::number($f->noreply));
    }

    /**
     * Posts, discussions started, no reply after 3 days, median time to first reply.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:forums:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $sub = '';
        if ((int) $f->postsbefore > 0) {
            $pct = (int) round(((int) $f->posts - (int) $f->postsbefore) / (int) $f->postsbefore * 100);
            $sub = $pct === 0 ? $s('posts:same') : $s('posts:' . ($pct > 0 ? 'up' : 'down'), abs($pct));
        }
        $nosub = '';
        if ((int) $f->noreply !== (int) $f->noreplybefore) {
            $way = (int) $f->noreply > (int) $f->noreplybefore ? 'up' : 'down';
            $nosub = $s('noreply:' . $way, self::number($f->noreplybefore));
        }
        return [
            ['label' => $s('posts'), 'value' => self::number($f->posts), 'sub' => $sub, 'tone' => 'info'],
            ['label' => $s('started'), 'value' => self::number($f->started), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('noreply'), 'value' => self::number($f->noreply), 'sub' => $nosub, 'tone' => 'crit'],
            ['label' => $s('median'), 'value' => $f->median === null ? '-' : self::duration_text((int) round($f->median)),
                'sub' => '', 'tone' => 'info'],
        ];
    }

    /**
     * Posts per day.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:forums:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $values = [];
        for ($i = 0; $i < $filters->period; $i++) {
            $values[] = (int) ($f->days[$i] ?? 0);
        }
        return [[
            'ratio' => null,
            'cards' => [[
                'title' => $s('card:days'),
                'sub' => $s('card:days:sub'),
                'note' => '',
                'chart' => design::line($values, self::day_ticks($f->from, $filters->period), 180),
            ]],
        ]];
    }

    /**
     * One row per forum with posts in the period.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$scope, $params] = design::scope_sql($filters, 'lccf.courseid');
        $where = "{alias}.pass = :pass AND {alias}.period = :period AND {$scope}";
        $params += ['pass' => $this->pass(), 'period' => $filters->period];
        if ($type = self::type($filters)) {
            $where .= ' AND lccf.type = :type';
            $params['type'] = $type;
        }
        $title = fn(string $name) => new \lang_string('report:forums:col:' . $name, 'local_chronifycompliance');
        $fromday = \local_chronifycompliance\local\timetrack::day(self::from_time($filters));
        return [
            'table' => dataset::TABLE_FORUM,
            'joins' => [
                'JOIN {' . dataset::TABLE_ITEM . '} lccf ON lccf.pass = {alias}.pass AND lccf.forumid = {alias}.forumid',
                'LEFT JOIN {course} lccc ON lccc.id = lccf.courseid',
            ],
            'where' => $where,
            'params' => $params,
            'columns' => [
                ['name' => 'forum', 'title' => $title('forum'), 'type' => self::TEXT, 'field' => 'lccf.name',
                    'link' => ['url' => '/mod/forum/view.php', 'param' => 'id', 'field' => 'lccf.cmid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'posts', 'title' => $title('posts'), 'type' => self::INT, 'field' => '{alias}.posts'],
                ['name' => 'noreply', 'title' => $title('noreply'), 'type' => self::INT, 'field' => '{alias}.noreply'],
                ['name' => 'median', 'title' => $title('median'), 'type' => self::INT, 'right' => true,
                    'field' => '{alias}.medianreply', 'format' => fn($v) => (int) $v ? self::duration_text((int) $v) : ''],
                ['name' => 'hours', 'title' => $title('hours'), 'type' => self::INT,
                    'field' => self::time_sum_sql("td.cmid = lccf.cmid AND td.day >= {$fromday}"),
                    'format' => fn($v) => self::number(round((int) $v / HOURSECS))],
                ['name' => 'last', 'title' => $title('last'), 'type' => self::INT, 'right' => true, 'field' => '{alias}.lastpost',
                    'format' => fn($v) => self::ago((int) $v)],
            ],
            'sort' => ['noreply', SORT_DESC],
        ];
    }
}
