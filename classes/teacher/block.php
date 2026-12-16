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

namespace local_chronifycompliance\teacher;

use local_chronifycompliance\course\engagement;
use local_chronifycompliance\course\message;
use local_chronifycompliance\course\summary;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\local\scope;
use local_chronifycompliance\output\course_view;
use moodle_url;

/**
 * What a teacher sees inside Moodle (TeacherBlock board): this course this week on the course page, or their courses
 * on the Dashboard. Stuck, to grade, not started and unanswered posts, the next thing to do, and Ask about this course.
 * Read from the plugin's own tables. Shown by the block plugin block_chronifycompliance, or by the plugin itself above
 * the course content when the setting is on.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var string Setting: show the panel on course pages without the block plugin. */
    public const SETTING = 'teacherpanel';
    /** @var string Setting: show the panel on the Dashboard without the block plugin. */
    public const SETTING_MY = 'teacherpanelmy';
    /** @var int Courses added up on the Dashboard. */
    public const MAX_COURSES = 30;

    /**
     * Whether the person may see the block for a course: the course report capability, by course or category.
     *
     * @param int $courseid
     * @return bool
     */
    public static function can_see_course(int $courseid): bool {
        if ($courseid <= 0 || $courseid === (int) SITEID) {
            return false;
        }
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        return $context && has_any_capability(['local/chronifycompliance:viewcoursereport',
            'local/chronifycompliance:viewcategoryreport'], $context);
    }

    /**
     * The figures of one course.
     *
     * @param int $courseid
     * @param int|null $now
     * @return array atrisk (count, tally of first reasons), stuck (count, top), grading, notstarted, unanswered
     */
    public static function figures(int $courseid, ?int $now = null): array {
        global $DB;
        $notstarted = (int) $DB->count_records_select(
            \local_chronifycompliance\data\datasets\progress::TABLE,
            'pass = :pass AND courseid = :courseid AND timecompleted = 0 AND lastaccess = 0 AND done = 0',
            ['pass' => dataset::get_complete_pass('progress'), 'courseid' => $courseid]
        );
        $high = (int) (new \local_chronifycompliance\report\risk_score())->get('risk_band_high');
        $reasons = $DB->get_fieldset_select(
            \local_chronifycompliance\data\datasets\progress::TABLE,
            'reasons',
            'pass = :pass AND courseid = :courseid AND timecompleted = 0 AND dismissed = 0 AND risk >= :high',
            ['pass' => dataset::get_complete_pass('progress'), 'courseid' => $courseid, 'high' => $high]
        );
        return [
            'atrisk' => ['count' => count($reasons), 'tally' => self::tally($reasons)],
            'stuck' => summary::stuck($courseid, $now),
            'grading' => summary::grading($courseid, $now)['waiting'],
            'notstarted' => $notstarted,
            'unanswered' => engagement::unanswered($courseid, $now)['total'],
        ];
    }

    /**
     * Template data for the block of a course.
     *
     * @param \stdClass $course
     * @param int|null $now
     * @return array
     */
    public static function for_course(\stdClass $course, ?int $now = null): array {
        $id = (int) $course->id;
        $f = self::figures($id, $now);
        $next = self::next($id, $f);
        $actions = [];
        $canmessage = \local_chronifycompliance\local\features::on('messages')
            && has_capability('local/chronifycompliance:sendcoursemessage', \context_course::instance($id));
        if ($f['stuck']['count'] && $canmessage) {
            $actions[] = ['text' => get_string('teacherblock:message', self::C, $f['stuck']['count']), 'button' => true,
                'url' => course_view::url($id, course_view::TAB_LEARNERS, ['message' => message::STUCK, 'f' => message::STUCK])
                    ->out(false)];
        }
        $context = \context_course::instance($id);
        if (has_capability(\local_chronifycompliance\reach\reachout::CAPABILITY, $context)) {
            $reach = \local_chronifycompliance\reach\reachout::count_course($id, $now);
            if ($reach) {
                $actions[] = ['text' => get_string('teacherblock:reachout', self::C, $reach), 'button' => false,
                    'url' => (new \moodle_url('/local/chronifycompliance/reachout.php', ['course' => $id]))->out(false)];
            }
        }
        $actions[] = ['text' => get_string('teacherblock:report', self::C), 'button' => false,
            'url' => course_view::url($id)->out(false)];
        return self::context(
            get_string('teacherblock:title', self::C),
            get_string('teacherblock:ask', self::C),
            $id,
            $f,
            $next,
            $actions
        );
    }

    /**
     * Template data for the Dashboard: the person's courses added up, and the next thing in the course that most needs it.
     *
     * @param int|null $now
     * @return array|null Null when the person teaches no course in view.
     */
    public static function for_dashboard(?int $now = null): ?array {
        $scope = scope::for_user();
        if ($scope->site || !$scope->covers_courses()) {
            return null;
        }
        $ids = array_slice($scope->course_ids() ?? [], 0, self::MAX_COURSES);
        if (!$ids) {
            return null;
        }
        $total = ['atrisk' => ['count' => 0, 'tally' => []], 'stuck' => ['count' => 0, 'top' => null], 'grading' => 0,
            'notstarted' => 0, 'unanswered' => 0];
        $best = null;
        foreach ($ids as $id) {
            $f = self::figures($id, $now);
            $total['atrisk']['count'] += $f['atrisk']['count'];
            foreach ($f['atrisk']['tally'] as $reason => $n) {
                $total['atrisk']['tally'][$reason] = ($total['atrisk']['tally'][$reason] ?? 0) + $n;
            }
            $total['stuck']['count'] += $f['stuck']['count'];
            $total['grading'] += $f['grading'];
            $total['notstarted'] += $f['notstarted'];
            $total['unanswered'] += $f['unanswered'];
            $weight = $f['stuck']['count'] * 3 + $f['grading'] + $f['unanswered'];
            if ($weight && (!$best || $weight > $best[0])) {
                $best = [$weight, $id, $f];
            }
        }
        $next = $best ? self::next($best[1], $best[2], true) : get_string('teacherblock:next:none', self::C);
        $actions = [['text' => $best ? get_string('teacherblock:open', self::C, self::course_name($best[1]))
            : get_string('teacherblock:reports', self::C), 'button' => false,
            'url' => ($best ? course_view::url($best[1]) : new moodle_url('/local/chronifycompliance/reports.php'))->out(false)]];
        return self::context(
            get_string('teacherblock:title:my', self::C),
            get_string('teacherblock:ask:my', self::C),
            0,
            $total,
            $next,
            $actions
        );
    }

    /**
     * The At risk box: the count and the most common first reason, or null when nobody is at risk.
     *
     * @param array $atrisk count, tally
     * @return array|null
     */
    private static function at_risk(array $atrisk): ?array {
        if (!$atrisk['count']) {
            return null;
        }
        $tally = $atrisk['tally'];
        arsort($tally);
        $top = array_key_first($tally);
        $why = $top === null ? '' : get_string('teacherblock:atrisk:most', self::C, get_string('risk:short:' . $top, self::C));
        return ['count' => number_format($atrisk['count']), 'why' => $why];
    }

    /**
     * How many at risk learners have each reason first.
     *
     * @param array $reasons Comma separated reason codes, one per learner.
     * @return array Reason => count.
     */
    private static function tally(array $reasons): array {
        $tally = [];
        foreach ($reasons as $list) {
            $first = explode(',', (string) $list)[0];
            if ($first !== '') {
                $tally[$first] = ($tally[$first] ?? 0) + 1;
            }
        }
        return $tally;
    }

    /**
     * The next thing to do in a course.
     *
     * @param int $courseid
     * @param array $f From figures().
     * @param bool $named Whether to name the course.
     * @return string
     */
    private static function next(int $courseid, array $f, bool $named = false): string {
        $prefix = $named ? self::course_name($courseid) . ': ' : '';
        $top = $f['stuck']['top'];
        if ($top) {
            $text = get_string('teacherblock:next:stuck', self::C, (object) ['count' => $top['count'],
                'activity' => $top['name'], 'days' => summary::STUCK_DAYS]);
            $question = summary::weakest_question($courseid);
            if ($question) {
                $text .= ' ' . get_string('teacherblock:next:question', self::C, format_string($question->name));
            }
            return $prefix . $text;
        }
        if ($f['grading']) {
            return $prefix . get_string('teacherblock:next:grading', self::C, $f['grading']);
        }
        if ($f['unanswered']) {
            return $prefix . get_string('teacherblock:next:unanswered', self::C, $f['unanswered']);
        }
        if ($f['notstarted']) {
            return $prefix . get_string('teacherblock:next:notstarted', self::C, $f['notstarted']);
        }
        return get_string('teacherblock:next:none', self::C);
    }

    /**
     * A course's name.
     *
     * @param int $courseid
     * @return string
     */
    private static function course_name(int $courseid): string {
        global $DB;
        return format_string(
            (string) $DB->get_field('course', 'fullname', ['id' => $courseid]),
            true,
            ['context' => \context_system::instance()]
        );
    }

    /**
     * The template context.
     *
     * @param string $title
     * @param string $placeholder
     * @param int $courseid 0 on the Dashboard.
     * @param array $f
     * @param string $next
     * @param array $actions
     * @return array
     */
    private static function context(
        string $title,
        string $placeholder,
        int $courseid,
        array $f,
        string $next,
        array $actions
    ): array {
        $tiles = [];
        foreach (
            ['stuck' => $f['stuck']['count'], 'grading' => $f['grading'], 'notstarted' => $f['notstarted'],
                'unanswered' => $f['unanswered']] as $key => $value
        ) {
            $tiles[] = ['label' => get_string('teacherblock:tile:' . $key, self::C), 'value' => number_format($value)];
        }
        return [
            'title' => $title,
            'placeholder' => $placeholder,
            'askurl' => (new moodle_url('/local/chronifycompliance/ask.php'))->out(false),
            'courseid' => $courseid ?: null,
            'tiles' => $tiles,
            'atrisk' => self::at_risk($f['atrisk']),
            'next' => $next,
            'actions' => $actions,
        ];
    }
}
