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

namespace local_chronifycompliance\notify\sequences;

use local_chronifycompliance\data\dataset;

/**
 * Due soon: required training due within 14 days and less than half done. Reminders 14 and 7 days before the due
 * date, a note to the teacher 2 days before.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class duesoon extends sequence {
    /** @var int Days before the due date a person joins. */
    public const DAYS = 14;
    /** @var int Progress (percent) under which a person joins. */
    public const UNDER = 50;

    /**
     * Key.
     *
     * @return string
     */
    public function get_key(): string {
        return 'duesoon';
    }

    /**
     * The due date does not move, so neither do the steps.
     *
     * @return bool
     */
    public function starts_late(): bool {
        return false;
    }

    /**
     * Steps.
     *
     * @return array[]
     */
    protected function default_steps(): array {
        return [[-14, self::TO_LEARNER], [-7, self::TO_LEARNER], [-2, self::TO_TEACHER]];
    }

    /**
     * Required training due within 14 days, under half done.
     *
     * @param int[] $courseids
     * @param int $now
     * @return array
     */
    public function candidates(array $courseids, int $now): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_odue',
            "pass = :pass AND kind = :kind AND courseid {$insql} AND timecompleted = 0 AND due > :now AND due <= :until
                AND progress < :under",
            $params + ['pass' => dataset::get_complete_pass('overdue'), 'kind' => 'required', 'now' => $now,
                'until' => $now + self::DAYS * DAYSECS, 'under' => self::UNDER],
            '',
            'id, userid, courseid, due, progress'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row->userid . '-' . $row->courseid] = ['userid' => (int) $row->userid, 'courseid' => (int) $row->courseid,
                'anchor' => (int) $row->due, 'facts' => ['due' => (int) $row->due]];
        }
        $rows->close();
        return membership::without_teachers($out);
    }
}
