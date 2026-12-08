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
use local_chronifycompliance\data\datasets\timespent;
use local_chronifycompliance\data\datasets\usertime;
use local_chronifycompliance\local\timetrack;
use moodle_url;
use stdClass;

/**
 * Learners completed the course in a fraction of the usual active time: they may have clicked through it.
 *
 * In the last 90 days at least 3 learners completed with less than a quarter of the usual time, the median time of
 * everyone who completed the course, once at least 10 have. The same rule gives the FAST tag on Course progress.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class completedfast extends course_check {
    /** @var int Days back that count. */
    public const DAYS = 90;
    /** @var int Fewest fast completions that give a finding. */
    public const MIN_FAST = 3;

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'completedfast';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_WARNING;
    }

    /**
     * Only courses with completion on, on sites that measure time.
     *
     * @param stdClass $course
     * @return bool
     */
    public function applies_to_course(stdClass $course): bool {
        return !empty($course->enablecompletion) && timetrack::enabled();
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        global $DB;
        $courseid = (int) $context->course->id;
        $completed = $DB->get_records_select_menu(
            'course_completions',
            'course = :course AND timecompleted > 0',
            ['course' => $courseid],
            '',
            'userid, timecompleted'
        );
        if (count($completed) < usertime::MIN_COMPLETERS) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($completed), SQL_PARAMS_NAMED);
        $params['courseid'] = $courseid;
        $seconds = $DB->get_records_sql_menu(
            "SELECT t.userid, SUM(t.seconds) FROM " . timetrack::days_sql() . " t
              WHERE t.courseid = :courseid AND t.userid {$insql}
           GROUP BY t.userid",
            $params
        );
        $times = [];
        foreach (array_keys($completed) as $userid) {
            $times[$userid] = (int) ($seconds[$userid] ?? 0);
        }
        $usual = timespent::median_of(array_values($times));
        $since = time() - self::DAYS * DAYSECS;
        $fast = 0;
        foreach ($times as $userid => $time) {
            if (
                (int) $completed[$userid] >= $since
                    && usertime::pace($time, true, $usual, count($times)) === usertime::PACE_FAST
            ) {
                $fast++;
            }
        }
        if ($fast < self::MIN_FAST) {
            return [];
        }
        $url = new moodle_url(
            '/local/chronifycompliance/reports.php',
            ['report' => 'courseprogress', 'course' => $courseid, 'x[pace]' => usertime::PACE_FAST]
        );
        $a = ['count' => $fast, 'days' => self::DAYS, 'usual' => \local_chronifycompliance\report\base_report::active_time($usual)];
        return [$this->make_finding(
            $courseid,
            'check:completedfast:message',
            $a,
            ['url' => $url->out(false), 'urlstr' => 'check:completedfast:link']
        )];
    }
}
