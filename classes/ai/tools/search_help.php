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
use local_chronifycompliance\help\help_content;

/**
 * Tool: passages from the plugin's own Help.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_help extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'search_help';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Searches the plugin\'s own Help for words and gives the passages that match, with their section and a  ' .
            'link. Use it for how to questions and to explain what a screen or setting does. Advice must come  ' .
            'from these passages or from finding_detail, never from elsewhere.';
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
        return ['words' => [self::TEXT, 'What to look for.', true]];
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $words = array_filter(\local_chronifycompliance\ask\text::words((string) $args['words']));
        if (!$words) {
            return result::error('Give some words to search for.');
        }
        $rows = [];
        foreach (help_content::get_sections() as $section) {
            $heading = (string) $section['title'];
            $anchor = (string) $section['id'];
            foreach ((array) $section['blocks'] as $block) {
                if (isset($block['h3'])) {
                    $heading = $section['title'] . ': ' . $block['h3'];
                    $anchor = (string) ($block['id'] ?? $anchor);
                    continue;
                }
                $text = trim(implode(' ', array_map('strval', array_filter([$block['p'] ?? null, $block['caption'] ?? null,
                    isset($block['ul']) ? implode(' ', (array) $block['ul']) : null]))));
                if ($text === '') {
                    continue;
                }
                $have = \local_chronifycompliance\ask\text::words($text . ' ' . $heading);
                $score = count(array_intersect($words, $have));
                if ($score) {
                    $rows[] = ['score' => $score, 'section' => $heading, 'text' => strip_tags($text),
                        'url' => context::url('help.php') . '#' . $anchor];
                }
            }
        }
        usort($rows, fn($a, $b) => $b['score'] <=> $a['score']);
        $rows = array_map(function ($row) {
            unset($row['score']);
            return $row;
        }, array_slice($rows, 0, 10));
        $r = (new result())->page($rows, ['limit' => 10]);
        $r->figures = ['passages' => count($rows)];
        $r->source(get_string('nav:help', 'local_chronifycompliance'), context::url('help.php'));
        return $r;
    }
}
