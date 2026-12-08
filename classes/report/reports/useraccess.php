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
use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\risk_score;

/**
 * User access: who logs in, who stopped and who never started. One row per account, from the people dataset; at risk
 * means never logged in, or no access for the days set in the settings (default 30).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class useraccess extends base_report {
    /** @var int Days that count as active for the figure above the table. */
    private const ACTIVE_DAYS = 30;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'useraccess';
    }

    /**
     * Third in the list, after Course progress.
     *
     * @return int
     */
    public function get_order(): int {
        return 14;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_LEARNERS;
    }

    /**
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 0, 'bad' => 'up'];
    }

    /**
     * Filled by the people dataset.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'people';
    }

    /**
     * People filters with the status; no period, no courses.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['people', 'status'];
    }

    /**
     * Last access before which someone is at risk.
     *
     * @return int
     */
    private static function cutoff(): int {
        return time() - (new risk_score())->get('access_risk_days') * DAYSECS;
    }

    /**
     * Condition on the people table for the filters.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$people, $params] = $filters->people_sql("{$alias}.userid", $this->pass());
        $where = "{$alias}.pass = :upass AND {$people}";
        $params['upass'] = $this->pass();
        if ($filters->status === 'atrisk') {
            $where .= " AND {$alias}.lastaccess < :ucut";
            $params['ucut'] = self::cutoff();
        } else if ($filters->status === 'notatrisk') {
            $where .= " AND {$alias}.lastaccess >= :ucut";
            $params['ucut'] = self::cutoff();
        }
        return [$where, $params];
    }

    /**
     * Counts of the filtered people.
     *
     * @param filters $filters
     * @return \stdClass total, atrisk, never, active
     */
    private function counts(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $this->where($filters, 'p');
        return $DB->get_record_sql(
            "SELECT COUNT(1) AS total,
                    COALESCE(SUM(CASE WHEN p.lastaccess < :cut THEN 1 ELSE 0 END), 0) AS atrisk,
                    COALESCE(SUM(CASE WHEN p.lastaccess = 0 THEN 1 ELSE 0 END), 0) AS never,
                    COALESCE(SUM(CASE WHEN p.lastaccess >= :active THEN 1 ELSE 0 END), 0) AS active
               FROM {" . people::TABLE . "} p
              WHERE {$where}",
            $params + ['cut' => self::cutoff(), 'active' => time() - self::ACTIVE_DAYS * DAYSECS]
        );
    }

    /**
     * At risk, never logged in, active in the last 30 days.
     *
     * @param filters $filters
     * @return array
     */
    public function get_headlines(filters $filters): array {
        $c = $this->counts($filters);
        $label = fn($key) => get_string('report:useraccess:' . $key, 'local_chronifycompliance');
        return [
            ['label' => $label('atrisk'), 'value' => self::number($c->atrisk), 'tone' => 'bad'],
            ['label' => $label('never'), 'value' => self::number($c->never)],
            ['label' => $label('active'), 'value' => self::number($c->active), 'tone' => 'good'],
        ];
    }

    /**
     * Headline: how many people are at risk.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $c = $this->counts($filters);
        if (!(int) $c->total) {
            return null;
        }
        return get_string(
            'report:useraccess:headline',
            'local_chronifycompliance',
            (object) ['atrisk' => self::number($c->atrisk), 'total' => self::number($c->total)]
        );
    }

    /**
     * What at risk means, with the days from the settings.
     *
     * @return string
     */
    public function get_description(): string {
        return get_string('report:useraccess:desc', 'local_chronifycompliance', (new risk_score())->get('access_risk_days'));
    }

    /**
     * No chart: the table is the report.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        return null;
    }

    /**
     * One row per account: person, profile fields filtered by, courses, dates, days since access, status.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $title = fn(string $name) => new \lang_string('report:useraccess:col:' . $name, 'local_chronifycompliance');
        $now = time();
        $cut = self::cutoff();
        $columns = array_merge(
            [self::person_column('{alias}.userid')],
            self::profile_columns($filters, '{alias}.userid'),
            [
                ['name' => 'courses', 'title' => $title('courses'), 'type' => self::INT, 'field' => '{alias}.courses'],
                ['name' => 'time', 'title' => $title('time'), 'type' => self::INT, 'field' => self::site_time_sql('seconds'),
                    'extra' => ['timeest' => self::site_time_sql('estseconds')],
                    'format' => fn($v, $row) => self::active_time((int) $v, (int) ($row->timeest ?? 0))],
                ['name' => 'reasons', 'title' => $title('reasons'), 'type' => self::TEXT, 'field' => '{alias}.userid',
                    'sortable' => false, 'format' => fn($v) => self::top_risk((int) $v)->reasons],
                ['name' => 'finishby', 'title' => $title('finishby'), 'type' => self::INT, 'field' => '{alias}.userid',
                    'sortable' => false, 'format' => fn($v) => self::top_risk((int) $v)->finishby],
                ['name' => 'created', 'title' => $title('created'), 'type' => self::DATE, 'field' => '{alias}.timecreated'],
                ['name' => 'lastaccess', 'title' => $title('lastaccess'), 'type' => self::ACCESS,
                    'field' => '{alias}.lastaccess'],
                ['name' => 'dayssince', 'title' => $title('dayssince'), 'type' => self::INT,
                    'field' => "CASE WHEN {alias}.lastaccess > 0 THEN FLOOR(({$now} - {alias}.lastaccess) / 86400) END"],
                ['name' => 'status', 'title' => $title('status'), 'type' => self::STATUS,
                    'field' => "CASE WHEN {alias}.lastaccess < {$cut} THEN 1 ELSE 0 END"],
            ]
        );
        return [
            'table' => people::TABLE,
            'joins' => ['JOIN {user} lccu ON lccu.id = {alias}.userid'],
            'where' => $where,
            'params' => $params,
            'columns' => $columns,
            'sort' => ['person', SORT_ASC],
            'rowclass' => "CASE WHEN {alias}.lastaccess < {$cut} THEN 'lcc-row-risk' ELSE '' END",
        ];
    }

    /**
     * A person's highest risk unfinished course, within what the viewer may see: its reasons and the
     * latest Finish by of their unfinished courses. One small read per row shown, by pass and userid.
     *
     * @param int $userid
     * @return \stdClass reasons, finishby (both text)
     */
    public static function top_risk(int $userid): \stdClass {
        global $DB;
        static $cache = [];
        if (isset($cache[$userid])) {
            return $cache[$userid];
        }
        if (count($cache) > 1000) {
            $cache = [];
        }
        [$scope, $params] = \local_chronifycompliance\local\scope::for_user()->course_sql('p.courseid');
        $params += ['pass' => (int) dataset::get_complete_pass('progress'), 'userid' => $userid];
        $rows = $DB->get_records_sql(
            "SELECT p.id, p.courseid, p.risk, p.reasons, p.parts, p.dismissed, p.finishby
               FROM {" . \local_chronifycompliance\data\datasets\progress::TABLE . "} p
              WHERE p.pass = :pass AND p.userid = :userid AND p.timecompleted = 0 AND {$scope}",
            $params
        );
        $top = null;
        $finish = 0;
        foreach ($rows as $row) {
            if (!(int) $row->dismissed && $row->risk !== null && (!$top || (int) $row->risk > (int) $top->risk)) {
                $top = $row;
            }
            $f = (int) $row->finishby;
            $finish = ($f === -1 || $finish === -1) ? -1 : max($finish, $f);
        }
        $out = (object) [
            'reasons' => $top ? courseprogress::reasons_text(
                $top->reasons,
                (object) ['riskparts' => $top->parts, 'riskvalue' => $top->risk]
            ) : '',
            'finishby' => courseprogress::finish_text($finish, 0),
        ];
        return $cache[$userid] = $out;
    }

    /**
     * A person's time on the site in the last 30 days, from the usertime dataset.
     *
     * @param string $column seconds or estseconds.
     * @return string
     */
    private static function site_time_sql(string $column): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('usertime');
        return "COALESCE((SELECT ut.{$column} FROM {" . \local_chronifycompliance\data\datasets\usertime::TABLE_USER . "} ut
                           WHERE ut.pass = {$pass} AND ut.userid = {alias}.userid), 0)";
    }

    /**
     * Program managers, teachers and advisors, each cut to what they cover.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [\local_chronifycompliance\local\scope::COURSES, \local_chronifycompliance\local\scope::PEOPLE];
    }
}
