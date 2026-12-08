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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\local\finding_store;
use moodle_url;

/**
 * Explanations from rules, in sentences filled from the numbers: what changed (against last week), why (the biggest
 * part against the median of the others, and an open problem there), and what to do next. Also the dashboard's tiles,
 * its chart by course and the list for advisors. No AI.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class explainer {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Courses on the chart. */
    public const BARS = 5;
    /** @var int People shown in the list for advisors. */
    public const ROWS = 3;
    /** @var int A part counts as the cause from this many times the median of the others. */
    public const TIMES = 2;
    /** @var int Height of the tallest bar, in pixels. */
    public const BAR_HEIGHT = 126;

    /** @var array Counts by course per measure. */
    private array $counts = [];

    /**
     * Constructor.
     *
     * @param string[] $measures The dashboard's measures, the main one first.
     * @param population $pop
     * @param int|null $now
     */
    public function __construct(
        /** @var string[] Measures. */
        private array $measures,
        /** @var population Who it is about. */
        private population $pop,
        /** @var int|null Now. */
        private ?int $now = null
    ) {
        $this->now ??= time();
    }

    /**
     * Start of the period: the term's start, or the last 30 days.
     *
     * @return int
     */
    public function since(): int {
        $term = $this->pop->term($this->now);
        return $term ? (int) $term->timestart : $this->now - measures::DEFAULT_DAYS * DAYSECS;
    }

    /**
     * The same week of the previous term, when the population has terms and that day was kept.
     *
     * @param string $measure
     * @return array|null name, count
     */
    public function last_term(string $measure): ?array {
        $term = $this->pop->term($this->now);
        if (!$term || (int) $term->timeend < $this->now) {
            return null;
        }
        $prev = $this->pop->term((int) $term->timestart - 1);
        if (!$prev || (int) $prev->id === (int) $term->id) {
            return null;
        }
        $day = \local_chronifycompliance\data\dataset::day_of((int) $prev->timestart + $this->now - (int) $term->timestart);
        $count = measures::on_day($measure, $this->pop, $day);
        return $count === null ? null : ['name' => format_string($prev->name), 'count' => $count];
    }

    /**
     * Counts of a measure by course, worked out once.
     *
     * @param string $measure
     * @return int[]
     */
    public function counts(string $measure): array {
        return $this->counts[$measure] ??= measures::by_course($measure, $this->pop, $this->since());
    }

    /**
     * The dashboard's note: who it is about and since when.
     *
     * @return string
     */
    public function note(): string {
        $term = $this->pop->term($this->now);
        $a = (object) ['who' => $this->pop->label(), 'time' => userdate($this->now, get_string('strftimetime', 'langconfig')),
            'start' => $term ? userdate((int) $term->timestart, get_string('strftimedatefullshort', 'langconfig')) : ''];
        return get_string($term ? 'warn:note:term' : 'warn:note', self::C, $a);
    }

    /**
     * Tiles: each measure now, with the change since last week.
     *
     * @return array[] Each: label, value, sub, kind
     */
    public function tiles(): array {
        $out = [];
        $weekago = \local_chronifycompliance\data\dataset::day_of($this->now - 7 * DAYSECS);
        foreach (array_merge($this->measures, [measures::LEARNERS]) as $measure) {
            if (isset($out[$measure])) {
                continue;
            }
            $counts = $this->counts($measure);
            $value = array_sum($counts);
            $sub = '';
            $kind = '';
            $before = measures::on_day($measure, $this->pop, $weekago);
            if ($measure === measures::WITHDREW) {
                $sub = $counts ? get_string('warn:tile:courses', self::C, count($counts)) : '';
                $kind = 'amber';
            } else if ($measure !== measures::LEARNERS && $before !== null && $before !== $value) {
                $sub = get_string($value > $before ? 'warn:tile:up' : 'warn:tile:down', self::C, number_format($before));
                $kind = $value > $before ? 'red' : 'green';
            }
            $label = $measure === measures::LEARNERS && isset($this->pop->details['group'])
                ? $this->pop->label() : get_string('warn:measure:' . $measure, self::C);
            $out[$measure] = ['label' => $label, 'value' => number_format($value), 'sub' => $sub, 'kind' => $kind];
        }
        return array_values($out);
    }

    /**
     * The biggest course of the main measure, when it stands out from the others.
     *
     * @return array|null courseid, count, times (null when not worked out against a median), total
     */
    public function cause(): ?array {
        $counts = $this->counts($this->measures[0]);
        $total = array_sum($counts);
        if (count($counts) < 2 || !$total) {
            return null;
        }
        $courseid = (int) array_key_first($counts);
        $top = $counts[$courseid];
        $others = array_values(array_slice($counts, 1));
        sort($others);
        $n = count($others);
        $median = $n % 2 ? $others[intdiv($n, 2)] : ($others[$n / 2 - 1] + $others[$n / 2]) / 2;
        if ($median > 0 && $top >= self::TIMES * $median) {
            return ['courseid' => $courseid, 'count' => $top, 'times' => (int) round($top / $median), 'total' => $total];
        }
        if ($top * 2 >= $total) {
            return ['courseid' => $courseid, 'count' => $top, 'times' => null, 'total' => $total];
        }
        return null;
    }

    /**
     * What this shows: what changed, why and what to do next, with the buttons that do it.
     *
     * @param bool $canfix Whether the person may fix problems.
     * @param bool $cansend Whether the person may send the list to advisors.
     * @param moodle_url|null $advisorsurl Where Send the list to advisors goes.
     * @return array changed, why, next, actions (text, url, primary)
     */
    public function explanation(bool $canfix, bool $cansend, ?moodle_url $advisorsurl): array {
        global $DB;
        $measure = $this->measures[0];
        $counts = $this->counts($measure);
        $total = array_sum($counts);
        $phrase = get_string('warn:phrase:' . $measure, self::C, number_format($total));
        $before = measures::on_day($measure, $this->pop, \local_chronifycompliance\data\dataset::day_of($this->now
            - 7 * DAYSECS));
        if ($before === null) {
            $changed = get_string('warn:changed', self::C, $phrase);
        } else if ($before === $total) {
            $changed = get_string('warn:changed:same', self::C, $phrase);
        } else {
            $changed = get_string(
                $total > $before ? 'warn:changed:up' : 'warn:changed:down',
                self::C,
                (object) ['phrase' => $phrase, 'before' => number_format($before)]
            );
        }
        $last = $this->last_term($measure);
        if ($last) {
            $changed .= ' ' . get_string('warn:lastterm', self::C, (object) ['term' => $last['name'],
                'count' => number_format($last['count'])]);
        }
        $why = null;
        $next = $total ? get_string('warn:next:message', self::C, number_format($total)) : get_string('warn:next:none', self::C);
        $actions = [];
        $cause = $this->cause();
        if ($cause) {
            $course = format_string(
                (string) $DB->get_field('course', 'fullname', ['id' => $cause['courseid']]),
                true,
                ['context' => \context_system::instance()]
            );
            $why = get_string($cause['times'] ? 'warn:why:times' : 'warn:why:share', self::C, (object) ['course' => $course,
                'count' => number_format($cause['count']), 'times' => $cause['times']]);
            $findings = finding_store::get_course_findings($cause['courseid']);
            $finding = reset($findings) ?: null;
            if ($finding) {
                $why .= ' ' . get_string('warn:why:problem', self::C, $finding->get_message());
                $check = check_registry::get_check($finding->checkid);
                $next = get_string('warn:next:fix', self::C, (object) ['check' => $check ? $check->get_name() : '',
                    'course' => $course, 'count' => number_format($cause['count'])]);
                $actions[] = ['text' => get_string('warn:action:fix', self::C), 'primary' => true,
                    'url' => ($canfix ? new moodle_url('/local/chronifycompliance/guided.php', ['id' => $finding->id])
                        : new moodle_url('/local/chronifycompliance/course.php', ['id' => $cause['courseid'],
                            'tab' => 'problems']))->out(false)];
            } else {
                $next = get_string('warn:next:course', self::C, (object) ['course' => $course,
                    'count' => number_format($cause['count'])]);
                $actions[] = ['text' => get_string('warn:action:course', self::C, $course), 'primary' => true,
                    'url' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $cause['courseid']]))->out(false)];
            }
            $rest = $total - $cause['count'];
            if ($rest > 0 && in_array($measure, measures::PEOPLE, true)) {
                $next .= ' ' . get_string('warn:next:advisors', self::C, number_format($rest));
            }
        }
        if ($cansend && $advisorsurl && in_array($measure, measures::PEOPLE, true) && $total) {
            $actions[] = ['text' => get_string('warn:action:advisors', self::C), 'primary' => !$actions,
                'url' => $advisorsurl->out(false)];
        }
        return ['changed' => $changed, 'why' => $why, 'next' => $next, 'actions' => $actions];
    }

    /**
     * The main measure by course, for the chart.
     *
     * @return array title, bars (label, value, height, dark)
     */
    public function chart(): array {
        global $DB;
        $measure = $this->measures[0];
        $counts = array_slice($this->counts($measure), 0, self::BARS, true);
        $max = $counts ? max($counts) : 0;
        $all = array_values($this->counts($measure));
        sort($all);
        $median = $all ? $all[intdiv(count($all), 2)] : 0;
        $names = $counts ? $DB->get_records_list('course', 'id', array_keys($counts), '', 'id, shortname, fullname') : [];
        $bars = [];
        foreach ($counts as $courseid => $count) {
            $name = isset($names[$courseid]) ? ($names[$courseid]->shortname ?: $names[$courseid]->fullname) : '';
            $bars[] = ['label' => format_string($name, true, ['context' => \context_system::instance()]), 'value' => $count,
                'height' => $max ? max(2, (int) round($count / $max * self::BAR_HEIGHT)) : 0, 'dark' => $count > $median];
        }
        return ['title' => get_string('warn:chart', self::C, get_string('warn:measure:' . $measure, self::C)),
            'bars' => $bars];
    }

    /**
     * The list for advisors: the people of the main measure outside the course that stands out.
     *
     * @param int $limit 0 for all.
     * @return array sub (who), rows (userid, name, url, advisors, courses, lastaccess), total
     */
    public function advisor_list(int $limit = self::ROWS): array {
        global $DB;
        $measure = $this->measures[0];
        if (!in_array($measure, measures::PEOPLE, true)) {
            return ['sub' => '', 'rows' => [], 'total' => 0];
        }
        $cause = $this->cause();
        $exclude = $cause ? $cause['courseid'] : 0;
        $people = measures::people($measure, $this->pop, $exclude, $limit);
        $total = $limit ? measures::people_count($measure, $this->pop, $exclude) : count($people);
        $users = $people ? $DB->get_records_list(
            'user',
            'id',
            array_column($people, 'userid'),
            '',
            'id, ' . implode(', ', \core_user\fields::get_name_fields())
        ) : [];
        $courseids = array_unique(array_merge([], ...array_column($people, 'courses')));
        $courses = $courseids ? $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname') : [];
        $advisors = advisors::for_users(array_column($people, 'userid'));
        $rows = [];
        foreach ($people as $p) {
            if (!isset($users[$p['userid']])) {
                continue;
            }
            $rows[] = [
                'userid' => $p['userid'],
                'name' => fullname($users[$p['userid']]),
                'url' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $p['userid']]))->out(false),
                'advisors' => implode(', ', array_map('fullname', $advisors[$p['userid']] ?? [])),
                'courses' => array_values(array_filter(array_map(
                    fn($id) => isset($courses[$id])
                    ? format_string($courses[$id]->fullname, true, ['context' => \context_system::instance()]) : '',
                    $p['courses']
                ))),
                'lastaccess' => $p['lastaccess'] ? userdate($p['lastaccess'], get_string('strftimedatefullshort', 'langconfig'))
                    : get_string('never'),
            ];
        }
        $course = $exclude ? format_string(
            (string) $DB->get_field('course', 'fullname', ['id' => $exclude]),
            true,
            ['context' => \context_system::instance()]
        ) : '';
        $sub = $exclude ? get_string('warn:advisors:outside', self::C, (object) ['count' => number_format($total),
            'course' => $course]) : get_string('warn:advisors:count', self::C, number_format($total));
        return ['sub' => $sub, 'rows' => $rows, 'total' => $total];
    }
}
