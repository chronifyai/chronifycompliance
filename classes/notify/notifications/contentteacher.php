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

use local_chronifycompliance\content\finder;
use local_chronifycompliance\notify\item;

/**
 * Content needs a look: to the teachers of a course when an activity becomes a dead end, more learners start to leave
 * at it, or most get a question wrong. Once per finding; forgotten when the finding goes.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class contentteacher extends teacher_base {
    /** @var string[] Kinds told. */
    public const KINDS = [finder::DEADEND, finder::TROUBLE, finder::QUESTION];
    /** @var string Dismissals of content findings. */
    private const DISMISS = \local_chronifycompliance\fix\label_dismiss::KIND_CONTENT;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'contentteacher';
    }

    /**
     * Daily, after the night's content check.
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
        return ['firstname', 'course', 'finding', 'detail', 'link'];
    }

    /**
     * One item per finding.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::KINDS, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_select(finder::TABLE, "kind {$insql}", $params, 'courseid, id');
        $bycourse = [];
        foreach ($rows as $row) {
            if (self::covers($settings, (int) $row->courseid)) {
                $bycourse[(int) $row->courseid][] = $row;
            }
        }
        if (!$bycourse) {
            return [];
        }
        $teachers = self::teachers(array_keys($bycourse));
        $items = [];
        foreach ($bycourse as $courseid => $list) {
            if (empty($teachers[$courseid])) {
                continue;
            }
            $course = get_course($courseid);
            foreach ($list as $f) {
                $f->key = finder::key($f->kind, (int) $f->itemid);
                if (\local_chronifycompliance\fix\label_dismiss::current(self::DISMISS, $courseid, 0, $f->key)) {
                    continue;
                }
                $f->facts = (array) json_decode((string) $f->facts, true);
                $f->dismissal = null;
                $row = \local_chronifycompliance\content\view::row($course, $f, 0, true, false);
                $items[] = new item(
                    'k' . $courseid . ':' . $f->key,
                    array_values(array_unique($teachers[$courseid])),
                    ['course' => format_string($course->fullname), 'finding' => $row['title'], 'detail' => $row['detail']],
                    new \moodle_url('/course/view.php', ['id' => $courseid]),
                    1,
                    $courseid
                );
            }
        }
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['finding' => get_string('notify:contentteacher:examplefinding', self::C),
            'detail' => get_string('notify:contentteacher:exampledetail', self::C)]);
    }
}
