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
use local_chronifycompliance\course\risk_explain;
use local_chronifycompliance\learner\person;

/**
 * Tool: one person across every course the asker sees, as on the learner report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class person_summary extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'person_summary';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'One person across the courses the asker sees: courses they learn in with status, progress, risk band  ' .
            'and reasons, due day and days overdue, expected finish and completion day; courses they teach with  ' .
            'work waiting; and totals (completed, overdue, highest risk).';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_PEOPLE;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['person' => [self::INT, 'Person id, from find_person or another tool.', true, 'min' => 2]] + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $user = $context->person($args['person']);
        $p = new person((int) $user->id);
        $rows = [];
        foreach ($p->mine($p->learning(), true) as $c) {
            $parts = (array) json_decode((string) $c->parts, true);
            $reasons = [];
            foreach ((array) $c->reasons as $part) {
                $reasons[] = risk_explain::reason($part, (array) ($parts[$part]['facts'] ?? []), $context->now);
            }
            $rows[] = ['course_id' => (int) $c->courseid, 'course' => format_string($c->fullname), 'role' => 'learner',
                'status' => $c->status, 'progress_percent' => (int) $c->progress, 'risk_band' => $c->band ?: null,
                'reasons' => $reasons, 'due' => self::day((int) $c->due), 'days_overdue' => (int) $c->overdue ?: null,
                'finish_by' => (int) $c->finishby > 0 ? self::day((int) $c->finishby) : null,
                'completed_on' => self::day((int) $c->timecompleted)];
        }
        foreach ($p->mine($p->teaching(), true) as $c) {
            $rows[] = ['course_id' => (int) $c->courseid, 'course' => format_string($c->fullname), 'role' => 'teacher',
                'learners' => (int) $c->learners, 'waiting_for_a_grade' => (int) $c->waiting];
        }
        $r = (new result())->page($rows, $args);
        $learning = array_filter($rows, fn($x) => $x['role'] === 'learner');
        $bands = array_filter(array_column($learning, 'risk_band'));
        $highest = in_array('high', $bands, true) ? 'high' : (in_array(
            'medium',
            $bands,
            true
        ) ? 'medium' : ($bands ? 'low' : null));
        $r->figures = ['person' => $context->name($user), 'courses_learning' => count($learning),
            'courses_teaching' => count($rows) - count($learning),
            'completed' => count(array_filter($learning, fn($x) => $x['status'] === person::COMPLETED)),
            'overdue' => count(array_filter($learning, fn($x) => $x['status'] === person::OVERDUE)),
                'highest_risk_band' => $highest,
            'last_access' => self::day((int) $user->lastaccess), 'suspended' => (bool) $user->suspended];
        $r->data_of('progress', 'overdue');
        $r->source(
            get_string('learnerreport:tab:summary', 'local_chronifycompliance'),
            context::url('person.php', ['id' => $user->id])
        );
        return $r;
    }
}
