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

namespace local_chronifycompliance\warn;

/**
 * Term dates per course category. A category's term also covers its subcategories unless they have their own. The
 * early warnings count from the first week of the current term.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class terms {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_term';

    /** @var array|null Terms of this request, by category. */
    private static ?array $bycategory = null;

    /**
     * Every term, newest first within each category.
     *
     * @return \stdClass[]
     */
    public static function all(): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, null, 'categoryid, timestart DESC'));
    }

    /**
     * Add or change a term.
     *
     * @param int $id 0 for a new term.
     * @param int $categoryid
     * @param string $name
     * @param int $start
     * @param int $end
     * @param int $userid
     * @return int Id.
     */
    public static function save(int $id, int $categoryid, string $name, int $start, int $end, int $userid): int {
        global $DB;
        if (!$DB->record_exists('course_categories', ['id' => $categoryid]) || $end <= $start) {
            throw new \moodle_exception('invalidparameter');
        }
        $record = ['categoryid' => $categoryid, 'name' => \core_text::substr(trim(clean_param($name, PARAM_TEXT)), 0, 100),
            'timestart' => $start, 'timeend' => $end, 'timemodified' => time(), 'usermodified' => $userid];
        self::$bycategory = null;
        if ($id && $DB->record_exists(self::TABLE, ['id' => $id])) {
            $DB->update_record(self::TABLE, ['id' => $id] + $record);
            return $id;
        }
        return (int) $DB->insert_record(self::TABLE, $record);
    }

    /**
     * Delete a term.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id]);
        self::$bycategory = null;
    }

    /**
     * The term of a category now: its own or its nearest parent's that has begun and not ended; else the last that
     * began.
     *
     * @param int $categoryid
     * @param int|null $now
     * @return \stdClass|null
     */
    public static function for_category(int $categoryid, ?int $now = null): ?\stdClass {
        global $DB;
        $now ??= time();
        if (self::$bycategory === null) {
            self::$bycategory = [];
            foreach (self::all() as $term) {
                self::$bycategory[(int) $term->categoryid][] = $term;
            }
        }
        if (!self::$bycategory) {
            return null;
        }
        $path = $DB->get_field('course_categories', 'path', ['id' => $categoryid]);
        if ($path === false) {
            return null;
        }
        foreach (array_reverse(array_filter(explode('/', $path))) as $id) {
            $started = array_filter(self::$bycategory[(int) $id] ?? [], fn($t) => (int) $t->timestart <= $now);
            if (!$started) {
                continue;
            }
            foreach ($started as $term) {
                if ((int) $term->timeend >= $now) {
                    return $term;
                }
            }
            return reset($started);
        }
        return null;
    }

    /**
     * The term of a course now, from its category.
     *
     * @param int $courseid
     * @param int|null $now
     * @return \stdClass|null
     */
    public static function for_course(int $courseid, ?int $now = null): ?\stdClass {
        global $DB;
        $category = $DB->get_field('course', 'category', ['id' => $courseid]);
        return $category === false ? null : self::for_category((int) $category, $now);
    }

    /**
     * Forget the terms of this request (tests).
     */
    public static function reset(): void {
        self::$bycategory = null;
    }
}
