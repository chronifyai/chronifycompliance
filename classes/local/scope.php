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

namespace local_chronifycompliance\local;

/**
 * What a person may see: the whole site, or the courses and people their role covers.
 *
 * Leaders hold viewsitereport and see the site. Program managers hold viewcategoryreport on their categories,
 * teachers viewcoursereport on their courses, and advisors viewadvisees on the people they are assigned to (the
 * Moodle mentor role, given in each person's user context) or share an advisor cohort with. Every page, report and
 * answer of a limited person is cut down to that.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope {
    /** @var string The whole site. */
    public const SITE = 'site';
    /** @var string Program manager: categories. */
    public const CATEGORIES = 'categories';
    /** @var string Teacher: courses. */
    public const COURSES = 'courses';
    /** @var string Advisor: people. */
    public const PEOPLE = 'people';
    /** @var string Setting: cohorts whose advisors cover the other members. */
    public const COHORT_SETTING = 'advisorcohorts';
    /** @var string Capability prefix. */
    private const CAP = 'local/chronifycompliance:';

    /** @var self[] Per user, for this request. */
    private static array $cache = [];

    /** @var bool Whole site. */
    public bool $site = false;
    /** @var int[] Categories (with their subcategories) of a program manager. */
    public array $categories = [];
    /** @var int[] Courses of a teacher. */
    public array $courses = [];
    /** @var int[] People of an advisor. */
    public array $people = [];
    /** @var int[]|null Courses seen through categories and courses together, worked out once. */
    private ?array $allcourses = null;

    /**
     * Constructor.
     *
     * @param int $userid
     */
    private function __construct(
        /** @var int The person. */
        public readonly int $userid
    ) {
    }

    /**
     * The scope of a person.
     *
     * @param int|null $userid Current user when null.
     * @return self
     */
    public static function for_user(?int $userid = null): self {
        global $USER;
        $userid ??= (int) $USER->id;
        // Tests reuse user ids after each reset, so they work it out every time.
        if (!isset(self::$cache[$userid]) || (defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            // The current person's scope is kept in their session for 5 minutes, since the top bar asks on every page.
            $testing = defined('PHPUNIT_TEST') && PHPUNIT_TEST;
            $session = $userid === (int) $USER->id && !$testing ? \cache::make('local_chronifycompliance', 'scope') : null;
            $stored = $session ? $session->get('u' . $userid) : false;
            if (is_array($stored)) {
                $scope = new self($userid);
                [$scope->site, $scope->categories, $scope->courses, $scope->people] = $stored;
            } else {
                $scope = self::work_out($userid);
                $session?->set('u' . $userid, [$scope->site, $scope->categories, $scope->courses, $scope->people]);
            }
            self::$cache[$userid] = $scope;
        }
        return self::$cache[$userid];
    }

    /**
     * Forget what was worked out (tests, and after role changes in the same request).
     */
    public static function reset(): void {
        self::$cache = [];
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            \cache::make('local_chronifycompliance', 'scope')->purge();
        }
    }

    /**
     * Work out a person's scope.
     *
     * @param int $userid
     * @return self
     */
    private static function work_out(int $userid): self {
        global $DB;
        $scope = new self($userid);
        if (!$userid && CLI_SCRIPT) {
            // Scheduled tasks and command line scripts work for the whole site.
            $scope->site = true;
            return $scope;
        }
        if (!$userid || isguestuser($userid)) {
            return $scope;
        }
        if (has_capability(self::CAP . 'viewsitereport', \context_system::instance(), $userid)) {
            $scope->site = true;
            return $scope;
        }
        // Program managers: every category where the role is given, with the categories inside it.
        $categories = [];
        $sql = "SELECT DISTINCT ctx.instanceid, ctx.path
                  FROM {role_assignments} ra
                  JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                  JOIN {role_capabilities} rc ON rc.roleid = ra.roleid AND rc.capability = :cap AND rc.permission = :allow
                 WHERE ra.userid = :userid";
        foreach (
            $DB->get_records_sql($sql, ['level' => CONTEXT_COURSECAT, 'cap' => self::CAP . 'viewcategoryreport',
                'allow' => CAP_ALLOW, 'userid' => $userid]) as $row
        ) {
            $context = \context_coursecat::instance((int) $row->instanceid, IGNORE_MISSING);
            if ($context && has_capability(self::CAP . 'viewcategoryreport', $context, $userid)) {
                $categories[(int) $row->instanceid] = true;
            }
        }
        if ($categories) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($categories), SQL_PARAMS_NAMED, 'cat');
            $paths = $DB->get_fieldset_select('course_categories', 'path', "id {$insql}", $params);
            foreach ($paths as $path) {
                foreach (
                    $DB->get_fieldset_select(
                        'course_categories',
                        'id',
                        $DB->sql_like('path', ':p'),
                        ['p' => $DB->sql_like_escape($path) . '/%']
                    ) as $sub
                ) {
                    $categories[(int) $sub] = true;
                }
            }
            $scope->categories = array_keys($categories);
            sort($scope->categories);
        }
        // Teachers: courses where they may see the course report.
        $courses = get_user_capability_course(self::CAP . 'viewcoursereport', $userid, false, '', 'id', 0) ?: [];
        $scope->courses = array_values(array_filter(array_map(fn($c) => (int) $c->id, $courses), fn($id) => $id !== (int) SITEID));
        // Advisors: people they mentor, and the other members of their advisor cohorts.
        $people = [];
        $sql = "SELECT DISTINCT ctx.instanceid
                  FROM {role_assignments} ra
                  JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                  JOIN {role_capabilities} rc ON rc.roleid = ra.roleid AND rc.capability = :cap AND rc.permission = :allow
                 WHERE ra.userid = :userid";
        foreach (
            $DB->get_fieldset_sql($sql, ['level' => CONTEXT_USER, 'cap' => self::CAP . 'viewadvisees',
                'allow' => CAP_ALLOW, 'userid' => $userid]) as $id
        ) {
            $people[(int) $id] = true;
        }
        $cohorts = self::advisor_cohorts();
        if ($cohorts && has_capability(self::CAP . 'viewadvisees', \context_system::instance(), $userid)) {
            [$insql, $params] = $DB->get_in_or_equal($cohorts, SQL_PARAMS_NAMED, 'coh');
            $mine = $DB->get_fieldset_select(
                'cohort_members',
                'cohortid',
                "userid = :me AND cohortid {$insql}",
                $params + ['me' => $userid]
            );
            if ($mine) {
                [$insql, $params] = $DB->get_in_or_equal($mine, SQL_PARAMS_NAMED, 'mc');
                foreach ($DB->get_fieldset_select('cohort_members', 'userid', "cohortid {$insql}", $params) as $id) {
                    $people[(int) $id] = true;
                }
            }
        }
        unset($people[$userid]);
        $scope->people = array_keys($people);
        sort($scope->people);
        return $scope;
    }

    /**
     * Cohorts chosen as advisor cohorts.
     *
     * @return int[]
     */
    public static function advisor_cohorts(): array {
        $value = (string) get_config('local_chronifycompliance', self::COHORT_SETTING);
        return array_values(array_filter(array_map('intval', explode(',', $value))));
    }

    /**
     * Whether the person may open the plugin at all.
     *
     * @return bool
     */
    public function any(): bool {
        return $this->site || $this->categories || $this->courses || $this->people;
    }

    /**
     * Whether the person sees less than the site.
     *
     * @return bool
     */
    public function limited(): bool {
        return !$this->site;
    }

    /**
     * Whether the person's view covers courses (program manager or teacher).
     *
     * @return bool
     */
    public function covers_courses(): bool {
        return $this->site || $this->categories || $this->courses;
    }

    /**
     * Whether the person's view covers people (advisor), or the whole site.
     *
     * @return bool
     */
    public function covers_people(): bool {
        return $this->site || (bool) $this->people;
    }

    /**
     * The kinds of view the person has, for the page header and the reports offered.
     *
     * @return string[] site, or any of categories, courses, people
     */
    public function kinds(): array {
        if ($this->site) {
            return [self::SITE];
        }
        return array_keys(array_filter([self::CATEGORIES => (bool) $this->categories, self::COURSES => (bool) $this->courses,
            self::PEOPLE => (bool) $this->people]));
    }

    /**
     * Course ids the person sees, null for every course.
     *
     * @return int[]|null
     */
    public function course_ids(): ?array {
        global $DB;
        if ($this->site) {
            return null;
        }
        if ($this->allcourses === null) {
            $ids = array_flip($this->courses);
            if ($this->categories) {
                [$insql, $params] = $DB->get_in_or_equal($this->categories, SQL_PARAMS_NAMED, 'sc');
                foreach ($DB->get_fieldset_select('course', 'id', "category {$insql}", $params) as $id) {
                    $ids[(int) $id] = true;
                }
            }
            $this->allcourses = array_keys($ids);
            sort($this->allcourses);
        }
        return $this->allcourses;
    }

    /**
     * Keep the categories the person sees: theirs, and those holding their courses.
     *
     * @param array $list Category id => anything, for example make_categories_list()
     * @return array The same, cut down
     */
    public function filter_categories(array $list): array {
        global $DB;
        if ($this->site) {
            return $list;
        }
        $ids = array_flip($this->categories);
        if ($this->courses) {
            [$insql, $params] = $DB->get_in_or_equal($this->courses, SQL_PARAMS_NAMED, 'fc');
            foreach ($DB->get_fieldset_select('course', 'category', "id {$insql}", $params) as $id) {
                $ids[(int) $id] = true;
            }
        }
        return array_intersect_key($list, $ids);
    }

    /**
     * Keep the courses the person sees.
     *
     * @param array $list Course id => anything
     * @return array The same, cut down
     */
    public function filter_courses(array $list): array {
        return $this->site ? $list : array_intersect_key($list, array_flip($this->course_ids()));
    }

    /**
     * Whether the person sees a course.
     *
     * @param int $courseid
     * @return bool
     */
    public function allows_course(int $courseid): bool {
        return $this->site || in_array($courseid, $this->course_ids(), true);
    }

    /**
     * Whether the person sees someone: an advisee, or a person enrolled in one of their courses.
     *
     * @param int $userid
     * @return bool
     */
    public function allows_user(int $userid): bool {
        global $DB;
        if ($this->site || in_array($userid, $this->people, true)) {
            return true;
        }
        $courses = $this->course_ids();
        if (!$courses) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED, 'ac');
        return $DB->record_exists_sql(
            "SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid = :userid AND e.courseid {$insql}",
            $params + ['userid' => $userid]
        );
    }

    /**
     * SQL restricting a course id column to the person's courses (advisors are limited by people instead).
     *
     * @param string $column
     * @return array [sql, params]; '1 = 1' for the site
     */
    public function course_sql(string $column): array {
        global $DB;
        if ($this->site || !$this->covers_courses()) {
            // An advisor's view is limited by people (user_sql), not by courses.
            return ['1 = 1', []];
        }
        $parts = [];
        $params = [];
        if ($this->courses) {
            [$insql, $p] = $DB->get_in_or_equal($this->courses, SQL_PARAMS_NAMED, 'scc');
            $parts[] = "{$column} {$insql}";
            $params += $p;
        }
        if ($this->categories) {
            [$insql, $p] = $DB->get_in_or_equal($this->categories, SQL_PARAMS_NAMED, 'scat');
            $parts[] = "{$column} IN (SELECT scope_c.id FROM {course} scope_c WHERE scope_c.category {$insql})";
            $params += $p;
        }
        return [$parts ? '(' . implode(' OR ', $parts) . ')' : '1 = 0', $params];
    }

    /**
     * SQL restricting a user id column to an advisor's people; courses roles and the site are not limited here.
     *
     * @param string $column
     * @return array [sql, params]
     */
    public function user_sql(string $column): array {
        global $DB;
        if ($this->site || $this->covers_courses()) {
            return ['1 = 1', []];
        }
        if (!$this->people) {
            return ['1 = 0', []];
        }
        [$insql, $params] = $DB->get_in_or_equal($this->people, SQL_PARAMS_NAMED, 'sup');
        return ["{$column} {$insql}", $params];
    }

    /**
     * SQL restricting a user id column to everyone the person sees: their advisees, and the people of their courses
     * (from the plugin's course progress table).
     *
     * @param string $column
     * @return array [sql, params]; '1 = 1' for the site
     */
    public function person_sql(string $column): array {
        global $DB;
        if ($this->site) {
            return ['1 = 1', []];
        }
        $parts = [];
        $params = [];
        if ($this->people) {
            [$insql, $params] = $DB->get_in_or_equal($this->people, SQL_PARAMS_NAMED, 'spp');
            $parts[] = "{$column} {$insql}";
        }
        if ($this->covers_courses()) {
            [$csql, $cparams] = $this->course_sql('scope_p.courseid');
            $parts[] = "{$column} IN (SELECT scope_p.userid FROM {" . \local_chronifycompliance\data\datasets\progress::TABLE
                . "} scope_p WHERE {$csql})";
            $params += $cparams;
        }
        return [$parts ? '(' . implode(' OR ', $parts) . ')' : '1 = 0', $params];
    }

    /**
     * Require that the person may open the plugin.
     *
     * @throws \required_capability_exception
     */
    public static function require_any(): void {
        if (!self::for_user()->any()) {
            throw new \required_capability_exception(
                \context_system::instance(),
                self::CAP . 'viewsitereport',
                'nopermissions',
                ''
            );
        }
    }
}
