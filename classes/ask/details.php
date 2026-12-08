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
 * Details from the site in what was typed: courses, categories, cohorts and profile values, people, checks, reports,
 * notifications, frameworks and controls, plugins, Moodle™ versions, data sets, Help sections, periods and numbers.
 * Each becomes the value of a question's blank. Names come from a catalogue cached for 30 minutes; people are looked
 * up by name.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class details {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Seconds the catalogue is kept. */
    public const TTL = 30 * MINSECS;
    /** @var int Profile values listed per field. */
    public const VALUES_PER_FIELD = 200;
    /** @var string[] Week days, for since monday. */
    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /** @var array|null Catalogue of this request. */
    private static ?array $catalogue = null;

    /**
     * Everything with a name on the site that can fill a blank, cached for 30 minutes.
     *
     * @return array[] Each: blank, value, label, words (matching words), short (a code that may stand alone).
     */
    public static function catalogue(): array {
        if (self::$catalogue !== null) {
            return self::$catalogue;
        }
        $cache = \cache::make(self::C, 'askdetails');
        $key = 'catalogue_' . current_language();
        $cached = $cache->get($key);
        if (is_array($cached) && ($cached['time'] ?? 0) > time() - self::TTL) {
            return self::$catalogue = $cached['entries'];
        }
        $entries = self::build();
        $cache->set($key, ['time' => time(), 'entries' => $entries]);
        return self::$catalogue = $entries;
    }

    /**
     * Forget the catalogue (tests, and after names changed).
     */
    public static function reset(): void {
        self::$catalogue = null;
        \cache::make(self::C, 'askdetails')->purge();
    }

    /**
     * An entry of the catalogue.
     *
     * @param string $blank
     * @param string $value
     * @param string $label
     * @param string $words Text to match, defaults to the label.
     * @param bool $short A code such as a course short name, which may stand alone.
     * @return array
     */
    private static function entry(string $blank, string $value, string $label, string $words = '', bool $short = false): array {
        return ['blank' => $blank, 'value' => $value, 'label' => $label,
            'words' => text::words($words === '' ? $label : $words), 'short' => $short];
    }

    /**
     * Build the catalogue.
     *
     * @return array[]
     */
    private static function build(): array {
        global $DB;
        $out = [];
        $add = function (array $entry) use (&$out): void {
            if ($entry['words']) {
                $out[] = $entry;
            }
        };
        foreach ($DB->get_records_select('course', 'id <> :site', ['site' => SITEID], '', 'id, fullname, shortname') as $c) {
            $name = format_string($c->fullname, true, ['context' => \context_system::instance()]);
            $add(self::entry('course', (string) $c->id, $name));
            if (\core_text::strtolower($c->shortname) !== \core_text::strtolower($c->fullname)) {
                $add(self::entry('course', (string) $c->id, $name, $c->shortname, true));
            }
        }
        foreach ($DB->get_records('course_categories', null, '', 'id, name') as $cat) {
            $add(self::entry('category', (string) $cat->id, format_string($cat->name)));
        }
        foreach ($DB->get_records('cohort', ['visible' => 1], '', 'id, name') as $cohort) {
            $add(self::entry('group', 'cohort:' . $cohort->id, format_string($cohort->name)));
        }
        $pass = \local_chronifycompliance\data\dataset::get_complete_pass('people');
        if ($pass) {
            foreach (\local_chronifycompliance\report\profile_fields::get_fields() as $fieldkey => $field) {
                if (in_array($fieldkey, ['country', 'lang', 'timezone'], true)) {
                    continue;
                }
                $values = array_slice(
                    \local_chronifycompliance\report\profile_fields::get_values($fieldkey, $pass),
                    0,
                    self::VALUES_PER_FIELD,
                    true
                );
                foreach ($values as $value => $label) {
                    $add(self::entry(
                        'group',
                        'field:' . $fieldkey . ':' . $value,
                        $field['label'] . ': ' . $label,
                        (string) $label
                    ));
                }
            }
        }
        foreach (\local_chronifycompliance\check\check_registry::get_checks() as $id => $check) {
            $add(self::entry('check', $id, $check->get_name()));
            $add(self::entry('check', $id, $check->get_name(), $id, true));
        }
        foreach (\local_chronifycompliance\report\report_registry::get_reports() as $id => $report) {
            $add(self::entry('report', $id, $report->get_name()));
        }
        foreach (\local_chronifycompliance\notify\registry::all() as $id => $notification) {
            $add(self::entry('notification', $id, $notification->get_name()));
        }
        foreach (\local_chronifycompliance\framework\loader::get_all() as $id => $framework) {
            $add(self::entry('framework', $id, $framework->name));
            $add(self::entry('framework', $id, $framework->name, $id, true));
            foreach ($framework->controls as $controlid => $control) {
                $add(self::entry('control', $id . ':' . $controlid, $controlid . ' ' . $control->title, $controlid, true));
                $add(self::entry('control', $id . ':' . $controlid, $controlid . ' ' . $control->title, $control->title));
            }
        }
        foreach (\local_chronifycompliance\plugins\installed::addons() as $plugin) {
            $add(self::entry('plugin', $plugin->component, $plugin->name));
        }
        foreach (\local_chronifycompliance\plugins\installed::BRANCHES as $branch) {
            $name = \local_chronifycompliance\plugins\installed::branch_name($branch);
            $add(self::entry('version', (string) $branch, 'Moodle™ ' . $name, $name, true));
        }
        foreach (\local_chronifycompliance\data\dataset_registry::get_datasets() as $id => $dataset) {
            $add(self::entry('dataset', $id, $dataset->get_name()));
        }
        foreach (\local_chronifycompliance\help\help_content::get_sections() as $section) {
            $add(self::entry('help', $section['id'], $section['title']));
            foreach ($section['subs'] as [$sub, $title]) {
                $add(self::entry('help', $sub, $title));
            }
        }
        return $out;
    }

    /**
     * Find details in what was typed.
     *
     * @param string[] $words What was typed, as text::words() gives it with the small words kept.
     * @param string $raw What was typed, for periods, numbers and versions.
     * @param string[] $vocabulary Words of the questions, which do not make a name on their own.
     * @param int|null $now
     * @return array[] Candidates, each: blank, value, label, from, to (word positions, to exclusive), score.
     */
    public static function find(array $words, string $raw, array $vocabulary, ?int $now = null): array {
        return self::in_view(self::find_all($words, $raw, $vocabulary, $now));
    }

    /**
     * Keep the details a limited view may see: its courses, categories, people and reports, and no checks of the site.
     *
     * @param array[] $candidates
     * @return array[]
     */
    public static function in_view(array $candidates): array {
        $scope = \local_chronifycompliance\local\scope::for_user();
        if ($scope->site) {
            return $candidates;
        }
        $categories = null;
        return array_values(array_filter($candidates, function ($c) use ($scope, &$categories) {
            $value = $c['value'];
            switch ($c['blank']) {
                case 'course':
                    return $scope->allows_course((int) $value);
                case 'category':
                    $categories ??= $scope->filter_categories(\core_course_category::make_categories_list());
                    return isset($categories[(int) $value]);
                case 'person':
                    return $scope->allows_user((int) $value);
                case 'report':
                    $report = \local_chronifycompliance\report\report_registry::get_report((string) $value);
                    return $report && $report->allowed($scope);
                case 'check':
                    $check = \local_chronifycompliance\check\check_registry::get_check((string) $value);
                    return $scope->covers_courses() && $check
                        && $check->get_scope() !== \local_chronifycompliance\check\base_check::SCOPE_SITE;
                case 'plugin':
                case 'framework':
                case 'control':
                case 'notification':
                case 'dataset':
                case 'version':
                    return false;
                default:
                    return true;
            }
        }));
    }

    /**
     * Every detail found in what was typed, for the whole site.
     *
     * @param string[] $words
     * @param string $raw
     * @param string[] $vocabulary
     * @param int|null $now
     * @return array[]
     */
    private static function find_all(array $words, string $raw, array $vocabulary, ?int $now = null): array {
        $now ??= time();
        // Names are matched on the words without the small ones; positions are given back in all the words.
        $keep = [];
        foreach ($words as $i => $w) {
            if (
                !in_array($w, text::STOP, true) && !in_array(text::stem($w), text::STOP, true)
                    && !in_array($w, ['thi', 'previou'], true)
            ) {
                $keep[] = $i;
            }
        }
        $filtered = array_map(fn($i) => $words[$i], $keep);
        $map = function (array $f) use ($keep): array {
            $f['from'] = $keep[$f['from']];
            $f['to'] = $keep[$f['to'] - 1] + 1;
            return $f;
        };
        $found = array_merge(self::special($words, $raw, $now), array_map($map, self::names($filtered, $vocabulary)));
        $person = self::person($filtered, $vocabulary, array_map(fn($f) => self::unmap($f, $keep), $found));
        if ($person) {
            $found[] = $map($person);
        }
        return $found;
    }

    /**
     * Positions of a detail in the words without the small ones.
     *
     * @param array $found
     * @param int[] $keep
     * @return array
     */
    private static function unmap(array $found, array $keep): array {
        $from = array_search($found['from'], $keep, true);
        $last = null;
        foreach ($keep as $j => $i) {
            if ($i < $found['to']) {
                $last = $j;
            }
        }
        $found['from'] = $from === false ? PHP_INT_MAX : $from;
        $found['to'] = $last === null ? -1 : $last + 1;
        return $found;
    }

    /**
     * Names of the catalogue in what was typed: a whole name, its first words (two or more), or one word only that
     * names a single thing and is not a word of the questions.
     *
     * @param string[] $words
     * @param string[] $vocabulary
     * @return array[]
     */
    private static function names(array $words, array $vocabulary): array {
        $catalogue = self::catalogue();
        $count = count($words);
        if (!$count) {
            return [];
        }
        // How many things of a kind share a word, to know when one word names one thing.
        $shared = [];
        foreach ($catalogue as $entry) {
            foreach (array_unique($entry['words']) as $w) {
                $shared[$entry['blank']][$w][$entry['value']] = true;
            }
        }
        $vocab = array_flip($vocabulary);
        $out = [];
        foreach ($catalogue as $entry) {
            $ew = $entry['words'];
            $n = count($ew);
            for ($i = 0; $i < $count; $i++) {
                $k = 0;
                while ($k < $n && $i + $k < $count && text::close($words[$i + $k], $ew[$k])) {
                    $k++;
                }
                $score = 0;
                if ($k === $n) {
                    $score = $n + 0.5;
                } else if ($k >= 2) {
                    $score = $k;
                } else {
                    // One word somewhere in the name that names only this thing.
                    foreach ($ew as $w) {
                        if (
                            $w === $words[$i] && strlen($w) >= 4 && !isset($vocab[$w])
                                && count($shared[$entry['blank']][$w] ?? []) === 1
                        ) {
                            $k = 1;
                            $score = 0.8;
                            break;
                        }
                    }
                }
                if ($k && $score) {
                    if ($entry['short'] && $k === $n && $n === 1 && isset($vocab[$words[$i]])) {
                        continue;
                    }
                    $out[] = ['blank' => $entry['blank'], 'value' => $entry['value'], 'label' => $entry['label'],
                        'from' => $i, 'to' => $i + $k, 'score' => $score];
                }
            }
        }
        // The best candidate per blank and place.
        usort($out, fn($a, $b) => [$b['score'], $a['from']] <=> [$a['score'], $b['from']]);
        $best = [];
        foreach ($out as $candidate) {
            $key = $candidate['blank'] . ':' . $candidate['from'] . ':' . $candidate['to'];
            if (!isset($best[$key])) {
                $best[$key] = $candidate;
            }
        }
        return array_values($best);
    }

    /**
     * A person named in what was typed: one or two words that are not words of the questions or other details, matching
     * a first and last name, or a last name.
     *
     * @param string[] $words
     * @param string[] $vocabulary
     * @param array[] $found Details found so far.
     * @return array|null
     */
    private static function person(array $words, array $vocabulary, array $found): ?array {
        global $DB;
        $taken = [];
        foreach ($found as $f) {
            for ($i = $f['from']; $i < $f['to']; $i++) {
                $taken[$i] = true;
            }
        }
        $vocab = array_flip($vocabulary);
        $free = [];
        foreach ($words as $i => $w) {
            if (!isset($taken[$i]) && !isset($vocab[$w]) && strlen($w) >= 2 && !ctype_digit($w)) {
                $free[$i] = $w;
            }
        }
        if (!$free) {
            return null;
        }
        $positions = array_keys($free);
        // Two words next to each other: first and last name.
        for ($j = 0; $j < count($positions) - 1; $j++) {
            [$a, $b] = [$positions[$j], $positions[$j + 1]];
            if ($b !== $a + 1) {
                continue;
            }
            $user = $DB->get_records_select(
                'user',
                'deleted = 0 AND ' . $DB->sql_like('firstname', ':f', false) . ' AND ' . $DB->sql_like('lastname', ':l', false),
                ['f' => $free[$a], 'l' => $free[$b]],
                'id',
                'id, ' . implode(', ', \core_user\fields::get_name_fields()),
                0,
                1
            );
            if ($user) {
                $user = reset($user);
                return ['blank' => 'person', 'value' => (string) $user->id, 'label' => fullname($user), 'from' => $a,
                    'to' => $b + 1, 'score' => 2.5];
            }
        }
        foreach ($free as $i => $w) {
            if (strlen($w) < 3) {
                continue;
            }
            $users = $DB->get_records_select(
                'user',
                'deleted = 0 AND ' . $DB->sql_like('lastname', ':l', false),
                ['l' => $w],
                'id',
                'id, ' . implode(', ', \core_user\fields::get_name_fields()),
                0,
                1
            );
            if ($users) {
                $user = reset($users);
                return ['blank' => 'person', 'value' => (string) $user->id, 'label' => fullname($user), 'from' => $i,
                    'to' => $i + 1, 'score' => 1];
            }
        }
        return null;
    }

    /**
     * Periods (today, this week, since monday, last month, in 30 days, this term) and numbers (over 3 days, under 50%).
     *
     * @param string[] $words
     * @param string $raw
     * @param int $now
     * @return array[]
     */
    private static function special(array $words, string $raw, int $now): array {
        $out = [];
        $count = count($words);
        $day = usergetmidnight($now);
        for ($i = 0; $i < $count; $i++) {
            $w = $words[$i];
            $next = $words[$i + 1] ?? '';
            $after = $words[$i + 2] ?? '';
            $period = null;
            $span = 1;
            if ($w === 'today') {
                $period = ['today', $day, $now];
            } else if ($w === 'yesterday') {
                $period = ['yesterday', $day - DAYSECS, $day];
            } else if (in_array($w, ['last', 'past', 'previou'], true) && in_array($next, ['week', 'month', 'year'], true)) {
                $length = ['week' => 7, 'month' => 30, 'year' => 365][$next];
                $period = [$w . ' ' . $next, $day - $length * DAYSECS, $now];
                $span = 2;
            } else if (
                in_array($w, ['last', 'past'], true) && ctype_digit($next) && in_array($after, ['day', 'week', 'month'], true)
            ) {
                $length = (int) $next * ['day' => 1, 'week' => 7, 'month' => 30][$after];
                $period = ['last ' . $next . ' ' . $after, $day - $length * DAYSECS, $now];
                $span = 3;
            } else if ($w === 'in' && ctype_digit($next) && in_array($after, ['day', 'week', 'month'], true)) {
                $length = (int) $next * ['day' => 1, 'week' => 7, 'month' => 30][$after];
                $period = ['in ' . $next . ' ' . $after, $now, $day + ($length + 1) * DAYSECS];
                $span = 3;
            } else if ($w === 'next' && in_array($next, ['week', 'month'], true)) {
                $length = ['week' => 7, 'month' => 30][$next];
                $period = ['next ' . $next, $now, $day + ($length + 1) * DAYSECS];
                $span = 2;
            } else if ($w === 'thi' || $w === 'this') {
                if (in_array($next, ['week', 'month', 'year', 'term'], true)) {
                    $start = match ($next) {
                        'week' => strtotime('monday this week', $day),
                        'month' => strtotime('first day of this month', $day),
                        'year' => strtotime('first day of january this year', $day),
                        'term' => $day - 120 * DAYSECS,
                    };
                    $period = ['this ' . $next, (int) $start, $now];
                    $span = 2;
                }
            } else if ($w === 'since' && in_array($next, self::DAYS, true)) {
                $period = ['since ' . $next, (int) strtotime('last ' . $next, $day + DAYSECS), $now];
                $span = 2;
            }
            if ($period) {
                $out[] = ['blank' => 'period', 'value' => $period[1] . '-' . $period[2], 'label' => $period[0], 'from' => $i,
                    'to' => $i + $span, 'score' => $span + 0.5];
                continue;
            }
            if (in_array($w, ['over', 'more', 'under', 'less', 'above', 'below', 'least'], true)) {
                $j = $i + 1;
                if (($words[$j] ?? '') === 'than') {
                    $j++;
                }
                $number = $words[$j] ?? '';
                if (preg_match('/^(\d+)(%?)$/', $number, $m)) {
                    $unit = $m[2] === '%' ? '%' : (in_array($words[$j + 1] ?? '', ['day', 'week', 'month', 'hour', 'minute'], true)
                        ? $words[$j + 1] : '');
                    $to = $j + 1 + ($unit !== '' && $unit !== '%' ? 1 : 0);
                    $op = in_array($w, ['under', 'less', 'below'], true) ? '<' : '>';
                    $out[] = ['blank' => 'number', 'value' => $op . $m[1] . $unit, 'label' => implode(' ', array_slice(
                        $words,
                        $i,
                        $to - $i
                    )), 'from' => $i, 'to' => $to, 'score' => $to - $i + 0.5];
                }
            }
        }
        // The next or the latest Moodle version.
        foreach ($words as $i => $w) {
            if (in_array($w, ['next', 'latest', 'newest'], true) && ($words[$i + 1] ?? '') === 'version') {
                $current = \local_chronifycompliance\plugins\installed::current_branch();
                $branch = $w === 'next' ? \local_chronifycompliance\plugins\installed::next_branch($current)
                    : max(\local_chronifycompliance\plugins\installed::BRANCHES);
                if ($branch) {
                    $out[] = ['blank' => 'version', 'value' => (string) $branch, 'label' => 'Moodle™ '
                        . \local_chronifycompliance\plugins\installed::branch_name($branch), 'from' => $i, 'to' => $i + 2,
                        'score' => 2.5];
                }
            }
        }
        return $out;
    }
}
