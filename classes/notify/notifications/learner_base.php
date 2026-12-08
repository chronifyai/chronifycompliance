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

use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;

/**
 * Notifications that reach learners directly. Only an administrator can turn them on, and each stops when the learner
 * finishes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class learner_base extends notification {
    /**
     * Receiver.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::LEARNER;
    }

    /**
     * About courses.
     *
     * @return bool
     */
    public function uses_courses(): bool {
        return true;
    }

    /**
     * Course names.
     *
     * @param int[] $courseids
     * @return string[] Course id => name.
     */
    protected static function names(array $courseids): array {
        global $DB;
        $out = [];
        foreach (array_chunk(array_unique(array_filter($courseids)), 1000) as $chunk) {
            foreach ($DB->get_records_list('course', 'id', $chunk, '', 'id, fullname') as $c) {
                $out[(int) $c->id] = format_string($c->fullname);
            }
        }
        return $out;
    }

    /**
     * Whether a course is covered by the settings.
     *
     * @param array $settings
     * @param int $courseid
     * @return bool
     */
    protected static function covers(array $settings, int $courseid): bool {
        $chosen = array_map('intval', (array) ($settings['courses'] ?? []));
        return !$chosen || in_array($courseid, $chosen, true);
    }

    /**
     * SQL that leaves out the teachers of the course (enrolments include them).
     *
     * @param string $alias Table or alias with courseid and userid.
     * @return array [sql, params]
     */
    protected static function not_teacher(string $alias): array {
        return ["NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_gteacher} gt
                 WHERE gt.pass = :gtpass AND gt.courseid = {$alias}.courseid AND gt.teacherid = {$alias}.userid)",
            ['gtpass' => \local_chronifycompliance\data\dataset::get_complete_pass('grading')]];
    }

    /**
     * The course page.
     *
     * @param int $courseid
     * @return \moodle_url
     */
    protected static function course_url(int $courseid): \moodle_url {
        return $courseid ? new \moodle_url('/course/view.php', ['id' => $courseid]) : new \moodle_url('/my/');
    }

    /**
     * A date in words, the site's way.
     *
     * @param int $time
     * @return string
     */
    protected static function date(int $time): string {
        return userdate($time, get_string('strftimedate', 'langconfig'));
    }

    /**
     * An example for the preview.
     *
     * @param \stdClass $user
     * @param array $a
     * @return item
     */
    protected static function example(\stdClass $user, array $a): item {
        return new item(
            'sample',
            [(int) $user->id],
            ['course' => get_string('notify:examplecourse', self::C)] + $a,
            new \moodle_url('/course/view.php', ['id' => SITEID])
        );
    }
}
