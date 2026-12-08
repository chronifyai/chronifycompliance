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

namespace local_chronifycompliance\ask;

/**
 * The question builder: who, what, where, when and group by, turned into a question of the pool with its details.
 *
 * Each "what" lists questions of the pool from the most specific to the most general; the first one whose blanks the
 * chosen details fill is the one answered. Nothing is answered that the pool cannot answer.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builder {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var array Who => what => questions, most specific first. */
    public const GRAMMAR = [
        'learners' => [
            'notstarted' => ['hasntstartedcourse', 'hasntstartedterm'],
            'behind' => ['fallingbehindcourse'],
            'stuck' => ['stuckcourse'],
            'overdue' => ['overduecourse', 'overduegroup', 'peopleoverdue'],
            'notloggedin' => ['hasntloggedsinceperiod', 'neverloggedin'],
            'completed' => ['completionratecourse', 'courseslowestcompletionrate'],
            'lapsed' => ['whosecertificateslapseperiod', 'alreadylapsed'],
        ],
        'teachers' => [
            'notvisited' => ['teachershaventvisitedtheir'],
            'grading' => ['teachersmostgrade', 'waitinggraded'],
            'slowreply' => ['longforumrepliestake'],
        ],
        'courses' => [
            'notready' => ['coursereadystart', 'coursesstartsoonready'],
            'lowestcompletion' => ['completionratecourse', 'courseslowestcompletionrate'],
            'losing' => ['learnersstopcourse', 'coursesloselearnersfirst'],
            'inactive' => ['coursesnobodyusedperiod'],
            'needlook' => ['coursedoing', 'coursesneedlookweek'],
        ],
        'site' => [
            'problems' => ['changedsinceperiod', 'criticalproblems'],
            'fixfirst' => ['shouldfixfirst'],
            'plugins' => ['pluginsknownsecurityproblems'],
            'upgrades' => ['moodleupdateswaiting'],
            'notifications' => ['notificationsweresentperiod', 'notificationson'],
        ],
    ];
    /** @var string[] Periods offered under When. */
    public const WHEN = ['', 'today', 'week', 'month', 'quarter', 'year'];
    /** @var string[] Group by. */
    public const BY = ['course', 'category'];
    /** @var int Courses listed under Where before only categories and groups are offered. */
    public const MAX_COURSES = 300;
    /** @var string[] Blanks that Where fills. */
    private const WHERE_BLANKS = ['course', 'category', 'group'];

    /**
     * The person's choices, kept to what exists.
     *
     * @param array $values who, what, where, where2, when, by
     * @return array The same keys, cleaned.
     */
    public static function clean(array $values): array {
        $who = isset(self::GRAMMAR[$values['who'] ?? '']) ? $values['who'] : 'learners';
        $what = isset(self::GRAMMAR[$who][$values['what'] ?? '']) ? $values['what'] : array_key_first(self::GRAMMAR[$who]);
        $where = self::where_option((string) ($values['where'] ?? ''));
        $where2 = self::where_option((string) ($values['where2'] ?? ''));
        $when = in_array($values['when'] ?? '', self::WHEN, true) ? $values['when'] : '';
        $by = in_array($values['by'] ?? '', self::BY, true) ? $values['by'] : 'course';
        return ['who' => $who, 'what' => $what, 'where' => $where, 'where2' => $where2, 'when' => $when, 'by' => $by];
    }

    /**
     * A Where value if the person may see it: course:id, category:id, group:cohort:id or group:field:key:value.
     *
     * @param string $value
     * @return string The value, or '' when unknown or out of view.
     */
    private static function where_option(string $value): string {
        if ($value === '') {
            return '';
        }
        [$blank, $rest] = array_pad(explode(':', $value, 2), 2, '');
        if (!in_array($blank, self::WHERE_BLANKS, true) || $rest === '') {
            return '';
        }
        return details::in_view([['blank' => $blank, 'value' => $rest, 'label' => '']]) ? $value : '';
    }

    /**
     * The details the choices give: blank => [value, label].
     *
     * @param array $choice From clean().
     * @param int|null $now
     * @return array
     */
    public static function details(array $choice, ?int $now = null): array {
        $out = [];
        foreach (['where', 'where2'] as $key) {
            if ($choice[$key] !== '') {
                [$blank, $value] = explode(':', $choice[$key], 2);
                $out[$blank] = ['value' => $value, 'label' => self::label($blank, $value)];
            }
        }
        if ($choice['when'] !== '') {
            [$from, $to] = self::period($choice['when'], $now);
            $out['period'] = ['value' => $from . '-' . $to, 'label' => get_string('ask:build:when:' . $choice['when'], self::C)];
        }
        $out['by'] = ['value' => $choice['by'], 'label' => get_string('ask:build:by:' . $choice['by'], self::C)];
        return $out;
    }

    /**
     * Start and end of a period offered under When.
     *
     * @param string $when
     * @param int|null $now
     * @return int[] [from, to]
     */
    public static function period(string $when, ?int $now = null): array {
        $now ??= time();
        $day = usergetmidnight($now);
        $days = ['today' => 0, 'week' => 6, 'month' => 29, 'quarter' => 89, 'year' => 364][$when] ?? 0;
        return [$day - $days * DAYSECS, $now];
    }

    /**
     * The question the choices ask: the first of the "what" whose blanks the details fill.
     *
     * @param array $choice From clean().
     * @param array $details From details().
     * @return string|null Question id, or null when the person may ask none of them.
     */
    public static function question(array $choice, array $details): ?string {
        $fallback = null;
        foreach (self::GRAMMAR[$choice['who']][$choice['what']] as $id) {
            if (!pool::allowed($id)) {
                continue;
            }
            $q = pool::questions()[$id];
            $fallback ??= $id;
            $missing = array_diff($q['blanks'], array_keys($details), ['period', 'number']);
            if (!$missing) {
                return $id;
            }
        }
        return $fallback;
    }

    /**
     * Label of a detail, as the person would see it.
     *
     * @param string $blank
     * @param string $value
     * @return string
     */
    public static function label(string $blank, string $value): string {
        global $DB;
        if ($blank === 'course') {
            $name = $DB->get_field('course', 'fullname', ['id' => (int) $value]);
            return $name === false ? '' : format_string($name, true, ['context' => \context_system::instance()]);
        }
        if ($blank === 'category') {
            $name = $DB->get_field('course_categories', 'name', ['id' => (int) $value]);
            return $name === false ? '' : format_string($name, true, ['context' => \context_system::instance()]);
        }
        foreach (details::catalogue() as $entry) {
            if ($entry['blank'] === $blank && $entry['value'] === $value) {
                return $entry['label'];
            }
        }
        return '';
    }

    /**
     * What Where offers the person: their categories, courses (up to a limit) and groups.
     *
     * @return array[] Each: value, label, kind (course, category, group)
     */
    public static function where_options(): array {
        $out = [];
        $courses = 0;
        foreach (details::in_view(details::catalogue()) as $entry) {
            if (!in_array($entry['blank'], self::WHERE_BLANKS, true)) {
                continue;
            }
            $value = $entry['blank'] . ':' . $entry['value'];
            if (isset($out[$value]) || ($entry['blank'] === 'course' && ++$courses > self::MAX_COURSES)) {
                continue;
            }
            $out[$value] = ['value' => $value, 'label' => get_string(
                'ask:build:where:' . $entry['blank'],
                self::C,
                $entry['label']
            ), 'kind' => $entry['blank']];
        }
        $order = ['category' => 0, 'group' => 1, 'course' => 2];
        uasort($out, fn($a, $b) => [$order[$a['kind']], \core_text::strtolower($a['label'])]
            <=> [$order[$b['kind']], \core_text::strtolower($b['label'])]);
        return array_values($out);
    }

    /**
     * Details from values carried in an address (d[blank] = value), checked against what the person may see.
     *
     * @param array $values blank => value
     * @return array blank => [value, label]
     */
    public static function from_values(array $values): array {
        $out = [];
        foreach ($values as $blank => $value) {
            $blank = (string) $blank;
            $value = (string) $value;
            if ($blank === 'period' && preg_match('/^(\d{1,12})-(\d{1,12})$/', $value, $m)) {
                $out['period'] = ['value' => $value, 'label' => get_string('ask:build:range', self::C, (object) [
                    'from' => userdate((int) $m[1], get_string('strftimedateshort', 'langconfig')),
                    'to' => userdate((int) $m[2], get_string('strftimedateshort', 'langconfig'))])];
            } else if ($blank === 'by' && in_array($value, self::BY, true)) {
                $out['by'] = ['value' => $value, 'label' => get_string('ask:build:by:' . $value, self::C)];
            } else if (in_array($blank, ['course', 'category', 'group', 'person'], true)) {
                if (!details::in_view([['blank' => $blank, 'value' => $value, 'label' => '']])) {
                    continue;
                }
                $label = $blank === 'person' ? (($user = \core_user::get_user((int) $value)) ? fullname($user) : '')
                    : self::label($blank, $value);
                if ($label !== '') {
                    $out[$blank] = ['value' => $value, 'label' => $label];
                }
            }
        }
        return $out;
    }

    /**
     * Values of details for an address: blank => value.
     *
     * @param array $details blank => [value, label]
     * @return array
     */
    public static function to_values(array $details): array {
        return array_map(fn($d) => (string) $d['value'], $details);
    }

    /**
     * The choices that make a question of the pool, for "Build it yourself" from what Ask understood.
     *
     * @param array $found Details as the matcher found them (blank, value).
     * @return array who, what, where, where2, when
     */
    public static function from_found(array $found): array {
        $values = [];
        foreach ($found as $f) {
            if (in_array($f['blank'], self::WHERE_BLANKS, true)) {
                $key = isset($values['where']) ? 'where2' : 'where';
                $values[$key] ??= $f['blank'] . ':' . $f['value'];
            }
        }
        return $values;
    }
}
