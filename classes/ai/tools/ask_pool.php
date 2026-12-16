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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\ask\answerer;
use local_chronifycompliance\ask\matcher;

/**
 * Tool: the tested answer of a question Ask already knows.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask_pool extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'ask_pool';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Matches the question against Ask\'s 213 known questions and, when one fits well, gives its tested  ' .
            'answer: the sentence, the items listed and the page to open. Use it first: a tested answer is the  ' .
            'most reliable. When nothing fits, it says so and gives the nearest questions.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_KNOWLEDGE;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['question' => [self::TEXT, 'The question, in the asker\'s words.', true]];
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $match = matcher::match((string) $args['question'], 5, $context->userid, $context->now);
        $r = new result();
        if ($match['nothing'] || !$match['matches']) {
            $r->figures = ['found' => false];
            $r->rows = array_map(fn($m) => ['nearest_question' => strip_tags((string) $m['text'])], $match['matches']);
            $r->total = count($r->rows);
            return $r;
        }
        // A question that needs nothing more beats one still asking for a person or a course.
        // A period or a number can be left out (30 days, no limit).
        $complete = array_values(array_filter(
            $match['matches'],
            fn($m) => !array_diff((array) $m['missing'], ['period', 'number'])
        ));
        $best = $complete[0] ?? $match['matches'][0];
        $a = answerer::answer($best['id'], $best['details'], $context->now);
        $r->figures = ['found' => true, 'question' => str_replace(
            ['{period}', ' {number}'],
            ['30 days', ''],
            strip_tags((string) $a['question'])
        ),
            'answer' => html_to_text((string) $a['sentence'], 0, false), 'needs' => $a['needs'] ?? null];
        $items = [];
        if (!$context->sendnames && $a['items']) {
            $r->notes[] = 'The items of this answer may name people, and names are not sent on this site,
                so only their number is given.';
            $r->figures['items'] = count($a['items']);
            $a['items'] = [];
        }
        foreach ((array) $a['items'] as $item) {
            $items[] = ['text' => html_to_text((string) $item['text'], 0, false),
                'detail' => strip_tags((string) ($item['meta'] ?? ''))];
        }
        $r->page($items, ['limit' => result::MAX_ROWS]);
        foreach ((array) $a['links'] as $link) {
            $r->source(strip_tags((string) $link['text']), (string) $link['url']);
        }
        return $r;
    }
}
