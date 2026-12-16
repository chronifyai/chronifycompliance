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

namespace local_chronifycompliance\content;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\fix\label_dismiss;
use local_chronifycompliance\output\course_view;
use moodle_url;

/**
 * The course report's Content tab (CRContent board): the findings worst first, each with its number, why it matters,
 * the fix and Dismiss; and the same as CSV.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class view {
    /** @var string Filter of dismissed findings. */
    public const DISMISSED = 'dismissed';
    /** @var string[] Filters in the order of the segments. */
    public const FILTERS = [finder::TROUBLE, finder::DEADEND, finder::QUESTION, finder::SKIPPED, finder::SLOW];
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Findings of a course, worst first, with their dismissal if any.
     *
     * @param int $courseid
     * @return \stdClass[] Each a content row with facts decoded, key and dismissal (or null).
     */
    public static function findings(int $courseid): array {
        global $DB;
        $rows = $DB->get_records(finder::TABLE, ['courseid' => $courseid], 'id');
        $dismissals = [];
        foreach (
            $DB->get_records(label_dismiss::TABLE, ['kind' => label_dismiss::KIND_CONTENT, 'courseid' => $courseid,
                'timeended' => 0], 'id') as $d
        ) {
            $dismissals[(int) $d->itemid] = $d;
        }
        $order = array_flip(finder::KINDS);
        $out = [];
        foreach ($rows as $row) {
            $row->facts = (array) json_decode((string) $row->facts, true);
            $row->key = finder::key($row->kind, (int) $row->itemid);
            $row->dismissal = $dismissals[$row->key] ?? null;
            $out[] = $row;
        }
        usort($out, fn($a, $b) => [$order[$a->kind], $a->id] <=> [$order[$b->kind], $b->id]);
        return $out;
    }

    /**
     * Findings that need fixing, for the tab's count: dead ends, trouble and questions most get wrong or that point
     * the wrong way, not dismissed.
     *
     * @param int $courseid
     * @return int
     */
    public static function count_to_fix(int $courseid): int {
        return count(array_filter(self::findings($courseid), fn($f) => !$f->dismissal && (in_array(
            $f->kind,
            [finder::DEADEND, finder::TROUBLE],
            true
        ) || ($f->kind === finder::QUESTION
            && ($f->facts['type'] ?? '') !== 'flat'))));
    }

    /**
     * Tags for the Activities tab: skipped and slow per course module, not dismissed.
     *
     * @param int $courseid
     * @return array Course module id => [kind => value]
     */
    public static function tags(int $courseid): array {
        $out = [];
        foreach (self::findings($courseid) as $f) {
            if (!$f->dismissal && in_array($f->kind, [finder::SKIPPED, finder::SLOW], true)) {
                $out[(int) $f->cmid][$f->kind] = (float) $f->value;
            }
        }
        return $out;
    }

    /**
     * Template context of the tab.
     *
     * @param \stdClass $course
     * @param string $filter '' for all, a kind or DISMISSED.
     * @param int $learners Learners of the course.
     * @param bool $candismiss
     * @return array
     */
    public static function export(\stdClass $course, string $filter, int $learners, bool $candismiss): array {
        $id = (int) $course->id;
        $all = self::findings($id);
        $active = array_values(array_filter($all, fn($f) => !$f->dismissal));
        $dismissed = array_values(array_filter($all, fn($f) => (bool) $f->dismissal));
        $shown = $filter === self::DISMISSED ? $dismissed : ($filter === '' ? $active
            : array_values(array_filter($active, fn($f) => $f->kind === $filter)));
        $critical = count(array_filter($active, fn($f) => in_array($f->kind, [finder::DEADEND, finder::TROUBLE], true)));
        $affected = array_sum(array_map(fn($f) => (int) $f->learners, $active));
        $questions = count(array_filter($active, fn($f) => $f->kind === finder::QUESTION));
        $segments = [['label' => get_string('content:filter:all', self::C), 'count' => count($active),
            'url' => course_view::url($id, course_view::TAB_CONTENT)->out(false), 'active' => $filter === '']];
        foreach (self::FILTERS as $kind) {
            $n = count(array_filter($active, fn($f) => $f->kind === $kind));
            $segments[] = ['label' => get_string('content:filter:' . $kind, self::C), 'count' => $n,
                'url' => course_view::url($id, course_view::TAB_CONTENT, ['f' => $kind])->out(false),
                'active' => $filter === $kind];
        }
        $seen = [];
        $rows = [];
        foreach ($shown as $i => $f) {
            $rows[] = self::row($course, $f, $i + 1, !isset($seen[$f->kind]), $candismiss, $filter);
            $seen[$f->kind] = true;
        }
        return [
            'numbers' => [
                ['label' => get_string('content:num:findings', self::C), 'value' => count($active),
                    'sub' => get_string('content:num:critical', self::C, $critical), 'tone' => $critical ? 'crit' : ''],
                ['label' => get_string('content:num:affected', self::C), 'value' => number_format($affected),
                    'sub' => $learners ? get_string('content:num:share', self::C, (int) round($affected / $learners * 100))
                        : '', 'tone' => $affected ? 'warn' : ''],
                ['label' => get_string('content:num:questions', self::C), 'value' => $questions,
                    'sub' => get_string('content:num:of', self::C, self::judged_questions($id)), 'tone' => ''],
                ['label' => get_string('content:num:dismissed', self::C), 'value' => count($dismissed),
                    'sub' => get_string('content:num:watched', self::C), 'tone' => ''],
            ],
            'segments' => $segments,
            'dismissedlink' => [
                'label' => get_string('content:dismissedlink', self::C, count($dismissed)),
                'url' => course_view::url($id, course_view::TAB_CONTENT, ['f' => self::DISMISSED])->out(false),
                'active' => $filter === self::DISMISSED,
            ],
            'csvurl' => course_view::url($id, course_view::TAB_CONTENT, ['csv' => 1])->out(false),
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'empty' => get_string($filter === self::DISMISSED ? 'content:none:dismissed' : 'content:none', self::C),
            'note' => get_string('content:note', self::C),
        ];
    }

    /**
     * Questions of the course with enough answers to judge.
     *
     * @param int $courseid
     * @return int
     */
    private static function judged_questions(int $courseid): int {
        global $DB;
        return $DB->count_records_select(
            \local_chronifycompliance\data\datasets\quizzes::TABLE_QUESTION,
            'pass = :pass AND courseid = :courseid AND attempts >= :min',
            ['pass' => dataset::get_complete_pass('quizzes'), 'courseid' => $courseid,
                'min' => \local_chronifycompliance\data\datasets\quizzes::MIN_JUDGED]
        );
    }

    /**
     * One finding as a row: what, why, the number, the fix and Dismiss.
     *
     * @param \stdClass $course
     * @param \stdClass $f
     * @param int $index
     * @param bool $first Whether it is the first of its kind (weaker ones of the same kind are grey).
     * @param bool $candismiss
     * @param string $filter
     * @return array
     */
    public static function row(
        \stdClass $course,
        \stdClass $f,
        int $index,
        bool $first,
        bool $candismiss,
        string $filter = ''
    ): array {
        global $DB;
        $id = (int) $course->id;
        $value = (float) $f->value;
        $name = format_string((string) $f->name, true, ['context' => \context_course::instance($id)]);
        $type = $f->facts['type'] ?? '';
        $a = (object) ['name' => $name, 'value' => self::number($value), 'base' => self::number((float) $f->base),
            'quiz' => format_string((string) ($f->facts['quiz'] ?? '')), 'learners' => (int) $f->learners];
        $action = null;
        $primary = false;
        switch ($f->kind) {
            case finder::DEADEND:
                $tone = 'crit';
                $title = get_string('content:deadend', self::C, $a);
                $detail = trim(($f->facts['problem'] ?? '') . ' ' . get_string('content:deadend:wait', self::C, $a));
                $number = (string) (int) $value;
                $unit = get_string('content:unit:blocked', self::C);
                $action = [get_string('dashboard:fixforme', self::C),
                    \local_chronifycompliance\local\finding_link::url_of((int) ($f->facts['finding'] ?? 0))
                        ?? new moodle_url('/local/chronifycompliance/course.php', ['id' => $f->courseid, 'tab' => 'problems'])];
                $primary = true;
                break;
            case finder::TROUBLE:
                $tone = 'crit';
                $title = get_string('content:trouble', self::C, $a);
                if (!empty($f->facts['changed'])) {
                    $who = $DB->get_record('user', ['id' => (int) ($f->facts['by'] ?? 0)]);
                    $a->date = userdate((int) $f->facts['changed'], get_string('strftimedateshort', 'langconfig'));
                    $a->who = $who ? fullname($who) : get_string('content:someone', self::C);
                    $a->then = (int) ($f->facts['then'] ?? 0);
                    $detail = get_string('content:trouble:change', self::C, $a);
                    $action = [get_string('content:action:change', self::C), course_view::url($id, course_view::TAB_TIMELINE)];
                } else {
                    $a->then = (int) ($f->facts['then'] ?? 0);
                    $detail = get_string('content:trouble:window', self::C, $a);
                    $action = [get_string('content:action:dropoff', self::C), new moodle_url(
                        '/local/chronifycompliance/reports.php',
                        ['report' => 'dropoff', 'course' => $id]
                    )];
                }
                $number = (int) $value . '%';
                $unit = get_string('content:unit:leave', self::C);
                break;
            case finder::QUESTION:
                $tone = $type === 'flat' ? 'info' : 'warn';
                $title = get_string('content:question:' . $type, self::C, $a);
                $detail = get_string($type === 'flat' && (float) $f->base < 10 ? 'content:question:flat:easy'
                    : 'content:question:' . $type . ':why', self::C, $a);
                $number = $type === 'wrong' ? (int) $value . '%' : self::number($value, 2);
                $unit = get_string($type === 'wrong' ? 'content:unit:wrong' : 'content:unit:separation', self::C);
                $action = [get_string('content:action:question', self::C),
                    new moodle_url('/mod/quiz/edit.php', ['cmid' => (int) $f->cmid])];
                break;
            case finder::SKIPPED:
                $tone = $first ? 'warn' : 'info';
                $cm = get_fast_modinfo($course)->cms[(int) $f->cmid] ?? null;
                $a->type = $cm ? \core_text::strtolower(get_string('modulename', 'mod_' . $cm->modname)) : '';
                $a->opened = (int) ($f->facts['opened'] ?? 0);
                $title = get_string('content:skipped', self::C, $a);
                $detail = get_string('content:skipped:why', self::C, $a);
                $number = (int) $value . '%';
                $unit = get_string('content:unit:skip', self::C);
                $action = [get_string('content:action:settings', self::C),
                    new moodle_url('/course/modedit.php', ['update' => (int) $f->cmid])];
                break;
            default:
                $tone = $first ? 'warn' : 'info';
                $a->median = (int) round((int) ($f->facts['median'] ?? 0) / MINSECS);
                $a->around = (int) round((float) $f->base / MINSECS);
                $title = get_string('content:slow', self::C, $a);
                $detail = get_string('content:slow:why', self::C, $a);
                $number = self::number($value) . "\u{00D7}";
                $unit = get_string('content:unit:neighbours', self::C);
                $tab = \local_chronifycompliance\local\timetrack::enabled() ? course_view::TAB_TIME : course_view::TAB_ACTIVITIES;
                $action = [get_string('content:action:time', self::C), course_view::url($id, $tab)];
        }
        $reasons = [$f->kind, (string) $value];
        return [
            'index' => $index,
            'tone' => $tone,
            'tag' => \core_text::strtoupper(get_string('content:tag:' . $f->kind, self::C)),
            'title' => $title,
            'detail' => $detail,
            'number' => $number,
            'unit' => \core_text::strtoupper($unit),
            'action' => $action ? ['text' => $action[0], 'url' => $action[1]->out(false), 'primary' => $primary] : null,
            'dismiss' => $candismiss && !$f->dismissal ? ['key' => $f->key, 'reasons' => implode(',', $reasons),
                'filter' => $filter] : null,
            'undo' => $candismiss && $f->dismissal ? ['fixlogid' => (int) $f->dismissal->fixlogid, 'note' =>
                get_string('content:dismissedby', self::C, (object) ['date' => userdate(
                    (int) $f->dismissal->timecreated,
                    get_string('strftimedateshort', 'langconfig')
                )])] : null,
            'kind' => $f->kind,
            'csv' => [get_string('content:tag:' . $f->kind, self::C), $title, $detail, $number . ' ' . $unit],
        ];
    }

    /**
     * A number without trailing zeros, at most two decimals.
     *
     * @param float $value
     * @param int $decimals
     * @return string
     */
    private static function number(float $value, int $decimals = 1): string {
        return format_float($value, $decimals, true, true);
    }

    /**
     * Rows of the CSV: every finding, dismissed ones marked.
     *
     * @param \stdClass $course
     * @return array[]
     */
    public static function csv(\stdClass $course): array {
        $out = [[get_string('content:csv:kind', self::C), get_string('content:csv:what', self::C),
            get_string('content:csv:why', self::C), get_string('content:csv:number', self::C),
            get_string('content:csv:dismissed', self::C)]];
        foreach (self::findings((int) $course->id) as $i => $f) {
            $row = self::row($course, $f, $i + 1, true, false);
            $out[] = array_merge($row['csv'], [$f->dismissal ? get_string('yes') : '']);
        }
        return $out;
    }
}
