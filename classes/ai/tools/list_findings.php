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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\finding_store;

/**
 * Tool: the problems the checks found, by part, severity and course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class list_findings extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'list_findings';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Open problems the checks found, most severe first: the finding id (for finding_detail), the check,  ' .
            'the problem in words, severity, part (completion, scorm, security, site), the course, when it was  ' .
            'first found and whether Fix it for me can fix it. Filter by part, severity or course. Site problems  ' .
            'only for people who see the whole site.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_PROBLEMS;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return [
            'part' => [self::TEXT, 'Only this part.', false, 'enum' => base_check::get_packs()],
            'severity' => [self::TEXT, 'Only this severity.', false, 'enum' => ['critical', 'warning', 'info']],
            'course' => [self::INT, 'Only this course.', false, 'min' => 1],
            'check' => [self::TEXT, 'Only this check (the check id of a finding).', false],
        ] + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        $where = ['f.status = :status'];
        $params = ['status' => finding::STATUS_OPEN];
        [$csql, $cparams] = $context->scope->course_sql('f.courseid');
        if (!$context->scope->site) {
            if (!$context->scope->covers_courses()) {
                return result::unavailable();
            }
            $where[] = 'f.courseid <> :siteid AND ' . $csql;
            $params += $cparams + ['siteid' => SITEID];
        }
        if (!empty($args['course'])) {
            $context->course($args['course']);
            $where[] = 'f.courseid = :courseid';
            $params['courseid'] = $args['course'];
        }
        if (!empty($args['check'])) {
            $where[] = 'f.checkid = :checkid';
            $params['checkid'] = (string) $args['check'];
        }
        if (!empty($args['severity'])) {
            $where[] = 'f.severity = :severity';
            $params['severity'] = ['info' => 1, 'warning' => 2, 'critical' => 3][$args['severity']];
        }
        $records = $DB->get_records_sql(
            "SELECT f.* FROM {" . finding_store::TABLE . "} f WHERE " . implode(' AND ', $where) .
            " ORDER BY f.severity DESC, f.timecreated, f.id",
            $params,
            0,
            2000
        );
        $names = [];
        $rows = [];
        $courses = self::courses(array_map(fn($r) => (int) $r->courseid, $records));
        $required = \local_chronifycompliance\local\required::get();
        foreach ($records as $record) {
            $f = finding::from_record($record);
            $check = check_registry::get_check($f->checkid);
            if (!$check || !empty($args['part']) && $check->get_pack() !== $args['part']) {
                continue;
            }
            if (!isset($names[$f->courseid])) {
                $names[$f->courseid] = $f->courseid === SITEID ? 'Site' :
                    context::course_name($DB->get_record('course', ['id' => $f->courseid], 'id, fullname'));
            }
            $rows[] = ['finding_id' => $f->id, 'check' => $f->checkid, 'problem' => $f->get_message(),
                'severity' => self::severity($f->severity), 'part' => $check->get_pack(), 'course' => $names[$f->courseid],
                'found' => self::day($f->timecreated), 'fix_it_for_me' => $f->fixable && $check->can_fix($f),
                'course_id' => $f->courseid === SITEID ? null : $f->courseid,
                'required' => isset($required[$f->courseid]),
                'learners' => $courses[$f->courseid]['learners'] ?? 0,
                'course_starts' => !empty($courses[$f->courseid]['startdate'])
                    ? self::day($courses[$f->courseid]['startdate']) : null,
                'course_visible' => (bool) ($courses[$f->courseid]['visible'] ?? true)];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['open_problems' => count($rows),
            'critical' => count(array_filter($rows, fn($x) => $x['severity'] === 'critical')),
            'warning' => count(array_filter($rows, fn($x) => $x['severity'] === 'warning')),
            'info' => count(array_filter($rows, fn($x) => $x['severity'] === 'info'))];
        // Totals over the courses of these problems, so a plan can quote them without adding up.
        $bycourse = [];
        foreach ($rows as $x) {
            if ($x['course_id']) {
                $bycourse[$x['course_id']] = $x;
            }
        }
        $soon = $context->now + 30 * DAYSECS;
        $r->figures += [
            'courses' => count($bycourse),
            'required_courses' => count(array_filter($bycourse, fn($x) => $x['required'])),
            'learners_in_these_courses' => array_sum(array_column($bycourse, 'learners')),
            'learners_in_required_courses' => array_sum(array_column(
                array_filter($bycourse, fn($x) => $x['required']),
                'learners'
            )),
            'courses_with_learners' => count(array_filter($bycourse, fn($x) => $x['learners'] > 0)),
            'courses_without_learners' => count(array_filter($bycourse, fn($x) => !$x['learners'])),
            'courses_starting_in_30_days' => count(array_filter($bycourse, function ($x) use ($courses, $context, $soon) {
                $start = $courses[$x['course_id']]['startdate'] ?? 0;
                return $start > $context->now && $start <= $soon;
            })),
            'fix_it_for_me_can_fix' => count(array_filter($rows, fn($x) => $x['fix_it_for_me'])),
        ];
        $time = (int) $DB->get_field_sql('SELECT MAX(timeaudited) FROM {'
            . \local_chronifycompliance\local\audit_store::TABLE . '}');
        $r->dataof = $time ?: null;
        $r->source(get_string('nav:completion', 'local_chronifycompliance'), context::url('completion.php'));
        return $r;
    }

    /**
     * Learners now (from the progress data), start date and visibility of courses.
     *
     * @param int[] $courseids
     * @return array Course id => learners, startdate, visible.
     */
    private static function courses(array $courseids): array {
        global $DB;
        $ids = array_values(array_diff(array_unique($courseids), [SITEID]));
        if (!$ids) {
            return [];
        }
        $out = [];
        $pass = \local_chronifycompliance\data\dataset::get_complete_pass('progress');
        foreach (array_chunk($ids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            foreach ($DB->get_records_select('course', "id {$insql}", $params, '', 'id, startdate, visible') as $c) {
                $out[(int) $c->id] = ['learners' => 0, 'startdate' => (int) $c->startdate, 'visible' => (int) $c->visible];
            }
            if ($pass) {
                $sql = "SELECT courseid, COUNT(1) AS n FROM {local_chronifycompliance_progress}
                         WHERE pass = :pass AND courseid {$insql} GROUP BY courseid";
                foreach ($DB->get_records_sql($sql, $params + ['pass' => $pass]) as $row) {
                    if (isset($out[(int) $row->courseid])) {
                        $out[(int) $row->courseid]['learners'] = (int) $row->n;
                    }
                }
            }
        }
        return $out;
    }
}
