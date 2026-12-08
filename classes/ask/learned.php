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
 * What Ask learns on the site: which question people choose for a phrase (only the phrase, the question and a count, no
 * names), and the site's own phrasings that administrators add (residents means learners).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learned {
    /** @var string Learned pairings: phrase, question, count. */
    public const TABLE_PAIR = 'local_chronifycompliance_askpair';
    /** @var string Local phrasings: word, what it means. */
    public const TABLE_WORD = 'local_chronifycompliance_askword';
    /** @var int Longest phrase kept, in characters. */
    public const MAX_PHRASE = 255;

    /**
     * A phrase as it is kept: the canonical words of what was typed.
     *
     * @param string $typed
     * @return string
     */
    public static function phrase(string $typed): string {
        $words = array_map([text::class, 'stem'], array_values(array_filter(explode(' ', matcher::canonical($typed)), 'strlen')));
        return \core_text::substr(implode(' ', $words), 0, self::MAX_PHRASE);
    }

    /**
     * Note that someone chose a question for what they typed.
     *
     * @param string $typed
     * @param string $questionid
     */
    public static function learn(string $typed, string $questionid): void {
        global $DB;
        $phrase = self::phrase($typed);
        if ($phrase === '' || !isset(pool::questions()[$questionid])) {
            return;
        }
        $row = $DB->get_record(self::TABLE_PAIR, ['phrase' => $phrase, 'question' => $questionid]);
        if ($row) {
            $DB->update_record(self::TABLE_PAIR, ['id' => $row->id, 'count' => $row->count + 1, 'timemodified' => time()]);
        } else {
            $DB->insert_record(self::TABLE_PAIR, ['phrase' => $phrase, 'question' => $questionid, 'count' => 1,
                'timemodified' => time()]);
        }
    }

    /**
     * How often each question was chosen for a phrase.
     *
     * @param string $phrase As phrase() gives it (canonical, stemmed words).
     * @return array question id => count
     */
    public static function counts(string $phrase): array {
        global $DB;
        if ($phrase === '') {
            return [];
        }
        return array_map('intval', $DB->get_records_menu(
            self::TABLE_PAIR,
            ['phrase' => \core_text::substr($phrase, 0, self::MAX_PHRASE)],
            '',
            'question, count'
        ));
    }

    /**
     * The site's own phrasings.
     *
     * @return array word => what it means
     */
    public static function local_words(): array {
        global $DB;
        return $DB->get_records_menu(self::TABLE_WORD, null, 'word', 'word, means');
    }

    /**
     * Add or change a phrasing of the site.
     *
     * @param string $word What people on the site say, for example residents.
     * @param string $means The pool's words, for example learners.
     */
    public static function set_word(string $word, string $means): void {
        global $DB, $USER;
        $word = \core_text::substr(trim(\core_text::strtolower($word)), 0, 100);
        $means = \core_text::substr(trim(\core_text::strtolower($means)), 0, 100);
        if ($word === '' || $means === '') {
            return;
        }
        $now = time();
        $row = $DB->get_record(self::TABLE_WORD, ['word' => $word]);
        if ($row) {
            $DB->update_record(self::TABLE_WORD, ['id' => $row->id, 'means' => $means, 'timemodified' => $now,
                'usermodified' => (int) $USER->id]);
        } else {
            $DB->insert_record(self::TABLE_WORD, ['word' => $word, 'means' => $means, 'timecreated' => $now,
                'timemodified' => $now, 'usermodified' => (int) $USER->id]);
        }
        matcher::reset();
    }

    /**
     * Remove a phrasing of the site.
     *
     * @param string $word
     */
    public static function delete_word(string $word): void {
        global $DB;
        $DB->delete_records(self::TABLE_WORD, ['word' => \core_text::strtolower(trim($word))]);
        matcher::reset();
    }

    /**
     * Cleanup: pairings of questions no longer in the pool, and pairings chosen once that were not chosen again for a year.
     *
     * @param int $now
     * @return int Rows removed.
     */
    public static function cleanup(int $now): int {
        global $DB;
        $before = $DB->count_records(self::TABLE_PAIR);
        $ids = array_keys(pool::questions());
        if ($ids) {
            [$notin, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'q', false);
            $DB->delete_records_select(self::TABLE_PAIR, "question {$notin}", $params);
        }
        $DB->delete_records_select(self::TABLE_PAIR, 'count = 1 AND timemodified < :old', ['old' => $now - YEARSECS]);
        return $before - $DB->count_records(self::TABLE_PAIR);
    }

    /**
     * The site's own phrasings with who added them.
     *
     * @return \stdClass[] word, means, usermodified, timemodified
     */
    public static function words_list(): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE_WORD, null, 'word'));
    }

    /**
     * Pairings people chose, most chosen first.
     *
     * @param int $limit
     * @return \stdClass[] id, phrase, question, count
     */
    public static function pairs(int $limit = 0): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE_PAIR, null, 'count DESC, id', '*', 0, $limit));
    }

    /**
     * Forget one pairing, or all of them.
     *
     * @param int|null $id
     */
    public static function forget(?int $id = null): void {
        global $DB;
        if ($id === null) {
            $DB->delete_records(self::TABLE_PAIR);
        } else {
            $DB->delete_records(self::TABLE_PAIR, ['id' => $id]);
        }
    }

    /**
     * What a phrasing can mean: the pool's words, and cohorts and profile values of the site.
     *
     * @return array value => label
     */
    public static function meanings(): array {
        $out = [];
        foreach (array_keys(pool::synonyms()) as $word) {
            $out[$word] = $word;
        }
        foreach (details::catalogue() as $entry) {
            if ($entry['blank'] === 'group' && count($out) < 400) {
                $out[\core_text::strtolower($entry['label'])] = $entry['label'];
            }
        }
        \core_collator::asort($out);
        return $out;
    }
}
