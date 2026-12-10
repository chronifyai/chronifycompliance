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
                'found' => self::day($f->timecreated), 'fix_it_for_me' => $f->fixable && $check->can_fix($f)];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['open_problems' => count($rows),
            'critical' => count(array_filter($rows, fn($x) => $x['severity'] === 'critical')),
            'warning' => count(array_filter($rows, fn($x) => $x['severity'] === 'warning')),
            'info' => count(array_filter($rows, fn($x) => $x['severity'] === 'info'))];
        $time = (int) $DB->get_field_sql('SELECT MAX(timeaudited) FROM {'
            . \local_chronifycompliance\local\audit_store::TABLE . '}');
        $r->dataof = $time ?: null;
        $r->source(get_string('nav:completion', 'local_chronifycompliance'), context::url('completion.php'));
        return $r;
    }
}
