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

/**
 * Tool: find courses by name within the asker's courses.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_course extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'find_course';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Find courses by words in their full or short name, or list the asker\'s courses when no words are  ' .
            'given. Gives each course\'s id (for the other course tools), name, category, start and end dates,  ' .
            'whether it is visible and its learners. Call it first when the question names a course.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COURSES;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['words' => [self::TEXT, 'Words in the course name. Empty lists every course the asker sees.',
            false]] + self::paging();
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
        [$scopesql, $params] = $context->scope->course_sql('c.id');
        if (!$context->scope->site && !$context->scope->covers_courses()) {
            return result::unavailable();
        }
        $where = "c.id <> :siteid AND {$scopesql}";
        $params['siteid'] = SITEID;
        $words = trim((string) ($args['words'] ?? ''));
        if ($words !== '') {
            $fullname = $DB->sql_like('c.fullname', ':w1', false);
            $shortname = $DB->sql_like('c.shortname', ':w2', false);
            $where .= " AND ({$fullname} OR {$shortname})";
            $params['w1'] = $params['w2'] = '%' . $DB->sql_like_escape($words) . '%';
        }
        $params['pass'] = \local_chronifycompliance\data\dataset::get_complete_pass('progress');
        $courses = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.shortname, c.startdate, c.enddate, c.visible, cc.name AS category,
                    (SELECT COUNT(1) FROM {local_chronifycompliance_progress} p
                      WHERE p.pass = :pass AND p.courseid = c.id) AS learners
               FROM {course} c
               JOIN {course_categories} cc ON cc.id = c.category
              WHERE {$where}
           ORDER BY c.fullname",
            $params,
            0,
            1000
        );
        $rows = [];
        foreach ($courses as $c) {
            $rows[] = ['course_id' => (int) $c->id, 'course' => context::course_name($c),
                'short_name' => format_string($c->shortname),
                'category' => format_string($c->category), 'start' => self::day((int) $c->startdate),
                'end' => self::day((int) $c->enddate), 'visible' => (bool) $c->visible, 'learners' => (int) $c->learners];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['courses_found' => count($rows)];
        $r->data_of('progress');
        $r->source(get_string('nav:reports', 'local_chronifycompliance'), context::url('course.php'));
        return $r;
    }
}
