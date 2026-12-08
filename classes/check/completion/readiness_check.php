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

namespace local_chronifycompliance\check\completion;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\course_check;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\readiness;
use stdClass;

/**
 * A course readiness item, checked on courses that start within the next 30 days: something a course needs before
 * learners arrive. The same items fill the Course readiness report.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class readiness_check extends course_check {
    /**
     * The readiness item this check reports.
     *
     * @return string One of the readiness constants.
     */
    abstract protected function get_item(): string;

    /**
     * Only courses that start within the next 30 days.
     *
     * @param stdClass $course
     * @return bool
     */
    public function applies_to_course(stdClass $course): bool {
        return readiness::starts_soon($course);
    }

    /**
     * Whether a gap is reported by this check, for items another check already covers in part.
     *
     * @param array $details Details of the gap.
     * @return bool
     */
    protected function reports(array $details): bool {
        return true;
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        $state = $context->remember('readiness', fn(audit_context $c) => readiness::evaluate([$c->course])[(int) $c->course->id]);
        $details = $state['gaps'][$this->get_item()] ?? null;
        if ($details === null || !$this->reports($details)) {
            return [];
        }
        $a = ['start' => userdate((int) $context->course->startdate, get_string('strftimedate', 'langconfig')),
            'count' => $details['count'] ?? 0, 'min' => readiness::MIN_ACTIVITIES,
            'sections' => implode(', ', $details['sections'] ?? [])];
        return [$this->make_finding((int) $context->course->id, 'check:' . $this->get_id() . ':message', $a)];
    }
}
