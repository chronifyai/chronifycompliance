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

namespace local_chronifycompliance\ai\reads;

use local_chronifycompliance\ai\context;

/**
 * Prepared read: the grade book of a course, each learner's grade in each activity and manual item.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradebook extends read {
    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return 'gradebook';
    }

    /**
     * For the model.
     *
     * @return string
     */
    public function description(): string {
        return 'gradebook: each person\'s grade in each graded item of a course (person, item, grade, maximum, percent, ' .
            'day graded), optionally one person. Needs course.';
    }

    /**
     * Card title.
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    public function title(array $args, context $context): string {
        return get_string('ai:read:gradebook:title', self::C, self::course($args, $context));
    }

    /**
     * Query.
     *
     * @param array $args
     * @param context $context
     * @return array
     */
    protected function sql(array $args, context $context): array {
        $where = "gi.courseid = :courseid AND gi.itemtype IN ('mod', 'manual') AND gg.finalgrade IS NOT NULL";
        $params = ['courseid' => (int) $args['course']];
        if (!empty($args['person'])) {
            $where .= ' AND gg.userid = :userid';
            $params['userid'] = (int) $args['person'];
        }
        $from = "FROM {grade_grades} gg JOIN {grade_items} gi ON gi.id = gg.itemid JOIN {user} u ON u.id = gg.userid
                WHERE {$where}";
        return ["SELECT gg.id, gg.userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                        u.alternatename, gi.itemname, gg.finalgrade, gi.grademax, gg.timemodified
                 {$from} ORDER BY gi.sortorder, u.lastname, gg.id", "SELECT COUNT(1) {$from}", $params];
    }

    /**
     * Row.
     *
     * @param \stdClass $r
     * @param context $context
     * @return array
     */
    protected function row(\stdClass $r, context $context): array {
        $max = (float) $r->grademax;
        return ['person' => $context->name($r), 'item' => format_string((string) $r->itemname),
            'grade' => round((float) $r->finalgrade, 2), 'maximum' => round($max, 2),
            'percent' => $max > 0 ? round((float) $r->finalgrade / $max * 100, 1) : null,
            'graded' => self::day((int) $r->timemodified)];
    }
}
