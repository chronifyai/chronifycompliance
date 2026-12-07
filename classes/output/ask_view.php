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

namespace local_chronifycompliance\output;

use local_chronifycompliance\ask\answerer;
use local_chronifycompliance\ask\matcher;
use local_chronifycompliance\ask\suggest;
use local_chronifycompliance\ask\text;
use moodle_url;

/**
 * Ask: the answer to a question, or what was understood and the closest questions when nothing fits. Built from the
 * AskAnswer and AskNothing design boards.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ask_view implements \renderable, \templatable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Related questions offered under an answer. */
    public const RELATED = 4;
    /** @var int Closest questions when nothing fits. */
    public const CLOSEST = 3;
    /** @var bool Whether the question builder exists yet (U6). */
    public const BUILDER = false;

    /**
     * Constructor.
     *
     * @param string $typed What was typed.
     * @param string $id The question chosen, or '' for the best match.
     */
    public function __construct(
        /** @var string What was typed. */
        private string $typed,
        /** @var string Question chosen. */
        private string $id = ''
    ) {
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $result = matcher::match($this->typed, max(self::RELATED, self::CLOSEST) + 1);
        $chosen = null;
        if ($this->id !== '') {
            $only = matcher::match($this->typed, 1, null, null, $this->id);
            $chosen = $only['matches'][0] ?? null;
        } else if (!$result['nothing']) {
            $chosen = $result['matches'][0];
        }
        $base = ['typed' => $this->typed, 'askwordsurl' => has_capability('moodle/site:config', \context_system::instance())
            ? (new moodle_url('/local/chronifycompliance/askwords.php'))->out(false) : null];
        if (!$chosen) {
            return $base + $this->nothing($result);
        }
        return $base + $this->answer($chosen, $result);
    }

    /**
     * The answer.
     *
     * @param array $match
     * @param array $result Every match, for related questions.
     * @return array
     */
    private function answer(array $match, array $result): array {
        $answer = answerer::answer($match['id'], $match['details']);
        $rows = [];
        foreach ($answer['items'] as $item) {
            $rows[] = ['cells' => [['text' => $item['text'], 'url' => $item['url'], 'strong' => (bool) $item['url']],
                ['text' => $item['meta'], 'url' => null, 'strong' => false]]];
        }
        $actions = [];
        foreach ($answer['links'] as $i => $link) {
            $actions[] = ['text' => $link['text'], 'url' => $link['url'], 'primary' => $i === 0];
        }
        $related = [];
        foreach ($result['matches'] as $other) {
            if ($other['id'] !== $match['id'] && count($related) < self::RELATED) {
                $related[] = ['text' => strip_tags(suggest::sentence($other)), 'url' => suggest::url($this->typed, $other['id'])
                    ->out(false)];
            }
        }
        $title = preg_replace('/\s*\{[a-z]+\}\s*/', ' ', \local_chronifycompliance\ask\pool::text($match['id']));
        return [
            'isanswer' => true,
            'kicker' => get_string('ask:kicker:answer', self::C),
            'heading' => trim(preg_replace('/\s+/', ' ', rtrim($title, '?'))),
            'note' => get_string('ask:note', self::C, userdate(time(), get_string('strftimetime', 'langconfig'))),
            'sentence' => suggest::sentence($match),
            'lead' => $answer['sentence'],
            'sub' => '',
            'tone' => $answer['tone'],
            'needs' => $answer['needs'] ? get_string('ask:kind:' . $answer['needs'], self::C) : null,
            'tiles' => [],
            'hastiles' => false,
            'cols' => [get_string('ask:col:name', self::C), get_string('ask:col:detail', self::C)],
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'foot' => '',
            'actions' => $actions,
            'hasactions' => (bool) $actions,
            'related' => $related,
            'hasrelated' => (bool) $related,
        ];
    }

    /**
     * Nothing fits: what was understood, the closest questions and building it yourself.
     *
     * @param array $result
     * @return array
     */
    private function nothing(array $result): array {
        $index = matcher::index();
        $vocabulary = array_flip($index['vocabulary']);
        $labels = [];
        foreach ($result['found'] as $found) {
            foreach (text::words($found['label']) as $w) {
                $labels[$w] = $found;
            }
        }
        $understood = [];
        $unknown = [];
        foreach (explode(' ', matcher::canonical($this->typed)) as $raw) {
            if ($raw === '' || in_array($raw, text::STOP, true)) {
                continue;
            }
            $w = text::stem($raw);
            $known = isset($vocabulary[$w]) || isset($labels[$w]);
            if (!$known) {
                foreach ($index['vocabulary'] as $v) {
                    if (text::close($w, $v)) {
                        $known = true;
                        break;
                    }
                }
            }
            if ($known) {
                $understood[] = ['text' => $raw];
            } else {
                $unknown[] = ['text' => $raw];
            }
        }
        $closest = [];
        foreach (array_slice($result['matches'], 0, self::CLOSEST) as $match) {
            $closest[] = ['html' => suggest::sentence($match), 'uses' => get_string('ask:uses', self::C, (object) [
                'used' => min($match['used'], $match['typed']), 'typed' => max(1, $match['typed'])]),
                'url' => suggest::url($this->typed, $match['id'], true)->out(false)];
        }
        return [
            'isnothing' => true,
            'kicker' => get_string('ask:kicker', self::C),
            'heading' => $this->typed,
            'note' => get_string('ask:nothing:note', self::C),
            'understood' => $understood,
            'hasunderstood' => (bool) $understood,
            'unknown' => $unknown,
            'hasunknown' => (bool) $unknown,
            'closest' => $closest,
            'hasclosest' => (bool) $closest,
            'builder' => self::BUILDER ? ['text' => get_string('ask:builder:text', self::C),
                'url' => (new moodle_url('/local/chronifycompliance/ask.php', ['build' => 1, 'q' => $this->typed]))->out(false)]
                : null,
        ];
    }
}
