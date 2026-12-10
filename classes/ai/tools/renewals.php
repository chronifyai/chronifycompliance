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
use local_chronifycompliance\recert\wave;

/**
 * Tool: certificates and renewals coming due in the next 90 days.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renewals extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'renewals';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Renewals coming due in the next 90 days in the asker\'s courses: the total, how many are in courses  ' .
            'that reset when due, and the counts by month and by course.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COMPLIANCE;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return self::paging();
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
        $w = wave::for_user($context->now);
        $rows = [];
        foreach ($w['courses'] as $courseid => $c) {
            $course = $DB->get_record('course', ['id' => $courseid]);
            if (!$course) {
                continue;
            }
            $months = [];
            foreach ($w['months'] as $i => $m) {
                $months[$m['name']] = (int) ($c['months'][$i] ?? 0);
            }
            $rows[] = ['course_id' => (int) $courseid, 'course' => context::course_name($course), 'due' => (int) $c['total'],
                'reset_when_due' => (bool) $c['on'], 'by_month' => $months];
        }
        usort($rows, fn($a, $b) => $b['due'] <=> $a['due']);
        $r = (new result())->page($rows, $args);
        $r->figures = ['due_in_90_days' => (int) $w['total'], 'in_courses_that_reset_when_due' => (int) $w['on']];
        foreach ($w['months'] as $m) {
            $r->figures['due_in_' . $m['name']] = (int) $m['total'];
        }
        $r->data_of('certifications');
        $r->source(get_string('renewals:title', 'local_chronifycompliance'), context::url('renewals.php'));
        return $r;
    }
}
