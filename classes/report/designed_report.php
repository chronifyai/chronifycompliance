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

namespace local_chronifycompliance\report;

/**
 * A report laid out exactly as its design board (dev/design/boards): headline sentence, period and dropdown filters,
 * four numbers, one or two rows of cards with the board's charts, and a sortable table with pages. The page is drawn
 * by the template local_chronifycompliance/report_designed from get_view(); the table and its exports come from
 * get_table() like every other report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class designed_report extends base_report {
    /** @var array Values worked out once per page, see once(). */
    private array $once = [];

    /**
     * Name of the design board this report is built from, for the design check (dev/design-check.py).
     *
     * @return string For example RepAssignments.
     */
    abstract public function get_board(): string;

    /**
     * The four numbers under the filters.
     *
     * @param filters $filters
     * @return array[] Each: label, value, sub (small line under the value, may be empty), tone (info, ok, warn, crit).
     */
    abstract public function get_numbers(filters $filters): array;

    /**
     * Rows of cards between the numbers and the table.
     *
     * @param filters $filters
     * @return array[] Each row: ratio (CSS grid columns for two cards, null for one) and cards; each card: title, sub,
     *     note and chart (one of the design::* charts).
     */
    abstract public function get_cards(filters $filters): array;

    /**
     * The dropdown filters after the period.
     *
     * @param filters $filters
     * @return array[] Each: name (x[name] in the address), label, options (value, label).
     */
    public function get_selects(filters $filters): array {
        return [];
    }

    /**
     * Whether the report has the period control.
     *
     * @return bool
     */
    public function has_period(): bool {
        return true;
    }

    /**
     * The four numbers as headlines, for the catalog and the summaries.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        return array_map(fn($n) => ['label' => $n['label'], 'value' => $n['value']], $this->get_numbers($filters));
    }

    /**
     * Designed reports draw their own charts.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        return null;
    }

    /**
     * Whether the page shows the standard table under the cards (downloads always use it).
     *
     * @return bool
     */
    public function has_table(): bool {
        return true;
    }

    /**
     * A panel of its own above the cards, when the report has one.
     *
     * @param filters $filters
     * @return array|null [template, context]
     */
    public function get_lead_panel(filters $filters): ?array {
        return null;
    }

    /**
     * The first chart of the cards as the tile chart in the catalog: a line, bars or a stack.
     *
     * @param filters $filters
     * @return array|null ['type' => line, bar or stack, 'values' => float[]]
     */
    public function get_tile_chart(filters $filters): ?array {
        foreach ($this->get_cards($filters) as $row) {
            foreach ($row['cards'] as $card) {
                $chart = $card['chart'] ?? [];
                if (!empty($chart['line'])) {
                    return ['type' => 'line', 'values' => $chart['line']['values']];
                }
                if (!empty($chart['columns'])) {
                    return ['type' => 'bar', 'values' => array_column($chart['columns']['cols'], 'raw')];
                }
                if (!empty($chart['hbars'])) {
                    return ['type' => 'bar', 'values' => array_column($chart['hbars']['rows'], 'raw')];
                }
            }
        }
        return null;
    }

    /**
     * Filters offered, for the summaries and templates: the period when the report has one.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return $this->has_period() ? ['period'] : [];
    }

    /**
     * Value of a report specific filter.
     *
     * @param filters $filters
     * @param string $name
     * @param string $default
     * @return string
     */
    protected static function extra(filters $filters, string $name, string $default = ''): string {
        return (string) ($filters->extra[$name] ?? $default);
    }

    /**
     * Number with a unit, for example 16 days.
     *
     * @param int|float $value
     * @param string $unit day, hour or minute.
     * @param int $decimals
     * @return string
     */
    public static function amount($value, string $unit, int $decimals = 0): string {
        $a = self::number(round((float) $value, $decimals), $decimals);
        return get_string('design:unit:' . $unit . ((float) $value == 1.0 ? '' : 's'), 'local_chronifycompliance', $a);
    }

    /**
     * Median of an expression over the rows of a query, read with two small queries (no median function is portable).
     *
     * @param string $expr SQL of the value.
     * @param string $from FROM and WHERE of the query.
     * @param array $params
     * @return float|null Null when there are no rows.
     */
    protected static function median(string $expr, string $from, array $params): ?float {
        global $DB;
        $n = (int) $DB->count_records_sql("SELECT COUNT(1) {$from}", $params);
        if (!$n) {
            return null;
        }
        $rs = $DB->get_recordset_sql("SELECT {$expr} AS v {$from} ORDER BY {$expr}", $params, intdiv($n - 1, 2), 2 - $n % 2);
        $values = [];
        foreach ($rs as $r) {
            $values[] = (float) $r->v;
        }
        $rs->close();
        return $values ? array_sum($values) / count($values) : null;
    }

    /**
     * Name of a person for charts and tables.
     *
     * @param \stdClass|null $user With the name fields.
     * @return string
     */
    protected static function person_name(?\stdClass $user): string {
        if (!$user) {
            return '';
        }
        return fullname((object) ['firstname' => $user->firstname ?? '', 'lastname' => $user->lastname ?? '',
            'firstnamephonetic' => '', 'lastnamephonetic' => '', 'middlename' => '', 'alternatename' => '']);
    }

    /**
     * Course name for tables, as plain text.
     *
     * @param string|null $name
     * @return string
     */
    protected static function course_text(?string $name): string {
        return $name === null ? '' : format_string($name, true, ['context' => \context_system::instance()]);
    }
    /**
     * Last used: today, yesterday, never, or the date.
     *
     * @param int $time
     * @return string
     */
    public static function last_used(int $time): string {
        $component = 'local_chronifycompliance';
        if ($time <= 0) {
            return get_string('design:never', $component);
        }
        $today = usergetmidnight(time());
        if ($time >= $today) {
            return get_string('design:today', $component);
        }
        if ($time >= $today - DAYSECS) {
            return get_string('design:yesterday', $component);
        }
        return self::short_date($time);
    }

    /**
     * A date as on the board, for example 2 Mar 2026.
     *
     * @param int $time
     * @return string
     */
    public static function short_date(int $time): string {
        return $time > 0 ? userdate($time, get_string('design:dateformat', 'local_chronifycompliance')) : '';
    }

    /**
     * Short month label for charts, for example JAN.
     *
     * @param int $time
     * @return string
     */
    public static function month_label(int $time): string {
        return \core_text::strtoupper(\core_text::substr(userdate($time, '%B'), 0, 3));
    }

    /**
     * Five day labels spread over a run of days, for example NOV 03, for line charts.
     *
     * @param int $from Midnight of the first day.
     * @param int $days
     * @return string[]
     */
    public static function day_ticks(int $from, int $days): array {
        $labels = [];
        $count = min(5, max(2, $days));
        for ($i = 0; $i < $count; $i++) {
            $time = $from + (int) round($i * ($days - 1) / ($count - 1)) * DAYSECS;
            $labels[] = self::month_label($time) . ' ' . userdate($time, '%d', 99, false);
        }
        return $labels;
    }

    /**
     * Values per day of a run of days from rows keyed by midnight.
     *
     * @param int $from Midnight of the first day.
     * @param int $days
     * @param array $byday Midnight => value.
     * @return float[]
     */
    public static function per_day(int $from, int $days, array $byday): array {
        $values = [];
        $tz = \core_date::get_server_timezone();
        for ($i = 0; $i < $days; $i++) {
            $day = usergetmidnight($from + $i * DAYSECS + 2 * HOURSECS, $tz);
            $values[] = (float) ($byday[$day] ?? 0);
        }
        return $values;
    }

    /**
     * A length of time in plain words: minutes under an hour, hours under two days, else days.
     *
     * @param int $seconds
     * @return string
     */
    public static function duration_text(int $seconds): string {
        if ($seconds < HOURSECS) {
            return self::amount(max(1, round($seconds / MINSECS)), 'minute');
        }
        if ($seconds < 2 * DAYSECS) {
            return self::amount(round($seconds / HOURSECS), 'hour');
        }
        return self::amount(round($seconds / DAYSECS), 'day');
    }

    /**
     * When something last happened: minutes or hours ago today, Yesterday, or the date.
     *
     * @param int $time
     * @return string
     */
    public static function ago(int $time): string {
        if ($time <= 0) {
            return get_string('design:never', 'local_chronifycompliance');
        }
        $seconds = time() - $time;
        if ($seconds >= 0 && $seconds < 12 * HOURSECS) {
            return get_string('design:ago', 'local_chronifycompliance', self::duration_text(max(MINSECS, $seconds)));
        }
        return self::last_used($time);
    }

    /**
     * The profile field dropdown (the field chosen on the Renewal periods page), or null without such a field.
     *
     * @param filters $filters
     * @return array|null
     */
    protected static function field_select(filters $filters): ?array {
        $component = 'local_chronifycompliance';
        $field = \local_chronifycompliance\report\reports\certifications::field();
        if (!$field) {
            return null;
        }
        $a = ['field' => $field['label']];
        $values = [['value' => '', 'label' => get_string('report:certifications:fieldall', $component, $a)]];
        $pass = \local_chronifycompliance\data\dataset::get_complete_pass('people');
        $list = array_slice(profile_fields::get_values($field['key'], $pass), 0, 200, true);
        foreach ($list as $value => $label) {
            $values[] = ['value' => (string) $value, 'label' => get_string(
                'report:certifications:fieldvalue',
                $component,
                $a + ['value' => html_entity_decode(strip_tags($label), ENT_QUOTES)]
            )];
        }
        return ['name' => 'field', 'label' => get_string('report:certifications:field', $component),
            'options' => design::mark($values, self::extra($filters, 'field'))];
    }

    /**
     * Condition for the profile field dropdown on a user id column.
     *
     * @param filters $filters
     * @param string $column User id column.
     * @return array [sql, params]
     */
    protected static function field_sql(filters $filters, string $column): array {
        $value = self::extra($filters, 'field');
        $field = \local_chronifycompliance\report\reports\certifications::field();
        if ($value === '' || !$field) {
            return ['1 = 1', []];
        }
        return ["EXISTS (SELECT 1 FROM {" . \local_chronifycompliance\data\datasets\people::TABLE_FIELDS . "} fpf
                          WHERE fpf.pass = :fppass AND fpf.userid = {$column} AND fpf.field = :fpfield AND fpf.value = :fpvalue)",
            ['fppass' => \local_chronifycompliance\data\dataset::get_complete_pass('people'), 'fpfield' => $field['key'],
                'fpvalue' => $value]];
    }

    /**
     * A person's time in a course, from the usertime dataset.
     *
     * @param string $user User id column.
     * @param string $course Course id column.
     * @param string $column seconds or estseconds.
     * @return string
     */
    protected static function person_time_sql(string $user, string $course, string $column = 'seconds'): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('usertime');
        return "(SELECT ut.{$column} FROM {" . \local_chronifycompliance\data\datasets\usertime::TABLE . "} ut
                  WHERE ut.pass = {$pass} AND ut.userid = {$user} AND ut.courseid = {$course})";
    }

    /**
     * A usual time of a course, from the usertime dataset.
     *
     * @param string $column mediancompleted or medianstopped.
     * @param string $course Course id column.
     * @return string
     */
    protected static function usual_time_sql(string $column, string $course): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('usertime');
        return "(SELECT uc.{$column} FROM {" . \local_chronifycompliance\data\datasets\usertime::TABLE_COURSE . "} uc
                  WHERE uc.pass = {$pass} AND uc.courseid = {$course})";
    }

    /**
     * Column of a person's time in a course.
     *
     * @param string $title
     * @param string $user User id column.
     * @param string $course Course id column.
     * @return array
     */
    protected static function person_time_column(string $title, string $user, string $course): array {
        return ['name' => 'time', 'title' => new \lang_string($title, 'local_chronifycompliance'), 'type' => self::INT,
            'right' => true, 'field' => self::person_time_sql($user, $course),
            'extra' => ['timeest' => self::person_time_sql($user, $course, 'estseconds'), 'timecourse' => $course],
            // No time in a course shows as 0 min; a certificate not tied to a course shows nothing.
            'format' => fn($v, $row) => (int) ($row->timecourse ?? 0) <= 0 ? ''
                : self::active_time((int) $v, (int) ($row->timeest ?? 0))];
    }

    /**
     * Site totals a dataset recorded on the latest day at least some days ago, for "since last week".
     *
     * @param string $datasetid
     * @param int $days
     * @return array Metric => value, empty when there is no day that old.
     */
    protected static function totals_before(string $datasetid, int $days): array {
        global $DB;
        $table = \local_chronifycompliance\data\dataset::TABLE_SUM;
        $day = $DB->get_field_sql(
            "SELECT MAX(day) FROM {" . $table . "} WHERE dataset = :dataset AND day <= :day",
            ['dataset' => $datasetid, 'day' => \local_chronifycompliance\data\dataset::day_of(time() - $days * DAYSECS)]
        );
        return $day ? array_map('intval', $DB->get_records_menu(
            $table,
            ['dataset' => $datasetid, 'day' => $day],
            '',
            'metric, value'
        )) : [];
    }

    /**
     * A change in a count as the small line under a number: up, down or the same, with its tone.
     *
     * @param int $now
     * @param int|null $before Null when there is nothing to compare with.
     * @param string $upbad Tone when the count went up (crit when more is worse, ok when more is better).
     * @return array [sub, tone]
     */
    protected static function count_change(int $now, ?int $before, string $upbad = 'crit'): array {
        $component = 'local_chronifycompliance';
        if ($before === null) {
            return ['', 'info'];
        }
        $diff = $now - $before;
        if ($diff === 0) {
            return [get_string('design:change:same', $component), 'info'];
        }
        $downtone = $upbad === 'crit' ? 'ok' : 'warn';
        return [get_string('design:change:' . ($diff > 0 ? 'up' : 'down'), $component, self::number(abs($diff))),
            $diff > 0 ? $upbad : $downtone];
    }

    /**
     * Work out something once per page: the headline, numbers and cards of a report share their figures.
     *
     * @param string $name What is worked out.
     * @param filters $filters
     * @param callable $compute Returns the value.
     * @return mixed
     */
    protected function once(string $name, filters $filters, callable $compute): mixed {
        if (PHPUNIT_TEST) {
            // Reports are kept between tests, and a pass can start in the same second as the one before.
            return $compute();
        }
        $key = $name . '|' . $this->pass() . '|' . json_encode($filters->to_array());
        if (!array_key_exists($key, $this->once)) {
            $this->once[$key] = $compute();
        }
        return $this->once[$key];
    }
}
