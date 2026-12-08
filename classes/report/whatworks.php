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
use local_chronifycompliance\data\datasets\patterns;

/**
 * What works: course design patterns against completion and week one drop off, from the patterns dataset. A pattern
 * shows only when at least 10 courses have it and 10 do not; differences between courses are associations, not causes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whatworks {
    /** @var int Courses a pattern needs on each side. */
    public const MIN_COURSES = 10;
    /** @var int Learners a course needs to be compared. */
    public const MIN_LEARNERS = 10;
    /** @var string Courses that ended in the last 12 months. */
    public const ENDED = '';
    /** @var string Every course with enough learners. */
    public const ALL = 'all';
    /** @var int Patterns counted as the strongest. */
    public const STRONGEST = 3;

    /**
     * Courses compared, within the person's view.
     *
     * @param int $category 0 for every category.
     * @param string $format '' for every format.
     * @param string $period ENDED or ALL.
     * @param int|null $now
     * @return \stdClass[] Pattern rows with flags as an array.
     */
    public static function courses(int $category = 0, string $format = '', string $period = self::ENDED, ?int $now = null): array {
        global $DB;
        $now ??= time();
        $where = 'p.pass = :pass AND p.learners >= :min';
        $params = ['pass' => dataset::get_complete_pass('patterns'), 'min' => self::MIN_LEARNERS];
        if ($period !== self::ALL) {
            $where .= ' AND p.enddate > :from AND p.enddate <= :now';
            $params += ['from' => $now - 365 * DAYSECS, 'now' => $now];
        }
        if ($category) {
            $path = $DB->get_field('course_categories', 'path', ['id' => $category]);
            $where .= ' AND p.category IN (SELECT cc.id FROM {course_categories} cc WHERE cc.id = :cat OR '
                . $DB->sql_like('cc.path', ':catpath') . ')';
            $params += ['cat' => $category, 'catpath' => $path . '/%'];
        }
        if ($format !== '') {
            $where .= ' AND p.format = :format';
            $params['format'] = $format;
        }
        [$scope, $sparams] = \local_chronifycompliance\local\scope::for_user()->course_sql('p.courseid');
        $rows = $DB->get_records_sql(
            "SELECT p.*, c.fullname FROM {" . patterns::TABLE . "} p JOIN {course} c ON c.id = p.courseid
              WHERE {$where} AND {$scope}",
            $params + $sparams
        );
        foreach ($rows as $row) {
            $row->flags = array_values(array_filter(explode(',', (string) $row->flags)));
        }
        return array_values($rows);
    }

    /**
     * Each pattern with and without, largest difference first; those with too few courses on one side apart.
     *
     * @param \stdClass[] $courses From courses().
     * @return array shown (pattern, with, without, completionwith, completionwithout, diff, dropwith, dropwithout),
     *     hidden (pattern, courses on the smaller side).
     */
    public static function stats(array $courses): array {
        $shown = [];
        $hidden = [];
        $mean = fn(array $values) => $values ? array_sum($values) / count($values) : 0;
        foreach (patterns::PATTERNS as $pattern) {
            $with = array_filter($courses, fn($c) => in_array($pattern, $c->flags, true));
            $without = array_filter($courses, fn($c) => !in_array($pattern, $c->flags, true));
            if (count($with) < self::MIN_COURSES || count($without) < self::MIN_COURSES) {
                $hidden[] = ['pattern' => $pattern, 'courses' => min(count($with), count($without))];
                continue;
            }
            $cw = $mean(array_map(fn($c) => (float) $c->completion, $with));
            $co = $mean(array_map(fn($c) => (float) $c->completion, $without));
            $shown[] = ['pattern' => $pattern, 'with' => count($with), 'without' => count($without),
                'completionwith' => (int) round($cw), 'completionwithout' => (int) round($co),
                'diff' => (int) round($cw - $co),
                'dropwith' => (int) round($mean(array_map(fn($c) => (float) $c->dropoff, $with))),
                'dropwithout' => (int) round($mean(array_map(fn($c) => (float) $c->dropoff, $without)))];
        }
        usort($shown, fn($a, $b) => $b['diff'] <=> $a['diff']);
        return ['shown' => $shown, 'hidden' => $hidden];
    }

    /**
     * The strongest patterns: shown, with a positive difference, largest first.
     *
     * @param array $stats From stats().
     * @return array[]
     */
    public static function strongest(array $stats): array {
        return array_slice(array_values(array_filter($stats['shown'], fn($s) => $s['diff'] > 0)), 0, self::STRONGEST);
    }

    /**
     * The one most useful pattern a course lacks, across every course the site compares (no filters, the person's
     * view), for the course report's Summary.
     *
     * @param int $courseid
     * @return array|null pattern, diff, courses (compared); null when it has every strong pattern or nothing compares.
     */
    public static function hint(int $courseid): ?array {
        global $DB;
        $flags = $DB->get_field(patterns::TABLE, 'flags', ['pass' => dataset::get_complete_pass('patterns'),
            'courseid' => $courseid], IGNORE_MULTIPLE);
        if ($flags === false) {
            return null;
        }
        $has = array_filter(explode(',', (string) $flags));
        $courses = self::courses();
        foreach (self::strongest(self::stats($courses)) as $s) {
            if (!in_array($s['pattern'], $has, true)) {
                return ['pattern' => $s['pattern'], 'diff' => $s['diff'], 'courses' => count($courses)];
            }
        }
        return null;
    }
}
