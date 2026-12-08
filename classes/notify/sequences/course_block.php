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

use local_chronifycompliance\notify\registry;

/**
 * Nudges for this course, on the course report's Training tab: each sequence on or off here, who is in it now, who moved
 * in the last 30 days, and the people in it (or who would join).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_block {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var int People listed under Who is in it. */
    public const SHOWN = 50;

    /**
     * Whether the current user may turn sequences on or off in a course: a teacher who can update it, or an
     * administrator of notifications, while sequences are on for the site.
     *
     * @param \context $context Course context.
     * @return bool
     */
    public static function can_switch(\context $context): bool {
        return sequence::site_on() && (has_capability('moodle/course:update', $context)
            || has_capability('local/chronifycompliance:managenotifications', \context_system::instance()));
    }

    /**
     * The steps in a few words: Day 3, day 7, then a note to you on day 14.
     *
     * @param sequence $s
     * @return string
     */
    public static function steps_text(sequence $s): string {
        $steps = array_values(registry::rule($s)->settings['steps']);
        $learner = array_values(array_filter($steps, fn($st) => $st['to'] === sequence::TO_LEARNER));
        $teacher = array_values(array_filter($steps, fn($st) => $st['to'] === sequence::TO_TEACHER));
        if ($steps && (int) $steps[0]['wait'] < 0) {
            $days = array_map(fn($st) => -(int) $st['wait'], $steps);
            $last = array_pop($days);
            return trim(get_string('seq:course:before', self::C, (object) ['days' => $days ? implode(', ', $days) : '',
                'last' => $last, 'and' => $days ? get_string('seq:course:and', self::C) : '']));
        }
        $parts = [];
        foreach ($learner as $i => $st) {
            $parts[] = get_string($i ? 'seq:course:dayn' : 'seq:course:day1', self::C, (int) $st['wait']);
        }
        $text = implode(', ', $parts);
        if ($teacher) {
            $text = get_string('seq:course:thenteacher', self::C, (object) ['steps' => $text,
                'day' => (int) $teacher[0]['wait']]);
        }
        return $text;
    }

    /**
     * Data for the block.
     *
     * @param \stdClass $course
     * @param string $list Sequence whose people are listed, '' for none.
     * @param int|null $now
     * @return array|null Null when the person may not see it.
     */
    public static function export(\stdClass $course, string $list = '', ?int $now = null): ?array {
        global $DB;
        $now ??= time();
        $context = \context_course::instance((int) $course->id);
        $can = self::can_switch($context);
        $siteon = sequence::site_on();
        $rows = [];
        $people = null;
        foreach (membership::listed() as $key => $s) {
            $on = membership::course_on($s, (int) $course->id) && registry::rule($s)->enabled;
            $in = $on ? membership::active($key, (int) $course->id) : [];
            $moved = $on ? $DB->count_records_select(
                membership::TABLE,
                'seqkey = :k AND courseid = :c AND timestopped >= :since AND reason IN (:m, :d)',
                ['k' => $key, 'c' => $course->id, 'since' => $now - 30 * DAYSECS, 'm' => membership::MOVED,
                    'd' => membership::COMPLETED]
            ) : 0;
            $url = new \moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id, 'tab' => 'training',
                'nudges' => $key]);
            $rows[] = [
                'key' => $key,
                'name' => $s->get_name(),
                'steps' => self::steps_text($s),
                'on' => $on,
                'in' => $on ? count($in) : '',
                'moved' => $on ? $moved : '',
                'link' => get_string($on ? 'seq:course:whoin' : 'seq:course:whowould', self::C),
                'url' => $url->out(false) . '#lcc-nudges',
            ];
            if ($list === $key) {
                $people = self::people($s, (int) $course->id, $on, $in, $now);
            }
        }
        return [
            'rows' => $rows,
            'canswitch' => $can,
            'siteoff' => !$siteon,
            'opensequences' => has_capability('local/chronifycompliance:managenotifications', \context_system::instance())
                ? (new \moodle_url('/local/chronifycompliance/notifications.php', ['tab' => 'sequences']))->out(false) : '',
            'people' => $people,
            'actionurl' => (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id]))->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * The people in a sequence in this course, or who would join if it were on.
     *
     * @param sequence $s
     * @param int $courseid
     * @param bool $on
     * @param \stdClass[] $in
     * @param int $now
     * @return array title, rows (name, url, detail), more
     */
    private static function people(sequence $s, int $courseid, bool $on, array $in, int $now): array {
        global $DB;
        $steps = array_values(registry::rule($s)->settings['steps']);
        if ($on) {
            $found = array_map(fn($m) => ['userid' => (int) $m->userid, 'step' => (int) $m->step], $in);
        } else {
            $found = array_map(fn($c) => ['userid' => $c['userid'], 'step' => 0], array_values($s->candidates([$courseid], $now)));
        }
        $total = count($found);
        $found = array_slice($found, 0, self::SHOWN);
        $users = $found ? $DB->get_records_list('user', 'id', array_column($found, 'userid')) : [];
        $rows = [];
        foreach ($found as $f) {
            if (!isset($users[$f['userid']])) {
                continue;
            }
            $rows[] = ['name' => fullname($users[$f['userid']]), 'url' => (new \moodle_url(
                '/local/chronifycompliance/person.php',
                ['id' => $f['userid']]
            ))->out(false), 'detail' => $f['step'] && isset($steps[$f['step'] - 1])
                ? get_string('seq:course:atstep', self::C, $s->step_title($steps[$f['step'] - 1]))
                : get_string($on ? 'seq:course:nostep' : 'seq:course:wouldjoin', self::C)];
        }
        return [
            'title' => get_string($on ? 'seq:course:intitle' : 'seq:course:wouldtitle', self::C, $s->get_name()),
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'more' => $total > count($rows) ? get_string('seq:course:more', self::C, $total - count($rows)) : '',
        ];
    }
}
