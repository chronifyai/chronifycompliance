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
use local_chronifycompliance\local\scope;

/**
 * Filters of a report: period, category and course for the site reports; and for the reports about people (Course
 * progress, User access) search, show by course or category, several courses or categories, profile field values and
 * status. Reports offer only the filters their tables can answer.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class filters {
    /** @var int[] Periods offered, in days. */
    public const PERIODS = [7, 30, 90, 365];
    /** @var string[] Statuses of the User access report. */
    public const STATUSES = ['atrisk', 'notatrisk'];
    /** @var int Most values kept per filter. */
    private const MAX_VALUES = 200;
    /** @var int Report specific filters kept (x[name] in the address). */
    private const MAX_EXTRA = 10;
    /** @var int Default period. */
    public const DEFAULT_PERIOD = 30;

    /**
     * Constructor.
     *
     * @param int $period Days back from today, today included.
     * @param int $categoryid Course category, 0 for all.
     * @param int $courseid Course, 0 for all.
     * @param string $search Name or email, empty for everyone.
     * @param string $showby Show by course or category ('course' or 'category').
     * @param int[] $courses Courses (show by course), empty for all.
     * @param int[] $categories Course categories with their subcategories (show by category), empty for all.
     * @param array $profile Profile field values: field key => values; a person matches every field, any value.
     * @param string $status '', 'atrisk' or 'notatrisk'.
     * @param array $extra Report specific filters (name => value), for example the teacher of the Assignments report.
     */
    public function __construct(
        /** @var int Days. */
        public readonly int $period = self::DEFAULT_PERIOD,
        /** @var int Category id or 0. */
        public readonly int $categoryid = 0,
        /** @var int Course id or 0. */
        public readonly int $courseid = 0,
        /** @var string Name or email. */
        public readonly string $search = '',
        /** @var string course or category. */
        public readonly string $showby = 'course',
        /** @var int[] Courses. */
        public readonly array $courses = [],
        /** @var int[] Course categories. */
        public readonly array $categories = [],
        /** @var array Profile field key => values. */
        public readonly array $profile = [],
        /** @var string Status. */
        public readonly string $status = '',
        /** @var array Report specific filters: name => value. */
        public readonly array $extra = [],
    ) {
    }

    /**
     * From request or report parameters, keeping only valid values.
     *
     * @param array $values period, category, course, and the people and report specific filters.
     * @return self
     */
    public static function from_array(array $values): self {
        $period = (int) ($values['period'] ?? self::DEFAULT_PERIOD);
        $ids = fn($list) => array_slice(array_values(array_unique(array_filter(
            array_map('intval', (array) $list),
            fn($id) => $id > 0
        ))), 0, self::MAX_VALUES);
        $profile = [];
        $known = profile_fields::get_fields();
        foreach ((array) ($values['profile'] ?? []) as $field => $list) {
            if (!isset($known[$field])) {
                continue;
            }
            $list = array_values(array_unique(array_filter(array_map(
                fn($v) => \core_text::substr(trim(clean_param((string) $v, PARAM_TEXT)), 0, 100),
                (array) $list
            ), fn($v) => $v !== '')));
            $profile[$field] = array_slice($list, 0, self::MAX_VALUES);
        }
        ksort($profile);
        $status = (string) ($values['status'] ?? '');
        $extra = [];
        foreach ((array) ($values['extra'] ?? []) as $name => $value) {
            $name = clean_param((string) $name, PARAM_ALPHANUMEXT);
            $value = clean_param((string) $value, PARAM_ALPHANUMEXT);
            if ($name !== '' && $value !== '' && count($extra) < self::MAX_EXTRA) {
                $extra[$name] = \core_text::substr($value, 0, 100);
            }
        }
        ksort($extra);
        return new self(
            in_array($period, self::PERIODS, true) ? $period : self::DEFAULT_PERIOD,
            max(0, (int) ($values['category'] ?? 0)),
            max(0, (int) ($values['course'] ?? 0)),
            \core_text::substr(trim(clean_param((string) ($values['search'] ?? ''), PARAM_TEXT)), 0, 100),
            ($values['showby'] ?? '') === 'category' ? 'category' : 'course',
            $ids($values['courses'] ?? []),
            $ids($values['categories'] ?? []),
            $profile,
            in_array($status, self::STATUSES, true) ? $status : '',
            $extra,
        );
    }

    /**
     * Filters of the current request: the report form, links and template chips.
     *
     * @return self
     */
    public static function from_request(): self {
        $profile = [];
        $fields = optional_param_array('fields', [], PARAM_ALPHANUMEXT);
        $add = optional_param('addfield', '', PARAM_ALPHANUMEXT);
        if ($add !== '') {
            $fields[] = $add;
        }
        $remove = optional_param('removefield', '', PARAM_ALPHANUMEXT);
        foreach (array_keys(profile_fields::get_fields()) as $key) {
            $values = optional_param_array('pf_' . $key, [], PARAM_TEXT);
            if ($key !== $remove && ($values || in_array($key, $fields, true))) {
                $profile[$key] = $values;
            }
        }
        return self::from_array([
            'period' => optional_param('period', self::DEFAULT_PERIOD, PARAM_INT),
            'category' => optional_param('category', 0, PARAM_INT),
            'course' => optional_param('course', 0, PARAM_INT),
            'search' => optional_param('search', '', PARAM_TEXT),
            'showby' => optional_param('showby', '', PARAM_ALPHA),
            'courses' => optional_param_array('courses', [], PARAM_INT),
            'categories' => optional_param_array('categories', [], PARAM_INT),
            'profile' => $profile,
            'status' => optional_param('status', '', PARAM_ALPHA),
            'extra' => optional_param_array('x', [], PARAM_ALPHANUMEXT),
        ]);
    }

    /**
     * Request parameters that give these filters back (for links and forms), see from_request().
     *
     * @return array
     */
    public function to_params(): array {
        $params = ['period' => $this->period];
        foreach (['category' => $this->categoryid, 'course' => $this->courseid] as $name => $value) {
            if ($value) {
                $params[$name] = $value;
            }
        }
        foreach (['search' => $this->search, 'status' => $this->status] as $name => $value) {
            if ($value !== '') {
                $params[$name] = $value;
            }
        }
        if ($this->showby !== 'course') {
            $params['showby'] = $this->showby;
        }
        foreach (['courses' => $this->courses, 'categories' => $this->categories] as $name => $list) {
            foreach (array_values($list) as $i => $id) {
                $params["{$name}[{$i}]"] = $id;
            }
        }
        foreach ($this->extra as $name => $value) {
            $params["x[{$name}]"] = $value;
        }
        $i = 0;
        foreach ($this->profile as $key => $values) {
            $params['fields[' . $i++ . ']'] = $key;
            foreach (array_values($values) as $j => $value) {
                $params["pf_{$key}[{$j}]"] = $value;
            }
        }
        return $params;
    }

    /**
     * As parameters for links and the report table.
     *
     * @return array
     */
    public function to_array(): array {
        $values = ['period' => $this->period, 'category' => $this->categoryid, 'course' => $this->courseid];
        $more = ['search' => $this->search, 'showby' => $this->showby === 'course' ? '' : $this->showby,
            'courses' => $this->courses, 'categories' => $this->categories, 'profile' => $this->profile,
            'status' => $this->status, 'extra' => $this->extra];
        return $values + array_filter($more, fn($v) => $v !== '' && $v !== []);
    }

    /**
     * The filters of the reports about people only: what a template saves.
     *
     * @return array
     */
    public function get_people_filters(): array {
        return array_diff_key($this->to_array(), ['period' => 0, 'category' => 0, 'course' => 0]);
    }

    /**
     * Course condition of the reports about people: chosen courses, or courses in the chosen categories.
     *
     * @param string $column Course id column.
     * @return array [sql, params]
     */
    public function courses_sql(string $column): array {
        return self::within_scope($this->chosen_courses_sql($column), scope::for_user()->course_sql($column));
    }

    /**
     * The chosen courses or categories alone, without the person's scope.
     *
     * @param string $column
     * @return array [sql, params]
     */
    private function chosen_courses_sql(string $column): array {
        global $DB;
        if ($this->showby === 'course' && $this->courses) {
            [$insql, $params] = $DB->get_in_or_equal($this->courses, SQL_PARAMS_NAMED, 'fco');
            return ["{$column} {$insql}", $params];
        }
        if ($this->showby === 'category' && $this->categories) {
            $parts = [];
            $params = [];
            foreach (array_values($this->categories) as $i => $categoryid) {
                $category = \core_course_category::get($categoryid, IGNORE_MISSING, true);
                if ($category) {
                    $parts[] = "fcc.id = :fcat{$i} OR fcc.path LIKE :fpath{$i}";
                    $params["fcat{$i}"] = $categoryid;
                    $params["fpath{$i}"] = $category->path . '/%';
                }
            }
            if ($parts) {
                return ["{$column} IN (SELECT fc.id FROM {course} fc JOIN {course_categories} fcc ON fcc.id = fc.category
                                       WHERE " . implode(' OR ', $parts) . ')', $params];
            }
        }
        return ['1 = 1', []];
    }

    /**
     * Person condition of the reports about people: search and profile field values.
     *
     * @param string $column User id column.
     * @param int $pass Complete pass of the people dataset.
     * @return array [sql, params]
     */
    public function people_sql(string $column, int $pass): array {
        global $DB;
        [$scopesql, $params] = scope::for_user()->user_sql($column);
        $where = $scopesql === '1 = 1' ? [] : [$scopesql];
        if ($this->search !== '') {
            $like = '%' . $DB->sql_like_escape($this->search) . '%';
            $parts = [];
            foreach (['firstname', 'lastname', 'email'] as $i => $field) {
                $parts[] = $DB->sql_like("fu.{$field}", ":fsearch{$i}", false, false);
                $params["fsearch{$i}"] = $like;
            }
            $parts[] = $DB->sql_like($DB->sql_concat('fu.firstname', "' '", 'fu.lastname'), ':fsearchfull', false, false);
            $params['fsearchfull'] = $like;
            $where[] = "{$column} IN (SELECT fu.id FROM {user} fu WHERE " . implode(' OR ', $parts) . ')';
        }
        $i = 0;
        foreach ($this->profile as $field => $values) {
            if (!$values) {
                continue;
            }
            [$insql, $inparams] = $DB->get_in_or_equal($values, SQL_PARAMS_NAMED, "fpv{$i}_");
            $table = '{' . \local_chronifycompliance\data\datasets\people::TABLE_FIELDS . '}';
            $where[] = "{$column} IN (SELECT uf{$i}.userid FROM {$table} uf{$i}
                                       WHERE uf{$i}.pass = :fpass{$i} AND uf{$i}.field = :ffield{$i} AND uf{$i}.value {$insql})";
            $params += $inparams + ["fpass{$i}" => $pass, "ffield{$i}" => $field];
            $i++;
        }
        return [$where ? implode(' AND ', $where) : '1 = 1', $params];
    }

    /**
     * First day of the period, YYYYMMDD.
     *
     * @param int|null $now
     * @return int
     */
    public function get_from_day(?int $now = null): int {
        return dataset::day_of(($now ?? time()) - ($this->period - 1) * DAYSECS);
    }

    /**
     * SQL restricting a course id column to the chosen course or category.
     *
     * @param string $column Course id column.
     * @return array [sql, params]; sql is '1 = 1' without a course filter.
     */
    public function course_sql(string $column): array {
        return self::within_scope($this->chosen_course_sql($column), scope::for_user()->course_sql($column));
    }

    /**
     * The chosen course or category alone, without the person's scope.
     *
     * @param string $column
     * @return array [sql, params]
     */
    private function chosen_course_sql(string $column): array {
        if ($this->courseid) {
            return ["{$column} = :fcourse", ['fcourse' => $this->courseid]];
        }
        if ($this->categoryid) {
            $category = \core_course_category::get($this->categoryid, IGNORE_MISSING, true);
            if ($category) {
                return ["{$column} IN (SELECT fc.id FROM {course} fc JOIN {course_categories} fcc ON fcc.id = fc.category
                                       WHERE fcc.id = :fcat OR fcc.path LIKE :fcatpath)",
                    ['fcat' => $this->categoryid, 'fcatpath' => $category->path . '/%']];
            }
        }
        return ['1 = 1', []];
    }

    /**
     * A course condition limited to the person's scope.
     *
     * @param array $chosen [sql, params] of the filters
     * @param array $scope [sql, params] of the scope
     * @return array [sql, params]
     */
    public static function within_scope(array $chosen, array $scope): array {
        if ($scope[0] === '1 = 1') {
            return $chosen;
        }
        if ($chosen[0] === '1 = 1') {
            return $scope;
        }
        return ['(' . $chosen[0] . ') AND ' . $scope[0], $chosen[1] + $scope[1]];
    }
}
