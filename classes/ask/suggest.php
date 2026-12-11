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

use moodle_url;

/**
 * Suggestions as you type: the best question with its details, what was understood, other questions, the details found
 * (a course, a person, a report) and a Help section.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class suggest {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Other questions listed. */
    public const QUESTIONS = 3;
    /** @var string[] Details listed as their own suggestion, and the question each opens. */
    private const OPENS = ['course' => 'coursedoing', 'person' => 'persondoing', 'report' => 'openreport',
        'check' => 'checkproblem', 'category' => null];

    /**
     * Address of the answer to a question for what was typed.
     *
     * @param string $typed
     * @param string $id
     * @param bool $pick Whether the person chose it from the suggestions (Ask learns the pairing).
     * @return moodle_url
     */
    public static function url(string $typed, string $id, bool $pick = false): moodle_url {
        return new moodle_url('/local/chronifycompliance/ask.php', array_filter(['q' => $typed, 'id' => $id,
            'pick' => $pick ? 1 : null]));
    }

    /**
     * The question's words with its details as chips and its open blanks as placeholders, as HTML.
     *
     * @param array $match A match from matcher::match().
     * @return string
     */
    public static function sentence(array $match): string {
        $parts = preg_split('/(\{[a-z]+\})/', pool::text($match['id']), -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($parts as $part) {
            if (preg_match('/^\{([a-z]+)\}$/', $part, $m)) {
                $detail = $match['details'][$m[1]] ?? null;
                $out .= $detail ? \html_writer::span(s($detail['label']), 'lcc-ask-slot')
                    : \html_writer::span(s(get_string('ask:kind:' . $m[1], self::C)), 'lcc-ask-slot is-open');
            } else {
                $out .= s($part);
            }
        }
        return trim($out);
    }

    /**
     * What Ask understood, in words.
     *
     * @param array $result From matcher::match().
     * @return string HTML.
     */
    public static function understood(array $result): string {
        $parts = [];
        foreach ($result['matches'][0]['details'] ?? [] as $blank => $detail) {
            $parts[] = get_string('ask:understood:detail', self::C, (object) ['label' => s($detail['label']),
                'blank' => get_string('ask:kind:' . $blank, self::C)]);
        }
        foreach ($result['understood'] as $phrase => $canonical) {
            $parts[] = get_string('ask:understood:word', self::C, (object) ['phrase' => s($phrase), 'means' => s($canonical)]);
        }
        return $parts ? get_string('ask:understood', self::C, implode(', ', $parts)) : '';
    }

    /**
     * Suggestions for what was typed.
     *
     * @param string $typed
     * @return array best (url, html, understood) or null, items (kind, text, meta, url), nothing, typed
     */
    public static function for(string $typed): array {
        $typed = \core_text::substr(trim($typed), 0, 200);
        $result = matcher::match($typed, self::QUESTIONS + 1);
        $out = ['typed' => $typed, 'best' => null, 'items' => [], 'nothing' => $result['nothing'], 'ai' => null];
        if ($typed !== '' && \local_chronifycompliance\ai\settings::can_ask()) {
            // Ask Chronify comes first: it answers anything about the site's data, in a chat.
            $out['ai'] = ['url' => (new moodle_url('/local/chronifycompliance/chat.php', ['q' => $typed, 'sesskey' => sesskey()]))
                ->out(false), 'text' => $typed];
        }
        if (!$result['matches']) {
            return $out;
        }
        $first = $result['matches'][0];
        if (!$result['nothing']) {
            $out['best'] = ['url' => self::url($typed, $first['id'], true)->out(false), 'html' => self::sentence($first),
                'understood' => self::understood($result)];
        }
        foreach (array_slice($result['matches'], $result['nothing'] ? 0 : 1) as $match) {
            $out['items'][] = ['kind' => get_string('ask:kind:question', self::C), 'text' => strip_tags(self::sentence($match)),
                'meta' => '', 'url' => self::url($typed, $match['id'], true)->out(false)];
        }
        $seen = [];
        foreach ($result['found'] as $found) {
            $blank = $found['blank'];
            if (!array_key_exists($blank, self::OPENS) || isset($seen[$blank]) || count($out['items']) >= 7) {
                continue;
            }
            $seen[$blank] = true;
            $opens = self::OPENS[$blank];
            $url = $opens ? self::url($found['label'], $opens, true) : new moodle_url(
                '/local/chronifycompliance/reports.php',
                ['report' => 'courseprogress', 'category' => $found['value']]
            );
            if ($blank === 'report') {
                $url = new moodle_url('/local/chronifycompliance/reports.php', ['report' => $found['value']]);
            }
            $out['items'][] = ['kind' => get_string('ask:kind:' . $blank, self::C), 'text' => $found['label'], 'meta' => '',
                'url' => $url->out(false)];
        }
        if (!$result['nothing']) {
            $out['items'][] = ['kind' => get_string('ask:kind:help', self::C), 'text' => get_string(
                'ask:help:search',
                self::C,
                $typed
            ), 'meta' => '', 'url' => (new moodle_url('/local/chronifycompliance/help.php'))->out(false)];
        }
        return $out;
    }
}
