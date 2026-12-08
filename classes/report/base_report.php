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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\refresher;

/**
 * A ready report. Every report has the same layout: title, data age with Refresh now, filters, two to four
 * headline numbers, one chart, then the detail table (Report Builder, with its exports). Everything is read from the
 * plugin's own tables, filled by one dataset.
 *
 * The detail table is described as data (get_table()); the system report report_table builds it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base_report {
    /** @var string Tile tag: learners and their progress. */
    public const TAG_LEARNERS = 'learners';
    /** @var string Tile tag: courses and their content. */
    public const TAG_COURSES = 'courses';
    /** @var string Tile tag: the site and its capacity. */
    public const TAG_SITE = 'site';
    /** @var string Tile tag: sign ins and security. */
    public const TAG_SECURITY = 'security';
    /** @var string Tile tag: assignments, grades, quizzes and questions. */
    public const TAG_ASSESSMENT = 'assessment';
    /** @var string Tile tag: forums, H5P, feedback and messages. */
    public const TAG_ENGAGEMENT = 'engagement';
    /** @var string Tile tag: required training and overdue renewals. */
    public const TAG_COMPLIANCE = 'compliance';
    /** @var string Tag: course design. */
    public const TAG_DESIGN = 'design';

    /** @var string Column type: whole number. */
    public const INT = 'int';
    /** @var string Column type: text. */
    public const TEXT = 'text';
    /** @var string Column type: day as YYYYMMDD. */
    public const DAY = 'day';
    /** @var string Column type: unix time. */
    public const TIME = 'time';
    /** @var string Column type: bytes. */
    public const BYTES = 'bytes';
    /** @var string Column type: percentage (0 to 100). */
    public const PERCENT = 'percent';
    /** @var string Column type: seconds. */
    public const SECONDS = 'seconds';
    /** @var string Column type: 1 or 0, shown as Yes or No. */
    public const YESNO = 'yesno';
    /** @var string Column type: course id, shown as its name with a link (extra field fullname). */
    public const COURSE = 'course';
    /** @var string Column type: enrolment or other plugin name (component as frankenstyle prefix in extra). */
    public const PLUGIN = 'plugin';
    /** @var string Column type: a person, name and email (extras firstname, lastname, email). */
    public const PERSON = 'person';
    /** @var string Column type: progress 0 to 100, Completed at 100. */
    public const PROGRESS = 'progress';
    /** @var string Column type: risk score with its band. */
    public const RISK = 'risk';
    /** @var string Column type: a profile field value (column key 'profilekey'). */
    public const PROFILE = 'profile';
    /** @var string Column type: last access, Never logged in when 0. */
    public const ACCESS = 'access';
    /** @var string Column type: at risk (1) or not (0). */
    public const STATUS = 'status';
    /** @var string Column type: a date without time, unix time. */
    public const DATE = 'date';

    /**
     * Report id, [a-z]+.
     *
     * @return string
     */
    abstract public function get_id(): string;

    /**
     * Position in the list of reports.
     *
     * @return int
     */
    abstract public function get_order(): int;

    /**
     * Dataset that fills the report's tables.
     *
     * @return string
     */
    abstract public function get_dataset(): string;

    /**
     * Headline numbers, two to four.
     *
     * @param filters $filters
     * @return array[] Each with label and value (formatted).
     */
    abstract public function get_headlines(filters $filters): array;

    /**
     * The one chart of the report.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    abstract public function get_chart(filters $filters): ?\core\chart_base;

    /**
     * The detail table.
     *
     * @param filters $filters
     * @return array With table (plugin table), joins (SQL with {alias} for the main table), where (SQL with {alias}),
     *     params, columns (each: name, title, field (SQL with {alias}), type, sortable, extra (more fields the
     *     format needs: name => SQL)) and sort (column name, SORT_ASC or SORT_DESC).
     */
    abstract public function get_table(filters $filters): array;

    /**
     * Extra sections under the chart, for reports that have them.
     *
     * @param filters $filters
     * @return array|null Template data of the extra sections, or null.
     */
    public function get_extras(filters $filters): ?array {
        return null;
    }

    /**
     * A sentence that leads the page in place of the report name, for reports that have one.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        return null;
    }

    /**
     * Daily values drawn as the plugin's own trend chart, in place of get_chart().
     *
     * @param filters $filters
     * @return array|null ['title' => string, 'note' => string, 'label' => series name, 'days' => [day => value]], or null.
     */
    public function get_trend(filters $filters): ?array {
        return null;
    }

    /**
     * Change from the period before, as figure template data.
     *
     * @param float $now
     * @param float $before
     * @return array ['change' => string|null, 'direction' => up, down or same]
     */
    public static function change(float $now, float $before): array {
        $component = 'local_chronifycompliance';
        if ($before <= 0) {
            return ['change' => null, 'direction' => 'same'];
        }
        $pct = (int) round(($now - $before) / $before * 100);
        if ($pct === 0) {
            return ['change' => get_string('report:change:same', $component), 'direction' => 'same'];
        }
        $direction = $pct > 0 ? 'up' : 'down';
        return ['change' => get_string('report:change:' . $direction, $component, abs($pct)), 'direction' => $direction];
    }

    /**
     * Whether the page shows the detail table (it is exported either way).
     *
     * @return bool
     */
    public function show_table(): bool {
        return true;
    }

    /**
     * Filters the report offers: period, category, course.
     *
     * @return string[]
     */
    public function get_filters(): array {
        return ['period'];
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('report:' . $this->get_id() . ':name', 'local_chronifycompliance');
    }

    /**
     * One line saying what the report answers.
     *
     * @return string
     */
    public function get_description(): string {
        return get_string('report:' . $this->get_id() . ':desc', 'local_chronifycompliance');
    }

    /**
     * The question the report answers, shown on its tile in the catalog.
     *
     * @return string
     */
    public function get_question(): string {
        return get_string('report:' . $this->get_id() . ':question', 'local_chronifycompliance');
    }

    /**
     * Active time for tables: minutes under an hour, else hours with one decimal, and est. when most of it is an
     * estimate from clicks.
     *
     * @param int|null $seconds
     * @param int $estseconds Seconds that are estimates.
     * @return string Empty for no value.
     */
    public static function active_time(?int $seconds, int $estseconds = 0): string {
        if ($seconds === null) {
            return '';
        }
        $component = 'local_chronifycompliance';
        $text = $seconds < HOURSECS
            ? get_string('time:minutes', $component, (int) round($seconds / MINSECS))
            : get_string('time:hours', $component, self::number($seconds / HOURSECS, 1));
        if ($estseconds > 0 && $estseconds * 2 > $seconds) {
            $text = get_string('time:est', $component, $text);
        }
        return $text;
    }

    /**
     * Median measured time per person in an activity, from the cmtime dataset.
     *
     * @param string $cmid Course module id column.
     * @return string
     */
    protected static function cm_time_sql(string $cmid): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('cmtime');
        return "(SELECT tc.median FROM {" . \local_chronifycompliance\data\datasets\cmtime::TABLE . "} tc
                  WHERE tc.pass = {$pass} AND tc.cmid = {$cmid})";
    }

    /**
     * Measured seconds from the daily totals of time tracking.
     *
     * @param string $where Condition on the alias td, with columns or numbers only.
     * @return string
     */
    protected static function time_sum_sql(string $where): string {
        return "(SELECT COALESCE(SUM(td.seconds), 0) FROM {" . \local_chronifycompliance\local\timetrack::TABLE_DAY . "} td
                  WHERE {$where})";
    }

    /**
     * Column of time from a usual or median value: empty when there is none.
     *
     * @param string $name
     * @param string $title String id.
     * @param string $field
     * @return array
     */
    protected static function time_column(string $name, string $title, string $field): array {
        return ['name' => $name, 'title' => new \lang_string($title, 'local_chronifycompliance'), 'type' => self::INT,
            'right' => true, 'field' => $field, 'format' => fn($v) => (int) $v > 0 ? self::active_time((int) $v) : ''];
    }

    /**
     * Limited views that may open the report: scope::COURSES (program managers and teachers, cut to their courses)
     * and scope::PEOPLE (advisors, cut to their people). Leaders see every report. Reports about the site as a whole
     * return none.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [\local_chronifycompliance\local\scope::COURSES];
    }

    /**
     * Whether a person may open the report: the site, or a limited view the report is made for.
     *
     * @param \local_chronifycompliance\local\scope|null $scope Current user when null.
     * @return bool
     */
    public function allowed(?\local_chronifycompliance\local\scope $scope = null): bool {
        $scope ??= \local_chronifycompliance\local\scope::for_user();
        if ($scope->site) {
            return true;
        }
        $roles = $this->get_roles();
        return ($scope->covers_courses() && in_array(\local_chronifycompliance\local\scope::COURSES, $roles, true))
            || ($scope->people && in_array(\local_chronifycompliance\local\scope::PEOPLE, $roles, true));
    }

    /**
     * The person's scope on a table with a course and a user column.
     *
     * @param string $alias Table alias.
     * @return array [sql, params]
     */
    protected static function scope_where(string $alias): array {
        $scope = \local_chronifycompliance\local\scope::for_user();
        return filters::within_scope($scope->course_sql("{$alias}.courseid"), $scope->user_sql("{$alias}.userid"));
    }

    /**
     * Whether the report can be shown on this site, for example when the plugin it reads is installed.
     *
     * @return bool
     */
    public function is_available(): bool {
        return true;
    }

    /**
     * Tag on the report's tile in the catalog: one of the TAG_* constants.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_LEARNERS;
    }

    /**
     * The headline the catalog watches: its value is shown on the report's tile and compared with the value a week
     * before to decide whether the report needs a look.
     *
     * @return array|null ['index' => position in get_headlines(), 'bad' => 'up' or 'down', the direction worth a look],
     *     or null to show the first headline and never ask for a look.
     */
    public function get_watch(): ?array {
        return null;
    }

    /**
     * Whether the dataset finished its first load (before that the report shows the first load in progress).
     *
     * @return bool
     */
    public function is_ready(): bool {
        $state = refresher::get_state($this->get_dataset());
        return $state && (int) $state->timefinished > 0;
    }

    /**
     * Format a number with the language's thousands separator, for headlines, tables and settings.
     *
     * @param int|float $value
     * @param int $decimals
     * @return string
     */
    public static function number($value, int $decimals = 0): string {
        $sep = get_string('thousandssep', 'langconfig');
        $point = get_string('decsep', 'langconfig');
        return number_format((float) $value, $decimals, $point, $sep);
    }

    /**
     * Label of a day for charts.
     *
     * @param int $day YYYYMMDD.
     * @return string
     */
    public static function day_label(int $day): string {
        $date = \DateTime::createFromFormat('Ymd', (string) $day, \core_date::get_server_timezone_object());
        return $date ? userdate($date->getTimestamp(), get_string('strftimedateshort', 'langconfig')) : (string) $day;
    }

    /**
     * Course column of a table whose course id is in a field, with the course name joined.
     *
     * @param string $field SQL of the course id.
     * @param string $alias Alias of the joined course table.
     * @return array Column description.
     */
    protected static function course_column(string $field, string $alias): array {
        return ['name' => 'course', 'title' => new \lang_string('course'), 'field' => $field, 'type' => self::COURSE,
            'extra' => ['coursename' => "{$alias}.fullname"]];
    }

    /**
     * Course of an aggregated row, for charts: the course name or "Outside courses".
     *
     * @param int $courseid
     * @param string|null $name
     * @return string
     */
    protected static function course_label(int $courseid, ?string $name): string {
        if ($courseid <= 0 || $courseid === (int) SITEID || $name === null) {
            return get_string('reports:outsidecourses', 'local_chronifycompliance');
        }
        return format_string($name, true, ['context' => \context_system::instance()]);
    }

    /**
     * Unix time at the start of the first day of the period.
     *
     * @param filters $filters
     * @return int
     */
    protected static function from_time(filters $filters): int {
        return usergetmidnight(time() - ($filters->period - 1) * DAYSECS, \core_date::get_server_timezone());
    }

    /**
     * Person column: name and email, sorted by last name. Needs the user table joined as lccu.
     *
     * @param string $field User id column.
     * @return array
     */
    protected static function person_column(string $field): array {
        return ['name' => 'person', 'title' => new \lang_string('reports:col:person', 'local_chronifycompliance'),
            'field' => $field, 'type' => self::PERSON, 'sortfields' => ['lccu.lastname', 'lccu.firstname'],
            'extra' => ['firstname' => 'lccu.firstname', 'lastname' => 'lccu.lastname', 'email' => 'lccu.email']];
    }

    /**
     * One column for each profile field the filters name.
     *
     * @param filters $filters
     * @param string $userfield User id column.
     * @return array
     */
    protected static function profile_columns(filters $filters, string $userfield): array {
        $known = profile_fields::get_fields();
        $pass = dataset::get_complete_pass('people');
        $table = '{' . \local_chronifycompliance\data\datasets\people::TABLE_FIELDS . '}';
        $columns = [];
        $i = 0;
        foreach (array_keys($filters->profile) as $key) {
            if (!isset($known[$key]) || !preg_match('/^[a-z0-9_]+$/i', $key)) {
                continue;
            }
            $columns[] = ['name' => 'pf' . $i++, 'type' => self::PROFILE,
                'title' => new \lang_string('reports:col:profile', 'local_chronifycompliance', $known[$key]['label']),
                'profilekey' => $key,
                'field' => "(SELECT MAX(lccpf.value) FROM {$table} lccpf
                              WHERE lccpf.pass = {$pass} AND lccpf.userid = {$userfield} AND lccpf.field = '{$key}')"];
        }
        return $columns;
    }

    /**
     * Pass of a snapshot dataset to read.
     *
     * @return int
     */
    protected function pass(): int {
        return dataset::get_complete_pass($this->get_dataset());
    }
}
