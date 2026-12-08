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

namespace local_chronifycompliance\local;

/**
 * Course readiness: eight things a course needs before learners arrive. Shared by the readiness checks of the
 * Completion pack (one course at a time) and the readiness dataset of the Course readiness report (courses in batches).
 * Read only.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readiness {
    /** @var string A teacher is enrolled. */
    public const TEACHER = 'teacher';
    /** @var string Learners are enrolled. */
    public const LEARNERS = 'learners';
    /** @var string Learners can see the course. */
    public const VISIBLE = 'visible';
    /** @var string The course has an end date. */
    public const ENDDATE = 'enddate';
    /** @var string The course has enough activities. */
    public const ACTIVITIES = 'activities';
    /** @var string No section is empty. */
    public const SECTIONS = 'sections';
    /** @var string Completion tracking is on. */
    public const COMPLETION = 'completion';
    /** @var string No broken link found by the link check. */
    public const LINKS = 'links';
    /** @var string[] Items in the order of the report. */
    public const ITEMS = [self::TEACHER, self::LEARNERS, self::VISIBLE, self::ENDDATE, self::ACTIVITIES, self::SECTIONS,
        self::COMPLETION, self::LINKS];
    /** @var int Fewest activities a ready course has. */
    public const MIN_ACTIVITIES = 3;
    /** @var int Days ahead that count as starting soon. */
    public const SOON_DAYS = 30;
    /** @var string[] Modules that are not activities for learners. */
    private const NOT_ACTIVITIES = ['label', 'qbank'];

    /**
     * Whether a course starts within the next 30 days.
     *
     * @param \stdClass $course With startdate.
     * @param int|null $now
     * @return bool
     */
    public static function starts_soon(\stdClass $course, ?int $now = null): bool {
        $now ??= time();
        return (int) $course->startdate > $now && (int) $course->startdate <= $now + self::SOON_DAYS * DAYSECS;
    }

    /**
     * The state of each item for courses.
     *
     * @param \stdClass[] $courses With id, visible, enddate, enablecompletion.
     * @return array Course id => ['teachers' => int, 'learners' => int, 'gaps' => item => details (empty when ready)].
     */
    public static function evaluate(array $courses): array {
        global $DB;
        if (!$courses) {
            return [];
        }
        $ids = array_map(fn($c) => (int) $c->id, $courses);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $teachers = \local_chronifycompliance\data\datasets\grading::teachers($ids);
        $learners = array_map('intval', $DB->get_records_sql_menu(
            "SELECT e.courseid, COUNT(DISTINCT ue.userid)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid AND e.status = 0
               JOIN {user} u ON u.id = ue.userid AND u.deleted = 0 AND u.suspended = 0
               JOIN {context} ctx ON ctx.instanceid = e.courseid AND ctx.contextlevel = :level
               JOIN {role_assignments} ra ON ra.contextid = ctx.id AND ra.userid = ue.userid
               JOIN {role} r ON r.id = ra.roleid AND r.archetype = :archetype
              WHERE e.courseid {$insql} AND ue.status = 0 AND (ue.timeend = 0 OR ue.timeend > :now)
           GROUP BY e.courseid",
            $params + ['level' => CONTEXT_COURSE, 'archetype' => 'student', 'now' => time()]
        ));
        [$modsql, $modparams] = $DB->get_in_or_equal(self::NOT_ACTIVITIES, SQL_PARAMS_NAMED, 'mod', false);
        $activities = array_map('intval', $DB->get_records_sql_menu(
            "SELECT cm.course, COUNT(1)
               FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module
              WHERE cm.course {$insql} AND cm.deletioninprogress = 0 AND m.name {$modsql}
           GROUP BY cm.course",
            $params + $modparams
        ));
        $tracked = array_map('intval', $DB->get_records_sql_menu(
            "SELECT course, COUNT(1) FROM {course_modules}
              WHERE course {$insql} AND completion > 0 AND deletioninprogress = 0 GROUP BY course",
            $params
        ));
        // Sections after the first with nothing in them; subsections (Moodle 5) are not counted.
        $hascomponent = isset($DB->get_columns('course_sections')['component']);
        $empty = [];
        $rs = $DB->get_recordset_sql(
            "SELECT cs.id, cs.course, cs.section, cs.name
               FROM {course_sections} cs
              WHERE cs.course {$insql} AND cs.section > 0 AND (cs.sequence IS NULL OR cs.sequence = '')"
                . ($hascomponent ? ' AND cs.component IS NULL' : '') . "
           ORDER BY cs.course, cs.section",
            $params
        );
        foreach ($rs as $r) {
            $empty[(int) $r->course][] = (int) $r->section;
        }
        $rs->close();
        $links = array_map('intval', $DB->get_records_sql_menu(
            "SELECT courseid, COUNT(1) FROM {local_chronifycompliance_link}
              WHERE courseid {$insql} AND status = 1 GROUP BY courseid",
            $params
        ));

        $out = [];
        foreach ($courses as $course) {
            $id = (int) $course->id;
            $gaps = [];
            if (empty($teachers[$id])) {
                $gaps[self::TEACHER] = [];
            }
            if (empty($learners[$id])) {
                $gaps[self::LEARNERS] = [];
            }
            if (empty($course->visible)) {
                $gaps[self::VISIBLE] = [];
            }
            if (empty($course->enddate)) {
                $gaps[self::ENDDATE] = [];
            }
            if (($activities[$id] ?? 0) < self::MIN_ACTIVITIES) {
                $gaps[self::ACTIVITIES] = ['count' => $activities[$id] ?? 0];
            }
            if (!empty($empty[$id])) {
                $gaps[self::SECTIONS] = ['sections' => $empty[$id]];
            }
            if (empty($course->enablecompletion)) {
                $gaps[self::COMPLETION] = ['tracked' => $tracked[$id] ?? 0];
            }
            if (!empty($links[$id])) {
                $gaps[self::LINKS] = ['count' => $links[$id]];
            }
            $out[$id] = ['teachers' => count($teachers[$id] ?? []), 'learners' => $learners[$id] ?? 0, 'gaps' => $gaps];
        }
        return $out;
    }
}
