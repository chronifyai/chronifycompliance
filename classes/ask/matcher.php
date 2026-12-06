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
 * Turns what was typed into the closest questions of the pool, with their blanks filled from the site. No AI: everyday
 * words become the pool's words (synonyms and the site's own phrasings), details are found by name, close spelling
 * counts, and questions that use most of what was typed come first. Choices people made for a phrase rank higher.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matcher {
    /** @var float Score under which nothing fits. */
    public const NOTHING = 0.45;
    /** @var int Longest phrase of a synonym, in words. */
    private const LONGEST = 4;

    /** @var array|null Index of this request. */
    private static ?array $index = null;
    /** @var array|null Synonyms of this request: phrase => canonical words. */
    private static ?array $synonyms = null;

    /**
     * Forget what this request built (tests, and after local phrasings changed).
     */
    public static function reset(): void {
        self::$index = null;
        self::$synonyms = null;
    }

    /**
     * Everyday phrases and the pool's words they mean, local phrasings of the site included.
     *
     * @return array normalized phrase => normalized canonical words
     */
    public static function synonyms(): array {
        if (self::$synonyms !== null) {
            return self::$synonyms;
        }
        $map = [];
        foreach (pool::synonyms() as $canonical => $words) {
            $target = text::normalize($canonical);
            foreach ($words as $word) {
                $map[text::normalize($word)] = $target;
            }
        }
        foreach (learned::local_words() as $word => $means) {
            $map[text::normalize($word)] = text::normalize($means);
        }
        unset($map['']);
        return self::$synonyms = $map;
    }

    /**
     * A text with its everyday phrases replaced by the pool's words, longest phrase first.
     *
     * @param string $value
     * @return string Normalized.
     */
    public static function canonical(string $value): string {
        $words = explode(' ', text::normalize($value));
        $map = self::synonyms();
        $out = [];
        $count = count($words);
        for ($i = 0; $i < $count;) {
            $done = false;
            for ($n = min(self::LONGEST, $count - $i); $n >= 1; $n--) {
                $phrase = implode(' ', array_slice($words, $i, $n));
                if (isset($map[$phrase])) {
                    $out[] = $map[$phrase];
                    $i += $n;
                    $done = true;
                    break;
                }
            }
            if (!$done) {
                $out[] = $words[$i];
                $i++;
            }
        }
        return trim(implode(' ', $out));
    }

    /**
     * The questions as matching sees them: their words, the words of the question alone, the phrasings, and how many
     * questions use each word (rare words weigh more).
     *
     * @return array questions (id => words, main, phrases, blanks, number), vocabulary, weight (word => weight)
     */
    public static function index(): array {
        if (self::$index !== null) {
            return self::$index;
        }
        $questions = [];
        $df = [];
        foreach (pool::questions() as $id => $q) {
            $texts = array_merge([pool::text($id)], pool::phrasings($id));
            $all = [];
            $phrases = [];
            foreach ($texts as $t) {
                $plain = preg_replace('/\{[a-z]+\}/', ' ', $t);
                $all = array_merge($all, text::words(self::canonical($plain)));
                $phrases[] = implode(' ', text::words(self::canonical(preg_replace('/\{([a-z]+)\}/', ' blank$1 ', $t))));
            }
            $main = array_values(array_unique(text::words(self::canonical(preg_replace('/\{[a-z]+\}/', ' ', $texts[0])))));
            $all = array_values(array_unique($all));
            foreach ($all as $w) {
                $df[$w] = ($df[$w] ?? 0) + 1;
            }
            $questions[$id] = ['id' => $id, 'words' => $all, 'main' => $main, 'phrases' => array_unique($phrases),
                'blanks' => $q['blanks'], 'number' => $q['number'], 'capability' => $q['capability'], 'kind' => $q['kind']];
        }
        $total = max(1, count($questions));
        $weight = [];
        foreach ($df as $w => $n) {
            $weight[$w] = log(1 + $total / $n);
        }
        return self::$index = ['questions' => $questions, 'vocabulary' => array_keys($df), 'weight' => $weight];
    }

    /**
     * The closest questions to what was typed.
     *
     * @param string $typed
     * @param int $limit
     * @param int|null $userid Only questions this person may ask; null for the current user.
     * @param int|null $now
     * @param string|null $only Score only this question (to answer it with the details of what was typed).
     * @return array matches (each: id, score, details (blank => [value, label]), text (the question with details
     *     filled), missing (blanks still open)), nothing (true when no question fits well), found (every detail found),
     *     understood (everyday phrase => the pool's words)
     */
    public static function match(
        string $typed,
        int $limit = 3,
        ?int $userid = null,
        ?int $now = null,
        ?string $only = null
    ): array {
        global $USER;
        $userid ??= (int) $USER->id;
        $index = self::index();
        $canonical = self::canonical($typed);
        $raw = array_values(array_filter(explode(' ', $canonical), 'strlen'));
        $all = array_map([text::class, 'stem'], $raw);
        // Small words are known by their own spelling, as text::words() does.
        $stop = [];
        foreach ($raw as $i => $w) {
            if (in_array($w, text::STOP, true)) {
                $stop[$i] = true;
            }
        }
        if (!$all) {
            return ['matches' => [], 'nothing' => true, 'found' => [], 'understood' => []];
        }
        $candidates = details::find($all, $typed, $index['vocabulary'], $now);
        $learned = learned::counts(implode(' ', $all));
        $context = \context_system::instance();
        $allowed = [];
        $scored = [];
        foreach ($index['questions'] as $id => $q) {
            if ($only !== null && $id !== $only) {
                continue;
            }
            $capability = $q['capability'];
            if (!isset($allowed[$capability])) {
                $allowed[$capability] = has_capability($capability, $context, $userid);
            }
            if (!$allowed[$capability]) {
                continue;
            }
            $scored[] = self::score($q, $all, $stop, $candidates, $index['weight'], $learned[$id] ?? 0);
        }
        usort($scored, fn($a, $b) => [$b['score'], $a['number']] <=> [$a['score'], $b['number']]);
        $top = array_slice($scored, 0, $limit);
        return ['matches' => $top, 'nothing' => !$top || $top[0]['score'] < self::NOTHING, 'found' => $candidates,
            'understood' => self::understood($typed)];
    }

    /**
     * The everyday phrases of what was typed and the pool's words they became.
     *
     * @param string $typed
     * @return array phrase => canonical words
     */
    public static function understood(string $typed): array {
        $words = explode(' ', text::normalize($typed));
        $map = self::synonyms();
        $out = [];
        $count = count($words);
        for ($i = 0; $i < $count; $i++) {
            for ($n = min(self::LONGEST, $count - $i); $n >= 1; $n--) {
                $phrase = implode(' ', array_slice($words, $i, $n));
                if (isset($map[$phrase])) {
                    $out[$phrase] = $map[$phrase];
                    $i += $n - 1;
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * How well one question fits.
     *
     * @param array $q The question from index().
     * @param string[] $all What was typed, with the small words.
     * @param array $stop Positions of the small words.
     * @param array[] $candidates Details found.
     * @param array $weight Word weights.
     * @param int $learned Times people chose this question for this phrase.
     * @return array id, number, score, details, text, missing
     */
    private static function score(array $q, array $all, array $stop, array $candidates, array $weight, int $learned): array {
        // The best detail for each of the question's blanks, not overlapping.
        $details = [];
        $taken = [];
        $mine = array_values(array_filter($candidates, fn($c) => in_array($c['blank'], $q['blanks'], true)));
        usort($mine, fn($a, $b) => $b['score'] <=> $a['score']);
        foreach ($mine as $c) {
            if (isset($details[$c['blank']])) {
                continue;
            }
            $overlap = false;
            for ($i = $c['from']; $i < $c['to']; $i++) {
                $overlap = $overlap || isset($taken[$i]);
            }
            if ($overlap) {
                continue;
            }
            $details[$c['blank']] = $c;
            for ($i = $c['from']; $i < $c['to']; $i++) {
                $taken[$i] = true;
            }
        }
        // The rest of what was typed, against the question's words.
        $have = 0.0;
        $want = 0.0;
        $used = [];
        $rest = [];
        foreach ($all as $i => $w) {
            if (isset($taken[$i]) || isset($stop[$i])) {
                continue;
            }
            $rest[] = $w;
            $wt = $weight[$w] ?? 1.5;
            $want += $wt;
            $hit = self::hit($w, $q['words']);
            if ($hit !== null) {
                // A word spelled differently counts for less.
                $have += ($weight[$hit] ?? $wt) * ($hit === $w ? 1 : 0.7);
                $used[$hit] = true;
            }
        }
        $coverage = $want > 0 ? $have / $want : ($details ? 1.0 : 0.0);
        $main = $q['main'] ? count(array_filter($q['main'], fn($m) => isset($used[$m]))) / count($q['main']) : 0.0;
        // More of the question's own words in what was typed is better than words taken as details.
        $score = 0.65 * $coverage + 0.35 * $main + 0.25 * min(1.0, $have / 6);
        // Blanks: filled ones count, open ones a little against.
        $score += 0.15 * count($details) - 0.06 * (count($q['blanks']) - count($details));
        // The very words of the question or a phrasing.
        $typed = [];
        foreach ($all as $i => $w) {
            if (!isset($stop[$i])) {
                $typed[$i] = $w;
            }
        }
        foreach ($details as $blank => $d) {
            for ($i = $d['from']; $i < $d['to']; $i++) {
                unset($typed[$i]);
            }
            $typed[$d['from']] = 'blank' . $blank;
        }
        ksort($typed);
        $phrase = implode(' ', $typed);
        if (in_array($phrase, $q['phrases'], true)) {
            // A phrasing that is only a blank fits any detail, so it counts for less.
            $score += preg_match('/^(blank[a-z]+ ?)+$/', $phrase) ? 0.2 : 0.4;
        }
        if ($learned > 0) {
            $score += 0.6 * min(1.0, $learned / 3);
        }
        $text = pool::text($q['id']);
        $missing = [];
        foreach ($q['blanks'] as $blank) {
            if (isset($details[$blank])) {
                $text = str_replace('{' . $blank . '}', $details[$blank]['label'], $text);
            } else {
                $missing[] = $blank;
            }
        }
        return ['id' => $q['id'], 'number' => $q['number'], 'kind' => $q['kind'], 'score' => round($score, 4),
            'used' => count($used) + count($details), 'typed' => count($rest) + count($details),
            'details' => array_map(fn($d) => ['value' => $d['value'], 'label' => $d['label']], $details),
            'text' => $text, 'missing' => $missing];
    }

    /**
     * The question word a typed word matches: the same word, or close in spelling.
     *
     * @param string $word
     * @param string[] $words
     * @return string|null
     */
    private static function hit(string $word, array $words): ?string {
        if (in_array($word, $words, true)) {
            return $word;
        }
        foreach ($words as $w) {
            if (text::close($word, $w)) {
                return $w;
            }
        }
        return null;
    }
}
