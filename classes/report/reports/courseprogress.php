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
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\data\datasets\usertime;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\risk_score;

/**
 * Course progress: where each learner stands in each course, with the risk score of stalling. One row per active
 * enrolment, from the progress dataset; filtered by course or category, profile fields and search.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class courseprogress extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'courseprogress';
    }

    /**
     * Second in the list, after Active users.
     *
     * @return int
     */
    public function get_order(): int {
        return 12;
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
        return ['index' => 3, 'bad' => 'up'];
    }

    /**
     * Filled by the progress dataset.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'progress';
    }

    /**
     * People filters with the course list; no period.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['people', 'courses', 'pace'];
    }

    /**
     * Condition on the progress table for the filters.
     *
     * @param filters $filters
     * @param string $alias
     * @return array [sql, params]
     */
    private function where(filters $filters, string $alias): array {
        [$courses, $cparams] = $filters->courses_sql("{$alias}.courseid");
        [$people, $pparams] = $filters->people_sql("{$alias}.userid", dataset::get_complete_pass('people'));
        $where = "{$alias}.pass = :ppass AND {$courses} AND {$people}";
        $pace = (string) ($filters->extra['pace'] ?? '');
        if (in_array($pace, [usertime::PACE_FAST, usertime::PACE_ONTIME, usertime::PACE_SLOW], true)) {
            $where .= ' AND ' . self::pace_sql($alias) . " = '{$pace}'";
        }
        return [$where, ['ppass' => $this->pass()] + $cparams + $pparams];
    }

    /**
     * Time of a progress row in the course, from the usertime dataset.
     *
     * @param string $alias Alias of the progress table.
     * @param string $column seconds or estseconds.
     * @return string
     */
    private static function time_sql(string $alias, string $column = 'seconds'): string {
        $pass = (int) dataset::get_complete_pass('usertime');
        return "(SELECT ut.{$column} FROM {" . usertime::TABLE . "} ut
                  WHERE ut.pass = {$pass} AND ut.userid = {$alias}.userid AND ut.courseid = {$alias}.courseid)";
    }

    /**
     * Usual time of the course of a progress row.
     *
     * @param string $alias Alias of the progress table.
     * @param string $column mediancompleted or completers.
     * @return string
     */
    private static function usual_sql(string $alias, string $column): string {
        $pass = (int) dataset::get_complete_pass('usertime');
        return "(SELECT uc.{$column} FROM {" . usertime::TABLE_COURSE . "} uc
                  WHERE uc.pass = {$pass} AND uc.courseid = {$alias}.courseid)";
    }

    /**
     * Pace of a progress row, as SQL.
     *
     * @param string $alias Alias of the progress table.
     * @return string
     */
    private static function pace_sql(string $alias): string {
        return usertime::pace_sql(
            self::time_sql($alias),
            "{$alias}.timecompleted",
            self::usual_sql($alias, 'mediancompleted'),
            self::usual_sql($alias, 'completers')
        );
    }

    /**
     * Time in the course with its pace tag.
     *
     * @param mixed $value Seconds.
     * @param \stdClass $row
     * @return string HTML.
     */
    public static function time_with_pace($value, \stdClass $row): string {
        $html = s(self::active_time((int) $value, (int) ($row->timeest ?? 0)));
        if ($value === null) {
            // No time recorded at all: no pace either.
            return $html;
        }
        $pace = usertime::pace(
            (int) $value,
            (int) ($row->timedone ?? 0) > 0,
            (int) ($row->timeusual ?? 0),
            (int) ($row->timecompleters ?? 0)
        );
        if ($pace !== '') {
            $label = get_string('time:pace:' . $pace, 'local_chronifycompliance');
            $html .= ' ' . \html_writer::span($label, 'lcc-pace lcc-pace-' . $pace);
        }
        return $html;
    }

    /**
     * Counts of the filtered enrolments.
     *
     * @param filters $filters
     * @return \stdClass total, completed, inprogress, notstarted, highrisk
     */
    private function counts(filters $filters): \stdClass {
        global $DB;
        [$where, $params] = $this->where($filters, 'p');
        $high = (new risk_score())->get('risk_band_high');
        return $DB->get_record_sql(
            "SELECT COUNT(1) AS total,
                    COALESCE(SUM(CASE WHEN p.timecompleted > 0 THEN 1 ELSE 0 END), 0) AS completed,
                    COALESCE(SUM(CASE WHEN p.timecompleted = 0 AND (p.lastaccess > 0 OR p.done > 0) THEN 1 ELSE 0 END), 0)
                        AS inprogress,
                    COALESCE(SUM(CASE WHEN p.timecompleted = 0 AND p.lastaccess = 0 AND p.done = 0 THEN 1 ELSE 0 END), 0)
                        AS notstarted,
                    COALESCE(SUM(CASE WHEN p.risk >= :high THEN 1 ELSE 0 END), 0) AS highrisk
               FROM {" . progress::TABLE . "} p
              WHERE {$where}",
            $params + ['high' => $high]
        );
    }

    /**
     * Completed, in progress, not started, high risk.
     *
     * @param filters $filters
     * @return array
     */
    public function get_headlines(filters $filters): array {
        $c = $this->counts($filters);
        $label = fn($key) => get_string('report:courseprogress:' . $key, 'local_chronifycompliance');
        return [
            ['label' => $label('completed'), 'value' => self::number($c->completed), 'tone' => 'good'],
            ['label' => $label('inprogress'), 'value' => self::number($c->inprogress)],
            ['label' => $label('notstarted'), 'value' => self::number($c->notstarted)],
            ['label' => $label('highrisk'), 'value' => self::number($c->highrisk), 'tone' => 'bad'],
        ];
    }

    /**
     * Headline: how many enrolments are at high risk.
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
            'report:courseprogress:headline',
            'local_chronifycompliance',
            (object) ['high' => self::number($c->highrisk), 'total' => self::number($c->total)]
        );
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
     * One row per enrolment: person, profile fields filtered by, course, progress, risk, dates.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        [$where, $params] = $this->where($filters, '{alias}');
        $title = fn(string $name) => new \lang_string('report:courseprogress:col:' . $name, 'local_chronifycompliance');
        $high = (new risk_score())->get('risk_band_high');
        $columns = array_merge(
            [self::person_column('{alias}.userid')],
            self::profile_columns($filters, '{alias}.userid'),
            [
                self::course_column('{alias}.courseid', 'lccc'),
                ['name' => 'progress', 'title' => $title('progress'), 'type' => self::PROGRESS, 'field' => '{alias}.progress'],
                ['name' => 'risk', 'title' => $title('risk'), 'type' => self::RISK, 'field' => '{alias}.risk'],
                ['name' => 'reasons', 'title' => $title('reasons'), 'type' => self::TEXT, 'field' => '{alias}.reasons',
                    'sortable' => false, 'extra' => ['riskparts' => '{alias}.parts', 'riskdismissed' => '{alias}.dismissed',
                        'riskvalue' => '{alias}.risk', 'riskdone' => '{alias}.timecompleted'],
                    'format' => fn($v, $row) => self::reasons_text($v, $row)],
                ['name' => 'finishby', 'title' => $title('finishby'), 'type' => self::INT, 'field' => '{alias}.finishby',
                    'extra' => ['finishdone' => '{alias}.timecompleted'],
                    'format' => fn($v, $row) => self::finish_text((int) $v, (int) ($row->finishdone ?? 0))],
                ['name' => 'time', 'title' => $title('time'), 'type' => self::INT, 'field' => self::time_sql('{alias}'),
                    'extra' => ['timeest' => self::time_sql('{alias}', 'estseconds'), 'timedone' => '{alias}.timecompleted',
                        'timeusual' => self::usual_sql('{alias}', 'mediancompleted'),
                        'timecompleters' => self::usual_sql('{alias}', 'completers')],
                    'formathtml' => fn($v, $row) => self::time_with_pace($v, $row)],
                ['name' => 'enrolled', 'title' => $title('enrolled'), 'type' => self::DATE, 'field' => '{alias}.timeenrolled'],
                ['name' => 'completed', 'title' => $title('completed'), 'type' => self::DATE,
                    'field' => '{alias}.timecompleted'],
            ]
        );
        return [
            'table' => progress::TABLE,
            'joins' => ['JOIN {user} lccu ON lccu.id = {alias}.userid', 'JOIN {course} lccc ON lccc.id = {alias}.courseid'],
            'where' => $where,
            'params' => $params,
            'columns' => $columns,
            'sort' => ['person', SORT_ASC],
            'rowclass' => "CASE WHEN {alias}.timecompleted > 0 THEN 'lcc-row-done'
                                WHEN {alias}.risk >= {$high} THEN 'lcc-row-risk' ELSE '' END",
        ];
    }

    /**
     * Why the risk score is what it is, in words: the top reasons for Watch and At risk, or Dismissed.
     *
     * @param string|null $reasons Comma separated reason codes.
     * @param \stdClass $row With riskparts, riskdismissed, riskvalue and riskdone.
     * @return string
     */
    public static function reasons_text(?string $reasons, \stdClass $row): string {
        if ((int) ($row->riskdone ?? 0) > 0) {
            return '';
        }
        if ((int) ($row->riskdismissed ?? 0)) {
            return get_string('report:courseprogress:dismissed', 'local_chronifycompliance');
        }
        if ((new risk_score())->band((int) ($row->riskvalue ?? 0)) === risk_score::LOW) {
            return '';
        }
        $parts = risk_score::decode($row->riskparts ?? null);
        $out = [];
        foreach (array_filter(explode(',', (string) $reasons)) as $code) {
            $out[] = \local_chronifycompliance\course\risk_explain::reason($code, $parts[$code]['facts'] ?? []);
        }
        return implode('; ', $out);
    }

    /**
     * Finish by: the date at the learner's own pace, Not at this pace, or nothing when done or unknown.
     *
     * @param int $finishby Time, -1 beyond two years, 0 unknown.
     * @param int $done Time completed.
     * @return string
     */
    public static function finish_text(int $finishby, int $done): string {
        if ($done > 0 || $finishby === 0) {
            return '';
        }
        if ($finishby === -1) {
            return get_string('coursereport:lr:nopace', 'local_chronifycompliance');
        }
        return userdate($finishby, get_string('strftimedate', 'langconfig'));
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
