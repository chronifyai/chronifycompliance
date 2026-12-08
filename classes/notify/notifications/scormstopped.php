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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\notify\item;

/**
 * SCORM problems: daily, to the teachers of a course whose SCORM activities do not record progress or completion as
 * they should. Told again when more are found.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scormstopped extends teacher_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'scormstopped';
    }

    /**
     * Daily, after the nightly scan.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'count', 'link'];
    }

    /**
     * Courses with open SCORM warnings or criticals.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $checks = array_keys(check_registry::get_checks(null, false, [base_check::PACK_SCORM]));
        if (!$checks) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($checks, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql_menu(
            "SELECT courseid, COUNT(1) FROM {" . finding_store::TABLE . "}
              WHERE courseid <> :site AND status = :open AND severity >= :severity AND checkid {$insql}
           GROUP BY courseid",
            $params + ['site' => SITEID, 'open' => 'open', 'severity' => base_check::SEVERITY_WARNING]
        );
        $found = [];
        foreach ($rows as $courseid => $count) {
            $found[(int) $courseid] = ['key' => 'sc' . $courseid, 'a' => ['count' => (int) $count], 'level' => (int) $count];
        }
        return self::to_teachers($settings, $found);
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['count' => 2]);
    }
}
