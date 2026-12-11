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

namespace local_chronifycompliance\ai;

/**
 * Turns the model's reply into an answer the plugin draws: text whose every number was checked against the tool
 * results, a report snapshot built from a tool's own rows, a next step with buttons to the plugin's own pages, and
 * follow-up questions. Anything the data does not back is left out and counted.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer {
    /** @var int Most rows of a report snapshot. */
    public const MAX_ROWS = 200;
    /** @var int Most bars of a snapshot's chart. */
    public const MAX_BARS = 8;
    /** @var int Most follow-up questions. */
    public const MAX_FOLLOWUPS = 4;
    /** @var int Most steps of a fix plan. */
    public const MAX_STEPS = 5;
    /** @var int Most figures of a fix plan. */
    public const MAX_PLAN_FIGURES = 3;
    /** @var string[] Tones of a fix plan's figures. */
    public const TONES = ['bad', 'warn', 'good'];
    /** @var string Numbers in text: digits with thousands commas and decimals. */
    private const NUMBER = '/(?<![\w.])-?\d[\d,]*(?:\.\d+)?/u';

    /**
     * Build the answer.
     *
     * @param string $raw The model's final reply.
     * @param array $results Call id => ['name' => tool name, 'result' => result].
     * @param string $question What was asked: its numbers may be repeated.
     * @return array text, report (or null), plan (or null), next (or null), ask (a question offering more), followups,
     *     dropped, sources, dataof.
     */
    public static function build(string $raw, array $results, string $question): array {
        $data = self::parse($raw);
        $allowed = self::allowed($results, $question);
        $dropped = 0;
        [$text, $n] = self::check(trim((string) ($data['text'] ?? '')), $allowed);
        $dropped += $n;
        $next = null;
        if (is_array($data['next'] ?? null)) {
            [$nexttext, $n] = self::check(trim((string) ($data['next']['text'] ?? '')), $allowed);
            $dropped += $n;
            $actions = self::actions((array) ($data['next']['actions'] ?? []), $results);
            $next = $nexttext !== '' || $actions ? ['text' => $nexttext, 'actions' => $actions] : null;
        }
        $followups = [];
        foreach (array_slice((array) ($data['followups'] ?? []), 0, self::MAX_FOLLOWUPS) as $item) {
            [$item, $n] = self::check(\core_text::substr(trim(strip_tags((string) $item)), 0, 120), $allowed);
            if ($item !== '' && !$n) {
                $followups[] = $item;
            }
        }
        $sources = [];
        $dataof = null;
        foreach ($results as $r) {
            foreach ($r['result']->sources as $source) {
                $sources[$source['url']] = $source;
            }
            if ($r['result']->dataof) {
                $dataof = $dataof === null ? $r['result']->dataof : min($dataof, $r['result']->dataof);
            }
        }
        [$ask, $n] = self::check(\core_text::substr(trim(strip_tags((string) ($data['ask'] ?? ''))), 0, 200), $allowed);
        $dropped += $n;
        $plan = null;
        if (is_array($data['plan'] ?? null)) {
            [$plan, $n] = self::plan($data['plan'], $results, $allowed);
            $dropped += $n;
        }
        return [
            'text' => $text,
            'ask' => $ask,
            'report' => !$plan && is_array($data['report'] ?? null) ? self::report($data['report'], $results) : null,
            'plan' => $plan,
            'next' => $plan ? null : $next,
            'followups' => $followups,
            'dropped' => $dropped,
            'sources' => array_values($sources),
            'dataof' => $dataof,
        ];
    }

    /**
     * A fix plan: its text checked like any answer, its figures backed by the data, and Fix it for me limited to problems
     * the tools said it can fix.
     *
     * @param array $spec title, wrong, why, figures, steps, first, fix
     * @param array $results
     * @param float[] $allowed
     * @return array [plan or null, sentences or figures dropped]
     */
    public static function plan(array $spec, array $results, array $allowed): array {
        $dropped = 0;
        $text = function ($value, int $max) use ($allowed, &$dropped): string {
            [$kept, $n] = self::check(\core_text::substr(trim(strip_tags((string) $value)), 0, $max), $allowed);
            $dropped += $n;
            return $kept;
        };
        $figures = [];
        foreach (array_slice((array) ($spec['figures'] ?? []), 0, self::MAX_PLAN_FIGURES) as $f) {
            $label = \core_text::substr(trim(strip_tags((string) ($f['label'] ?? ''))), 0, 40);
            $value = \core_text::substr(trim(strip_tags((string) ($f['value'] ?? ''))), 0, 16);
            $note = \core_text::substr(trim(strip_tags((string) ($f['note'] ?? ''))), 0, 40);
            if ($label === '' || $value === '') {
                continue;
            }
            // A figure whose numbers are not in the data is left out, like a sentence.
            if (self::check($value . ' ' . $note, $allowed)[1]) {
                $dropped++;
                continue;
            }
            $tone = in_array($f['tone'] ?? '', self::TONES, true) ? $f['tone'] : (str_starts_with($value, '+') ? 'good' : 'bad');
            $figures[] = ['label' => $label, 'value' => $value, 'note' => $note, 'tone' => $tone];
        }
        $steps = [];
        foreach (array_slice((array) ($spec['steps'] ?? []), 0, self::MAX_STEPS) as $step) {
            $step = $text($step, 400);
            if ($step !== '') {
                $steps[] = $step;
            }
        }
        // Problems Fix it for me may fix: those the tools read and said it can fix.
        $fixable = [];
        $finding = 0;
        $check = '';
        foreach ($results as $r) {
            $res = $r['result'];
            if ($res->status !== result::OK) {
                continue;
            }
            if ($r['name'] === 'finding_detail' && !empty($res->figures['finding_id'])) {
                $finding = $finding ?: (int) $res->figures['finding_id'];
                $check = $check ?: (string) $res->figures['check'];
                if (!empty($res->figures['fix_it_for_me'])) {
                    $fixable[(int) $res->figures['finding_id']] = true;
                }
            }
            if ($r['name'] === 'list_findings') {
                foreach ($res->rows as $row) {
                    if (!empty($row['fix_it_for_me']) && !empty($row['finding_id'])) {
                        $fixable[(int) $row['finding_id']] = true;
                    }
                }
            }
        }
        $fix = array_values(array_unique(array_filter(
            array_map('intval', (array) ($spec['fix'] ?? [])),
            fn($id) => isset($fixable[$id])
        )));
        if (!$fix) {
            $fix = array_keys($fixable);
        }
        $plan = [
            'title' => $text($spec['title'] ?? '', 120),
            'wrong' => $text($spec['wrong'] ?? '', 600),
            'why' => $text($spec['why'] ?? '', 600),
            'figures' => $figures,
            'steps' => $steps,
            'first' => $text($spec['first'] ?? '', 400),
            'fix' => array_slice($fix, 0, \local_chronifycompliance\fix\bulk_fixer::MAX),
            'finding' => $finding,
            'check' => $check,
            'name' => ($c = $check ? \local_chronifycompliance\check\check_registry::get_check($check) : null)
                ? $c->get_name() : '',
        ];
        $plan['name'] = $plan['name'] ?: $plan['title'];
        if ($plan['title'] === '' || !$steps) {
            return [null, $dropped];
        }
        return [$plan, $dropped];
    }

    /**
     * The JSON object of the reply, or the reply as text when it is not one.
     *
     * @param string $raw
     * @return array
     */
    public static function parse(string $raw): array {
        $start = strpos($raw, '{');
        $end = strrpos($raw, '}');
        if ($start !== false && $end > $start) {
            $data = json_decode(substr($raw, $start, $end - $start + 1), true);
            if (is_array($data) && (isset($data['text']) || isset($data['report']) || isset($data['plan']))) {
                return $data;
            }
        }
        return ['text' => trim(strip_tags($raw))];
    }

    /**
     * The numbers an answer may use: every number in the tool results and the question, and 1 to 10 (counting words).
     *
     * @param array $results
     * @param string $question
     * @return float[]
     */
    public static function allowed(array $results, string $question): array {
        $out = range(0, 10);
        foreach ($results as $r) {
            $out = array_merge($out, $r['result']->numbers());
        }
        $out = array_merge($out, self::numbers($question));
        return array_values(array_unique(array_map('floatval', $out)));
    }

    /**
     * The numbers in a text.
     *
     * @param string $text
     * @return float[]
     */
    public static function numbers(string $text): array {
        preg_match_all(self::NUMBER, $text, $m);
        return array_map(fn($n) => (float) str_replace(',', '', $n), $m[0]);
    }

    /**
     * Keep the sentences whose numbers are all backed by the data; drop the others.
     *
     * @param string $text
     * @param float[] $allowed
     * @return array [text kept, sentences dropped]
     */
    public static function check(string $text, array $allowed): array {
        if ($text === '') {
            return ['', 0];
        }
        $sentences = preg_split('/(?<=[.!?])\s+(?=[^a-z])/u', $text);
        $kept = [];
        $dropped = 0;
        foreach ($sentences as $sentence) {
            $ok = true;
            foreach (self::numbers($sentence) as $n) {
                $found = false;
                foreach ($allowed as $a) {
                    // A figure may be rounded to a whole number or to one decimal.
                    if (abs($a - $n) < 0.05 || (abs($a - $n) < 0.5 && floor($n) == $n)) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $kept[] = $sentence;
            } else {
                $dropped++;
            }
        }
        return [trim(implode(' ', $kept)), $dropped];
    }

    /**
     * Buttons of the next step: only addresses the tools gave, or pages of the plugin.
     *
     * @param array $actions label, url
     * @param array $results
     * @return array[] label, url
     */
    public static function actions(array $actions, array $results): array {
        global $CFG;
        $known = [];
        foreach ($results as $r) {
            foreach ($r['result']->sources as $source) {
                $known[$source['url']] = true;
            }
        }
        $out = [];
        foreach (array_slice($actions, 0, 3) as $action) {
            $url = clean_param((string) ($action['url'] ?? ''), PARAM_URL);
            $label = \core_text::substr(trim(strip_tags((string) ($action['label'] ?? ''))), 0, 60);
            $plugin = str_starts_with($url, $CFG->wwwroot . '/local/chronifycompliance/');
            if ($label !== '' && $url !== '' && (isset($known[$url]) || $plugin)) {
                $out[] = ['label' => $label, 'url' => $url];
            }
        }
        return $out;
    }

    /**
     * A report snapshot from one tool call's own figures and rows.
     *
     * @param array $spec title, call, figures, columns, chart, parts
     * @param array $results
     * @return array|null title, figures (label, value), columns, rows, chart (label, value, percent, segments), total, sources,
     *     dataof; null when the call is unknown or gave nothing.
     */
    public static function report(array $spec, array $results): ?array {
        $call = $results[(string) ($spec['call'] ?? '')] ?? null;
        if (!$call && count($results) === 1) {
            $call = reset($results);
        }
        if (!$call || $call['result']->status !== result::OK) {
            return null;
        }
        $result = $call['result'];
        $figures = [];
        $names = (array) ($spec['figures'] ?? []);
        // Without chosen figures, the numbers: a name or a date reads badly as a tile.
        $default = array_keys(array_filter($result->figures, fn($v) => is_int($v) || is_float($v)));
        foreach ($names ?: $default as $name) {
            $value = $result->figures[$name] ?? null;
            if (is_scalar($value) && $value !== '' && count($figures) < 6) {
                $figures[] = ['name' => (string) $name, 'label' => self::label((string) $name), 'value' => self::value($value),
                    'tone' => self::tone((string) $name)];
            }
        }
        $rows = array_slice($result->rows, 0, self::MAX_ROWS);
        $all = $rows ? array_keys((array) reset($rows)) : [];
        $columns = array_values(array_intersect((array) ($spec['columns'] ?? []), $all)) ?: array_values(array_filter(
            $all,
            fn($c) => !str_ends_with((string) $c, '_id')
        ));
        $table = [];
        foreach ($rows as $row) {
            $cells = [];
            foreach ($columns as $c) {
                $v = $row[$c] ?? null;
                $cells[] = ['value' => is_array($v) ? implode(', ', array_map('strval', array_filter($v, 'is_scalar')))
                    : self::value($v), 'number' => is_int($v) || is_float($v)];
            }
            $table[] = ['cells' => $cells];
        }
        $chart = [];
        $chartcol = (string) ($spec['chart'] ?? '');
        if ($chartcol !== '' && in_array($chartcol, $all, true) && $columns) {
            $labelcol = $columns[0] === $chartcol ? ($columns[1] ?? $chartcol) : $columns[0];
            // The largest values first, whatever order the tool gave.
            $bars = array_filter($rows, fn($r) => is_numeric($r[$chartcol] ?? null));
            usort($bars, fn($a, $b) => (float) $b[$chartcol] <=> (float) $a[$chartcol]);
            $bars = array_slice($bars, 0, self::MAX_BARS);
            $max = 1.0;
            foreach ($bars as $r) {
                $max = max($max, (float) $r[$chartcol]);
            }
            // Up to two parts of the total, drawn inside its bar (for example completed and at risk).
            $parts = array_slice(array_values(array_intersect((array) ($spec['parts'] ?? []), $all)), 0, 2);
            foreach ($bars as $r) {
                $segments = [];
                $used = 0;
                foreach ($parts as $i => $part) {
                    $width = is_numeric($r[$part] ?? null) ? (int) round(max(0, (float) $r[$part]) / $max * 100) : 0;
                    $width = min($width, 100 - $used);
                    $used += $width;
                    $segments[] = ['percent' => $width, 'tone' => $i ? 'bad' : 'base'];
                }
                $chart[] = ['label' => self::value($r[$labelcol] ?? ''), 'value' => self::value($r[$chartcol]),
                    'percent' => max(1, (int) round((float) $r[$chartcol] / $max * 100)), 'segments' => $segments,
                    'split' => (bool) $segments];
            }
        }
        if (!$figures && !$table) {
            return null;
        }
        return [
            'title' => \core_text::substr(trim(strip_tags((string) ($spec['title'] ?? ''))), 0, 120) ?: self::label($call['name']),
            'figures' => $figures,
            'columns' => array_map(fn($c) => ['label' => self::label((string) $c), 'number' =>
                $rows && (is_int($rows[0][$c] ?? null) || is_float($rows[0][$c] ?? null))], $columns),
            'rows' => $table,
            'chart' => $chart,
            'chartlabel' => $chart ? self::label($chartcol) : '',
            'total' => $result->total,
            'sources' => $result->sources,
            'dataof' => $result->dataof,
            // What to read again to draw it with new data (a saved dashboard), without asking the model.
            'call' => ['name' => (string) $call['name'], 'args' => (array) ($call['args'] ?? [])],
            'spec' => ['title' => (string) ($spec['title'] ?? ''), 'figures' => array_column($figures, 'name'),
                'columns' => $columns, 'chart' => $chart ? $chartcol : '', 'parts' => array_values((array) ($spec['parts'] ?? []))],
        ];
    }

    /**
     * The colour of a figure, from its name: problems red, done green, things to watch amber.
     *
     * @param string $name
     * @return string red, green, amber or ''.
     */
    public static function tone(string $name): string {
        if (preg_match('/(at_risk|atrisk|overdue|stuck|critical|not_met|failed|lapsed)/', $name)) {
            return 'red';
        }
        if (preg_match('/(completed|met|passed|healthy)/', $name)) {
            return 'green';
        }
        return preg_match('/(warning|watch|due_soon|due_within|waiting)/', $name) ? 'amber' : '';
    }

    /**
     * A field name in words: course_learners becomes Course learners.
     *
     * @param string $name
     * @return string
     */
    public static function label(string $name): string {
        return ucfirst(str_replace('_', ' ', $name));
    }

    /**
     * A value in words.
     *
     * @param mixed $value
     * @return string
     */
    public static function value(mixed $value): string {
        if (is_bool($value)) {
            return get_string($value ? 'yes' : 'no');
        }
        if (is_int($value)) {
            return \local_chronifycompliance\report\base_report::number($value);
        }
        if (is_float($value)) {
            return format_float($value, floor($value) == $value ? 0 : 1);
        }
        return $value === null ? '' : (string) $value;
    }
}
