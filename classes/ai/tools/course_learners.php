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
use local_chronifycompliance\course\learners;
use local_chronifycompliance\course\risk_explain;

/**
 * Tool: the learners of one course with their status, risk and reasons.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_learners extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'course_learners';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Learners of one course, most urgent first: status (overdue, stuck, atrisk, notstarted, inprogress,  ' .
            'completed), progress percent, last access, risk band (high is At risk, medium is Watch, low is On  ' .
            'track) with its reasons in words, the expected finish day, the due day of required training, where a  ' .
            'stuck learner stopped and the minutes the next step usually takes. Filter by status, or watch for  ' .
            'the Watch band. Teachers are left out.';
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
        return self::course_param() + [
            'status' => [self::TEXT, 'Only learners with this status. Empty for everyone.', false,
                'enum' => array_merge(learners::STATUSES, [learners::WATCH])],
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
        $course = $context->course($args['course']);
        $data = new learners($course, $context->now);
        $counts = $data->counts();
        $rows = [];
        foreach ($data->with_status($args['status'] ?? '') as $row) {
            $parts = (array) json_decode($row->parts, true);
            $reasons = [];
            foreach ($row->reasons as $part) {
                $reasons[] = risk_explain::reason($part, (array) ($parts[$part]['facts'] ?? []), $context->now);
            }
            $rows[] = ['person_id' => $row->userid, 'person' => $context->name((object) ['id' => $row->userid]),
                'status' => $row->status,
                'progress_percent' => $row->progress, 'last_access' => self::day($row->lastaccess),
                    'risk_band' => $row->band ?: null,
                'reasons' => $reasons, 'finish_by' => $row->finishby > 0 ? self::day($row->finishby) : null,
                'due' => self::day($row->due), 'stopped_at' => $row->stopped ?: null,
                'next_step_minutes' => $row->nextmins ?: null];
        }
        $r = (new result())->page($rows, $args);
        $words = ['atrisk' => 'at_risk', 'notstarted' => 'not_started', 'inprogress' => 'in_progress'];
        foreach ($counts as $status => $n) {
            unset($counts[$status]);
            $counts[$words[$status] ?? $status] = $n;
        }
        $r->figures = ['course' => context::course_name($course), 'learners' => array_sum($counts)] + $counts
            + ['watch' => $data->watch_count()];
        $r->data_of('progress', 'dropoff', 'overdue');
        $r->source(
            get_string('coursereport:tab:learners', 'local_chronifycompliance'),
            context::url('course.php', ['id' => $course->id, 'tab' => 'learners'])
        );
        return $r;
    }
}
