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
 * Prepared read: finished quiz attempts in a course, each with its grade and when it was finished.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizattempts extends read {
    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return 'quizattempts';
    }

    /**
     * For the model.
     *
     * @return string
     */
    public function description(): string {
        return 'quizattempts: every finished quiz attempt in a course (person, quiz, attempt number, grade percent, day ' .
            'finished), optionally one person and a date range. Needs course.';
    }

    /**
     * Card title.
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    public function title(array $args, context $context): string {
        return get_string('ai:read:quizattempts:title', self::C, self::course($args, $context));
    }

    /**
     * Query.
     *
     * @param array $args
     * @param context $context
     * @return array
     */
    protected function sql(array $args, context $context): array {
        $where = "q.course = :courseid AND qa.state = 'finished' AND qa.timefinish >= :from AND qa.timefinish <= :to";
        $params = ['courseid' => (int) $args['course'], 'from' => $args['from'], 'to' => $args['to']];
        if (!empty($args['person'])) {
            $where .= ' AND qa.userid = :userid';
            $params['userid'] = (int) $args['person'];
        }
        $from = "FROM {quiz_attempts} qa JOIN {quiz} q ON q.id = qa.quiz JOIN {user} u ON u.id = qa.userid WHERE {$where}";
        return ["SELECT qa.id, qa.userid, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename,
                        u.alternatename, q.name, qa.attempt, qa.sumgrades, q.sumgrades AS maxsum, qa.timefinish
                 {$from} ORDER BY qa.timefinish DESC, qa.id DESC", "SELECT COUNT(1) {$from}", $params];
    }

    /**
     * Row.
     *
     * @param \stdClass $r
     * @param context $context
     * @return array
     */
    protected function row(\stdClass $r, context $context): array {
        return ['person' => $context->name($r), 'quiz' => format_string($r->name), 'attempt' => (int) $r->attempt,
            'grade_percent' => $r->sumgrades !== null && (float) $r->maxsum > 0
                ? round((float) $r->sumgrades / (float) $r->maxsum * 100, 1) : null,
            'finished' => self::day((int) $r->timefinish)];
    }
}
