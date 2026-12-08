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
 * Words for matching: lower case without punctuation, light stemming, small words dropped, and close spelling.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text {
    /** @var string[] Words that say little about which question is meant. */
    public const STOP = ['a', 'an', 'the', 'is', 'are', 'am', 'be', 'been', 'do', 'does', 'did', 'our', 'we', 'us', 'of', 'to',
        'in', 'on', 'for', 'and', 'or', 'with', 'what', 'which', 'who', 'whom', 'whose', 'can',
        'could', 'has', 'have', 'this', 'that', 'these', 'those', 'there', 'any', 'by', 'it', 'its', 'my', 'i', 'you',
        'your', 'as', 'at', 'from', 'than', 'will', 'was', 'were', 'so', 'please', 'tell', 'give', 'list', 'get',
        'all', 'some', 'there', 'about', 'into', 'their', 'they', 'them', 'he', 'she', 'his', 'her', 'would', 'should', 'just',
        'still', 'now', 'yet', 'out', 'up', 'if', 'want', 'know', 'see', 'let'];

    /**
     * Lower case, apostrophes dropped (can't is cant), anything else that is not a letter or digit a space.
     * Dots and hyphens between digits or capitals stay (5.3, PR.AA-01).
     *
     * @param string $value
     * @return string
     */
    public static function normalize(string $value): string {
        $value = \core_text::strtolower(str_replace(["\u{2019}", "\u{2018}", chr(96)], "'", $value));
        $value = str_replace("'", '', $value);
        $value = preg_replace('/(?<=[0-9a-z])[.\-](?=[0-9a-z])/u', '_', $value);
        $value = preg_replace('/[^\p{L}\p{N}_%]+/u', ' ', $value);
        return trim(str_replace('_', '.', preg_replace('/\s+/', ' ', $value)));
    }

    /**
     * A word with its plural or ing form trimmed, so courses and course match.
     *
     * @param string $word
     * @return string
     */
    public static function stem(string $word): string {
        $length = \core_text::strlen($word);
        if ($length > 4 && str_ends_with($word, 'ies')) {
            return \core_text::substr($word, 0, -3) . 'y';
        }
        if ($length > 5 && str_ends_with($word, 'ing')) {
            return \core_text::substr($word, 0, -3);
        }
        if ($length > 3 && str_ends_with($word, 's') && !str_ends_with($word, 'ss') && !str_ends_with($word, 'us')) {
            return \core_text::substr($word, 0, -1);
        }
        return $word;
    }

    /**
     * The words of a text: normalized, stemmed, small words left out.
     *
     * @param string $value
     * @param bool $keepstop Keep the small words (for finding names in what was typed).
     * @return string[]
     */
    public static function words(string $value, bool $keepstop = false): array {
        $out = [];
        foreach (explode(' ', self::normalize($value)) as $word) {
            if ($word === '' || (!$keepstop && in_array($word, self::STOP, true))) {
                continue;
            }
            $out[] = self::stem($word);
        }
        return $out;
    }

    /**
     * Whether two words are close enough in spelling: the same, or one letter apart from 5 letters, two from 8, starting the same.
     *
     * @param string $a
     * @param string $b
     * @return bool
     */
    public static function close(string $a, string $b): bool {
        if ($a === $b) {
            return true;
        }
        $length = min(strlen($a), strlen($b));
        if ($length < 5 || abs(strlen($a) - strlen($b)) > 2 || substr($a, 0, 2) !== substr($b, 0, 2)) {
            return false;
        }
        $limit = $length >= 8 ? 2 : 1;
        return levenshtein($a, $b) <= $limit;
    }
}
