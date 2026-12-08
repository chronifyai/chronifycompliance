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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;

/**
 * Notifications for the teachers of a course.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class teacher_base extends notification {
    /**
     * Receiver.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::TEACHER;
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
     * Who gets it.
     *
     * @return string
     */
    public function get_who(): string {
        return get_string('notify:who:teachers', self::C);
    }

    /**
     * Teachers of courses, from the Needs grading data.
     *
     * @param int[] $courseids
     * @return array Course id => teacher ids.
     */
    protected static function teachers(array $courseids): array {
        global $DB;
        $out = [];
        $pass = dataset::get_complete_pass('grading');
        foreach (array_chunk(array_unique($courseids), 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $rows = $DB->get_recordset_select(
                'local_chronifycompliance_gteacher',
                "pass = :pass AND teacherid > 0 AND courseid {$insql}",
                $params + ['pass' => $pass],
                '',
                'id, courseid, teacherid'
            );
            foreach ($rows as $row) {
                $out[(int) $row->courseid][] = (int) $row->teacherid;
            }
            $rows->close();
        }
        return $out;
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
        foreach (array_chunk(array_unique($courseids), 1000) as $chunk) {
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
     * One item per course with a problem, to its teachers.
     *
     * @param array $settings
     * @param array $found Course id => key, a, level and url (the course when not given): teachers may not have access
     *     to the plugin's pages, so links go to Moodle™ itself.
     * @return item[]
     */
    protected static function to_teachers(array $settings, array $found): array {
        $found = array_filter($found, fn($c) => self::covers($settings, $c), ARRAY_FILTER_USE_KEY);
        if (!$found) {
            return [];
        }
        $teachers = self::teachers(array_keys($found));
        $names = self::names(array_keys($found));
        $items = [];
        foreach ($found as $courseid => $f) {
            if (empty($teachers[$courseid])) {
                continue;
            }
            $items[] = new item(
                $f['key'],
                $teachers[$courseid],
                ['course' => $names[$courseid] ?? ''] + $f['a'],
                $f['url'] ?? new \moodle_url('/course/view.php', ['id' => $courseid]),
                $f['level'] ?? 1,
                $courseid
            );
        }
        return $items;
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
