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

use local_chronifycompliance\data\datasets\h5p as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * H5P content: what share of learners opens and finishes each H5P activity, and how they score. Built from the RepH5P
 * design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class h5p extends designed_report {
    /** @var int Content types in the chart. */
    private const TYPE_ROWS = 5;
    /** @var int Weeks in the chart. */
    private const WEEKS = 6;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'h5p';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 122;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'h5p';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepH5P';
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
     * The catalog watches the share finished.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'down'];
    }

    /**
     * Course or category, and content type.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $types = $DB->get_fieldset_sql(
            "SELECT DISTINCT ctype FROM {" . dataset::TABLE_ITEM . "} WHERE pass = :pass AND ctype IS NOT NULL ORDER BY ctype",
            ['pass' => $this->pass()]
        );
        $options = [['value' => '', 'label' => get_string('report:h5p:alltypes', $component)]];
        foreach ($types as $type) {
            $options[] = ['value' => (string) $type, 'label' => (string) $type];
        }
        return [
            design::scope_select($filters),
            ['name' => 'ctype', 'label' => get_string('report:h5p:ctype', $component),
                'options' => design::mark($options, self::extra($filters, 'ctype'))],
        ];
    }

    /**
     * Condition for the filters on a table with activityid and courseid.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$scope, $params] = design::scope_sql($filters, "{$alias}.courseid");
        $where = "{$alias}.pass = :pass AND {$scope}";
        $params['pass'] = $this->pass();
        if (($type = self::extra($filters, 'ctype')) !== '') {
            $where .= " AND {$alias}.activityid IN (SELECT ti.activityid FROM {" . dataset::TABLE_ITEM . "} ti
                                                    WHERE ti.pass = :tpass AND ti.ctype = :ctype)";
            $params += ['tpass' => $this->pass(), 'ctype' => $type];
        }
        return [$where, $params];
    }

    /**
     * Learners who opened and who finished, in a time window, optionally per content type.
     *
     * @param filters $filters
     * @param int $from
     * @param int $to
     * @param bool $bytype
     * @return \stdClass[]
     */
    private function pairs(filters $filters, int $from, int $to, bool $bytype = false): array {
        global $DB;
        [$where, $params] = $this->where($filters, 'a');
        $select = $bytype ? 'i.ctype' : "'all'";
        return $DB->get_records_sql(
            "SELECT {$select} AS grp, COUNT(1) AS opened, COALESCE(SUM(x.finished), 0) AS finished
               FROM (SELECT a.activityid, a.userid, MAX(a.finished) AS finished
                       FROM {" . dataset::TABLE . "} a
                      WHERE {$where} AND a.timemodified >= :from AND a.timemodified < :to
                   GROUP BY a.activityid, a.userid) x
               JOIN {" . dataset::TABLE_ITEM . "} i ON i.pass = :ipass AND i.activityid = x.activityid" .
            ($bytype ? ' GROUP BY i.ctype' : ''),
            $params + ['from' => $from, 'to' => $to, 'ipass' => $this->pass()]
        );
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
        $now = time() + 1;
        $from = self::from_time($filters);
        [$where, $params] = $this->where($filters, 'a');
        [$iwhere, $iparams] = $this->where($filters, 'i');
        $f = new \stdClass();
        $f->activities = $DB->count_records_sql("SELECT COUNT(1) FROM {" . dataset::TABLE_ITEM . "} i WHERE {$iwhere}", $iparams);
        $t = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT a.userid) AS people,
                    AVG(CASE WHEN a.scored = 1 THEN a.score END) AS score
               FROM {" . dataset::TABLE . "} a WHERE {$where} AND a.timemodified >= :from",
            $params + ['from' => $from]
        );
        $f->people = (int) $t->people;
        $f->score = $t->score;
        $now1 = current($this->pairs($filters, $from, $now));
        $before = current($this->pairs($filters, $from - $filters->period * DAYSECS, $from));
        $f->finished = $now1 && (int) $now1->opened ? $now1->finished / $now1->opened * 100 : null;
        $f->before = $before && (int) $before->opened ? $before->finished / $before->opened * 100 : null;
        $f->types = $this->pairs($filters, $from, $now, true);
        $f->weeks = [];
        $weeks = max(1, min(self::WEEKS, (int) ceil($filters->period / 7)));
        $start = usergetmidnight($now - ($weeks * 7 - 1) * DAYSECS, \core_date::get_server_timezone());
        for ($i = 0; $i < $weeks; $i++) {
            $wfrom = $start + $i * WEEKSECS;
            $f->weeks[] = [self::month_label($wfrom) . ' ' . userdate($wfrom, '%d', 99, false), $DB->count_records_sql(
                "SELECT COUNT(DISTINCT a.userid) FROM {" . dataset::TABLE . "} a
                  WHERE {$where} AND a.timemodified >= :wfrom AND a.timemodified < :wto",
                $params + ['wfrom' => $wfrom, 'wto' => $wfrom + WEEKSECS]
            )];
        }
        return $f;
    }

    /**
     * Headline: the share finished.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $f = $this->figures($filters);
        $component = 'local_chronifycompliance';
        if ($f->finished === null) {
            return get_string('report:h5p:headline:none', $component);
        }
        return get_string('report:h5p:headline', $component, (int) round($f->finished));
    }

    /**
     * Activities, opened by, finished, average score.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:h5p:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $sub = '';
        $tone = 'info';
        if ($f->finished !== null && $f->before !== null) {
            $points = (int) round($f->finished) - (int) round($f->before);
            $sub = $points === 0 ? $s('finished:same') : $s('finished:' . ($points > 0 ? 'up' : 'down'), abs($points));
            $tone = $points < 0 ? 'warn' : ($points > 0 ? 'ok' : 'info');
        }
        return [
            ['label' => $s('activities'), 'value' => self::number($f->activities), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('opened'), 'value' => self::number($f->people), 'sub' => $s('opened:sub'), 'tone' => 'info'],
            ['label' => $s('finished'), 'value' => $f->finished === null ? '-' : (int) round($f->finished) . '%', 'sub' => $sub,
                'tone' => $tone],
            ['label' => $s('score'), 'value' => $f->score === null ? '-' : (int) round($f->score) . '%', 'sub' => '',
                'tone' => 'info'],
        ];
    }

    /**
     * Finished by content type, and learners per week.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:h5p:' . $id, 'local_chronifycompliance', $a);
        $f = $this->figures($filters);
        $types = array_filter($f->types, fn($t) => (int) $t->opened > 0);
        uasort($types, fn($a, $b) => (int) $b->opened <=> (int) $a->opened);
        $types = array_slice($types, 0, self::TYPE_ROWS, true);
        $shares = [];
        foreach ($types as $t) {
            $shares[] = [$t->grp === null || $t->grp === '' ? $s('unknowntype') : (string) $t->grp,
                (int) round($t->finished / $t->opened * 100)];
        }
        usort($shares, fn($a, $b) => $a[1] <=> $b[1]);
        $rows = [];
        $last = count($shares) - 1;
        foreach ($shares as $i => [$name, $pct]) {
            $tone = $i === 0 && $pct < 50 ? 'warn' : ($i === $last && $last > 0 ? 'accent' : 'ink');
            $rows[] = [$name, $pct, $pct . '%', $tone];
        }
        $cols = [];
        foreach ($f->weeks as $i => [$label, $learners]) {
            $cols[] = [$label, $learners, $i === count($f->weeks) - 1 ? 'accent' : 'ink'];
        }
        return [[
            'ratio' => '3fr 2fr',
            'cards' => [
                ['title' => $s('card:types'), 'sub' => $s('card:types:sub'), 'note' => '', 'chart' => design::hbars($rows, 150)],
                ['title' => $s('card:weeks'), 'sub' => $s('card:weeks:sub'), 'note' => '', 'chart' => design::columns($cols, 170)],
            ],
        ]];
    }

    /**
     * One row per H5P activity.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $pass = $this->pass();
        $from = self::from_time($filters);
        $attempts = "FROM {" . dataset::TABLE . "} lcca WHERE lcca.pass = {$pass} AND lcca.activityid = {alias}.activityid
                       AND lcca.timemodified >= {$from}";
        $title = fn(string $name) => new \lang_string('report:h5p:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE_ITEM,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => $where . " AND EXISTS (SELECT 1 {$attempts})",
            'params' => $params,
            'columns' => [
                ['name' => 'activity', 'title' => $title('activity'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/mod/h5pactivity/view.php', 'param' => 'id', 'field' => '{alias}.cmid'],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'ctype', 'title' => $title('ctype'), 'type' => self::TEXT, 'field' => '{alias}.ctype',
                    'format' => fn($v) => (string) $v],
                ['name' => 'opened', 'title' => $title('opened'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(DISTINCT lcca.userid) {$attempts})"],
                ['name' => 'finished', 'title' => $title('finished'), 'type' => self::PERCENT,
                    'field' => "(SELECT 100.0 * COUNT(DISTINCT CASE WHEN lcca.finished = 1 THEN lcca.userid END)
                                       / COUNT(DISTINCT lcca.userid) {$attempts})"],
                ['name' => 'score', 'title' => $title('score'), 'type' => self::PERCENT,
                    'field' => "(SELECT AVG(CASE WHEN lcca.scored = 1 THEN lcca.score END) {$attempts})"],
                self::time_column('time', 'report:h5p:col:time', self::cm_time_sql('{alias}.cmid')),
            ],
            'sort' => ['finished', SORT_ASC],
        ];
    }
}
