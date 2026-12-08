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
use local_chronifycompliance\data\datasets\competencies as ratings;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Competencies: proficient, in progress or not started, by person and by framework. Built from the RepCompetencies
 * design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competencies extends designed_report {
    /** @var int People a competency needs before it can be among those with the fewest proficient. */
    public const MIN_PEOPLE = 5;
    /** @var int Days back for the change of the proficient share. */
    private const CHANGE_DAYS = 30;
    /** @var int Rows of each card. */
    private const CARD_ROWS = 3;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'competencies';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 38;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'competencies';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepCompetencies';
    }

    /**
     * The catalog watches the proficient share.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'down'];
    }

    /**
     * Ratings are about today: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Framework and learning plan.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $frameworks = $DB->get_records_sql_menu(
            "SELECT frameworkid, MAX(framework) FROM {" . ratings::TABLE_ITEM . "} WHERE pass = :pass GROUP BY frameworkid",
            ['pass' => $this->pass()]
        );
        \core_collator::asort($frameworks);
        $options = [['value' => '', 'label' => get_string('report:competencies:allframeworks', $component)]];
        foreach ($frameworks as $id => $name) {
            $options[] = ['value' => (string) $id, 'label' => self::course_text($name)];
        }
        $plans = $DB->get_records_sql_menu(
            "SELECT t.id, t.shortname FROM {competency_template} t
              WHERE t.id IN (SELECT DISTINCT templateid FROM {" . ratings::TABLE . "} WHERE pass = :pass AND templateid > 0)",
            ['pass' => $this->pass()]
        );
        \core_collator::asort($plans);
        $planoptions = [['value' => '', 'label' => get_string('report:competencies:allplans', $component)]];
        foreach ($plans as $id => $name) {
            $planoptions[] = ['value' => (string) $id, 'label' => self::course_text($name)];
        }
        return [
            ['name' => 'framework', 'label' => get_string('report:competencies:framework', $component),
                'options' => design::mark($options, self::extra($filters, 'framework'))],
            ['name' => 'plan', 'label' => get_string('report:competencies:plan', $component),
                'options' => design::mark($planoptions, self::extra($filters, 'plan'))],
        ];
    }

    /**
     * Condition on ratings for the filters.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        $where = "{$alias}.pass = :pass";
        $params = ['pass' => $this->pass()];
        if (($framework = (int) self::extra($filters, 'framework')) > 0) {
            $where .= " AND {$alias}.frameworkid = :framework";
            $params['framework'] = $framework;
        }
        if (($plan = (int) self::extra($filters, 'plan')) > 0) {
            $where .= " AND {$alias}.templateid = :plan";
            $params['plan'] = $plan;
        }
        return [$where, $params];
    }

    /**
     * Ratings by state, grouped by a column.
     *
     * @param filters $filters
     * @param string $group Column of the ratings table, or '' for one total.
     * @return \stdClass[]
     */
    private function states(filters $filters, string $group = ''): array {
        return $this->once('states' . $group, $filters, fn() => $this->compute_states($filters, $group));
    }

    /**
     * Work out the ratings by state.
     *
     * @param filters $filters
     * @param string $group
     * @return \stdClass[]
     */
    private function compute_states(filters $filters, string $group): array {
        global $DB;
        [$where, $params] = $this->where($filters, 'r');
        $select = $group ? "r.{$group} AS grp, " : '1 AS grp, ';
        return $DB->get_records_sql(
            "SELECT {$select} COUNT(1) AS n, COUNT(DISTINCT r.userid) AS people,
                    COALESCE(SUM(CASE WHEN r.state = 2 THEN 1 ELSE 0 END), 0) AS proficient,
                    COALESCE(SUM(CASE WHEN r.state = 1 THEN 1 ELSE 0 END), 0) AS progress,
                    COALESCE(SUM(CASE WHEN r.state = 0 THEN 1 ELSE 0 END), 0) AS notstarted
               FROM {" . ratings::TABLE . "} r WHERE {$where}" . ($group ? " GROUP BY r.{$group}" : ''),
            $params
        );
    }

    /**
     * Headline: the proficient share.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $t = current($this->states($filters));
        $component = 'local_chronifycompliance';
        if (!$t || !(int) $t->n) {
            return get_string('report:competencies:headline:none', $component);
        }
        return get_string('report:competencies:headline', $component, (int) round($t->proficient / $t->n * 100));
    }

    /**
     * Frameworks, competencies, proficient, not started.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        global $DB;
        $s = fn($id, $a = null) => get_string('report:competencies:' . $id, 'local_chronifycompliance', $a);
        $t = current($this->states($filters));
        $n = $t ? (int) $t->n : 0;
        [$where, $params] = $this->where($filters, 'r');
        $items = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT r.frameworkid) AS frameworks, COUNT(DISTINCT r.competencyid) AS competencies
               FROM {" . ratings::TABLE . "} r WHERE {$where}",
            $params
        );
        $proficient = $n ? $t->proficient / $n * 100 : null;
        $sub = '';
        $tone = 'info';
        if ($proficient !== null && !self::extra($filters, 'framework') && !self::extra($filters, 'plan')) {
            $day = $DB->get_field_sql(
                "SELECT MAX(day) FROM {" . dataset::TABLE_SUM . "} WHERE dataset = :dataset AND day <= :day",
                ['dataset' => 'competencies', 'day' => dataset::day_of(time() - self::CHANGE_DAYS * DAYSECS)]
            );
            $then = $day ? $DB->get_records_menu(
                dataset::TABLE_SUM,
                ['dataset' => 'competencies', 'day' => $day],
                '',
                'metric, value'
            ) : [];
            if (!empty($then['ratings'])) {
                $points = (int) round($proficient) - (int) round($then['proficient'] / $then['ratings'] * 100);
                $sub = $points === 0 ? $s('proficient:same') : $s('proficient:' . ($points > 0 ? 'up' : 'down'), abs($points));
                $tone = $points > 0 ? 'ok' : ($points < 0 ? 'warn' : 'info');
            }
        }
        return [
            ['label' => $s('frameworks'), 'value' => self::number($items->frameworks), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('competencies'), 'value' => self::number($items->competencies), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('proficient'), 'value' => $proficient === null ? '-' : (int) round($proficient) . '%', 'sub' => $sub,
                'tone' => $tone],
            ['label' => $s('notstarted'), 'value' => $n ? (int) round($t->notstarted / $n * 100) . '%' : '-',
                'sub' => $s('notstarted:sub'), 'tone' => 'warn'],
        ];
    }

    /**
     * By framework, and competencies with the fewest proficient.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        global $DB;
        $s = fn($id, $a = null) => get_string('report:competencies:' . $id, 'local_chronifycompliance', $a);
        $names = $DB->get_records(ratings::TABLE_ITEM, ['pass' => $this->pass()], '', 'competencyid, frameworkid, name, framework');
        $frameworks = [];
        foreach ($names as $item) {
            $frameworks[$item->frameworkid] = $item->framework;
        }
        $parts = fn($r) => [(int) $r->proficient, (int) $r->progress, (int) $r->notstarted];
        $byframework = $this->states($filters, 'frameworkid');
        uasort($byframework, fn($a, $b) => (int) $b->n <=> (int) $a->n);
        $rows = [];
        foreach (array_slice($byframework, 0, self::CARD_ROWS, true) as $id => $r) {
            $rows[] = [self::course_text($frameworks[$id] ?? ''), $parts($r)];
        }
        $bycomp = array_filter($this->states($filters, 'competencyid'), fn($r) => (int) $r->people >= self::MIN_PEOPLE);
        uasort($bycomp, fn($a, $b) => ($a->proficient / $a->n) <=> ($b->proficient / $b->n) ?: (int) $b->n <=> (int) $a->n);
        $low = [];
        foreach (array_slice($bycomp, 0, self::CARD_ROWS, true) as $id => $r) {
            $low[] = [self::course_text($names[$id]->name ?? ''), $parts($r)];
        }
        $legend = [[$s('state:proficient'), 'ink'], [$s('state:progress'), 'accent'], [$s('state:notstarted'), 'pale']];
        return [
            ['ratio' => null, 'cards' => [['title' => $s('card:frameworks'), 'sub' => $s('card:frameworks:sub'), 'note' => '',
                'chart' => design::stack($rows, $legend)]]],
            ['ratio' => null, 'cards' => [['title' => $s('card:fewest'), 'sub' => $s('card:fewest:sub'), 'note' => '',
                'chart' => design::stack($low, $legend)]]],
        ];
    }

    /**
     * One row per competency.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $pass = $this->pass();
        $where = '{alias}.pass = :pass';
        $params = ['pass' => $pass];
        $sub = "FROM {" . ratings::TABLE . "} lccr WHERE lccr.pass = {$pass} AND lccr.competencyid = {alias}.competencyid";
        if (($framework = (int) self::extra($filters, 'framework')) > 0) {
            $where .= ' AND {alias}.frameworkid = :framework';
            $params['framework'] = $framework;
        }
        if (($plan = (int) self::extra($filters, 'plan')) > 0) {
            $sub .= " AND lccr.templateid = {$plan}";
            $where .= " AND EXISTS (SELECT 1 {$sub})";
        }
        $share = fn(int $state) => "(SELECT 100.0 * SUM(CASE WHEN lccr.state = {$state} THEN 1 ELSE 0 END) / COUNT(1) {$sub})";
        $title = fn(string $name) => new \lang_string('report:competencies:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => ratings::TABLE_ITEM,
            'joins' => [],
            'where' => $where,
            'params' => $params,
            'columns' => [
                ['name' => 'competency', 'title' => $title('competency'), 'type' => self::TEXT, 'field' => '{alias}.name',
                    'link' => ['url' => '/admin/tool/lp/competencies.php', 'param' => 'competencyframeworkid',
                        'field' => '{alias}.frameworkid', 'params' => ['pagecontextid' => \context_system::instance()->id]],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'framework', 'title' => $title('framework'), 'type' => self::TEXT, 'field' => '{alias}.framework',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'people', 'title' => $title('people'), 'type' => self::INT,
                    'field' => "(SELECT COUNT(DISTINCT lccr.userid) {$sub})"],
                ['name' => 'proficient', 'title' => $title('proficient'), 'type' => self::PERCENT,
                    'field' => $share(ratings::PROFICIENT)],
                ['name' => 'progress', 'title' => $title('progress'), 'type' => self::PERCENT,
                    'field' => $share(ratings::IN_PROGRESS)],
                ['name' => 'notstarted', 'title' => $title('notstarted'), 'type' => self::PERCENT,
                    'field' => $share(ratings::NOT_STARTED)],
            ],
            'sort' => ['proficient', SORT_ASC],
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
