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

namespace local_chronifycompliance\warn;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\local\scope;
use local_chronifycompliance\report\filters;

/**
 * Who an explanation is about: the person's view, cut to a course, a category with its subcategories, a cohort or a
 * profile field value when the dashboard names one.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class population {
    /**
     * Constructor.
     *
     * @param array $details blank => [value, label], as dashboards keep them.
     * @param scope|null $scope Current user when null.
     */
    public function __construct(
        /** @var array Details. */
        public readonly array $details = [],
        /** @var scope|null Scope. */
        private ?scope $scope = null
    ) {
        $this->scope ??= scope::for_user();
    }

    /**
     * Condition on a course id column.
     *
     * @param string $column
     * @return array [sql, params]
     */
    public function course_sql(string $column): array {
        global $DB;
        $chosen = ['1 = 1', []];
        if (isset($this->details['course'])) {
            [$insql, $params] = $DB->get_in_or_equal((int) $this->details['course']['value'], SQL_PARAMS_NAMED, 'pc');
            $chosen = ["{$column} {$insql}", $params];
        } else if (isset($this->details['category'])) {
            $path = $DB->get_field('course_categories', 'path', ['id' => (int) $this->details['category']['value']]);
            if ($path !== false) {
                $chosen = ["{$column} IN (SELECT pop_c.id FROM {course} pop_c JOIN {course_categories} pop_cc
                                              ON pop_cc.id = pop_c.category
                                        WHERE pop_cc.path = :poppath OR pop_cc.path LIKE :poppathsub)",
                    ['poppath' => $path, 'poppathsub' => $path . '/%']];
            }
        }
        return filters::within_scope($chosen, $this->scope->course_sql($column));
    }

    /**
     * Condition on a user id column: an advisor's people, and the cohort or profile field value chosen.
     *
     * @param string $column
     * @return array [sql, params]
     */
    public function user_sql(string $column): array {
        $chosen = ['1 = 1', []];
        $group = (string) ($this->details['group']['value'] ?? '');
        if (preg_match('/^cohort:(\d+)$/', $group, $m)) {
            $chosen = ["{$column} IN (SELECT pop_cm.userid FROM {cohort_members} pop_cm WHERE pop_cm.cohortid = :popcohort)",
                ['popcohort' => (int) $m[1]]];
        } else if (str_starts_with($group, 'field:')) {
            [, $field, $value] = explode(':', $group, 3);
            $chosen = ["{$column} IN (SELECT pop_f.userid FROM {" . people::TABLE_FIELDS . "} pop_f
                                       WHERE pop_f.pass = :popfpass AND pop_f.field = :popfield AND pop_f.value = :popvalue)",
                ['popfpass' => dataset::get_complete_pass('people'), 'popfield' => $field, 'popvalue' => $value]];
        }
        return filters::within_scope($chosen, $this->scope->user_sql($column));
    }

    /**
     * Whether the population is whole courses, so week on week counts kept per course apply.
     *
     * @return bool
     */
    public function by_course(): bool {
        return !isset($this->details['group']) && !$this->scope->people;
    }

    /**
     * The term the population is in, from the course or category named.
     *
     * @param int|null $now
     * @return \stdClass|null
     */
    public function term(?int $now = null): ?\stdClass {
        if (isset($this->details['course'])) {
            return terms::for_course((int) $this->details['course']['value'], $now);
        }
        if (isset($this->details['category'])) {
            return terms::for_category((int) $this->details['category']['value'], $now);
        }
        return null;
    }

    /**
     * Name of the population, for the dashboard's note.
     *
     * @return string
     */
    public function label(): string {
        foreach (['group', 'category', 'course'] as $blank) {
            if (isset($this->details[$blank]) && $this->details[$blank]['label'] !== '') {
                return $this->details[$blank]['label'];
            }
        }
        if ($this->scope->site) {
            return get_string('warn:pop:site', 'local_chronifycompliance');
        }
        return get_string(
            $this->scope->people && !$this->scope->covers_courses() ? 'warn:pop:people' : 'warn:pop:courses',
            'local_chronifycompliance'
        );
    }
}
