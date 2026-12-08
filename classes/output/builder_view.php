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
use local_chronifycompliance\ask\builder;
use moodle_url;

/**
 * The question builder page (QuestionBuilder board): the sentence with its words as chips, the five dropdowns, the
 * answer's first sentence as a preview, and what can be asked about.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builder_view implements \renderable, \templatable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param array $choice From builder::clean().
     * @param bool $morefilter Whether the second Where is shown.
     */
    public function __construct(
        /** @var array The person's choices. */
        private array $choice,
        /** @var bool Second Where shown. */
        private bool $morefilter = false
    ) {
    }

    /**
     * Address of the answer for the choices.
     *
     * @param array $choice
     * @return moodle_url|null
     */
    public static function answer_url(array $choice): ?moodle_url {
        $details = builder::details($choice);
        $id = builder::question($choice, $details);
        if ($id === null) {
            return null;
        }
        return new moodle_url('/local/chronifycompliance/ask.php', ['id' => $id] + ask_view::detail_params($details));
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $c = $this->choice;
        $details = builder::details($c);
        $id = builder::question($c, $details);
        $preview = '';
        if ($id !== null) {
            $answer = answerer::answer($id, $details);
            $preview = $answer['needs'] ? $answer['sentence'] : get_string('ask:build:matches', self::C, $answer['sentence']);
        }
        $option = fn(string $value, string $label, string $current) => ['value' => $value, 'label' => $label,
            'selected' => $value === $current];
        $who = [];
        foreach (array_keys(builder::GRAMMAR) as $key) {
            $who[] = $option($key, get_string('ask:build:who:' . $key, self::C), $c['who']);
        }
        $what = [];
        foreach (array_keys(builder::GRAMMAR[$c['who']]) as $key) {
            $what[] = $option($key, get_string('ask:build:what:' . $key, self::C), $c['what']);
        }
        $whereoptions = builder::where_options();
        $where = fn(string $current) => array_merge(
            [$option('', get_string('ask:build:where:all', self::C), $current)],
            array_map(fn($o) => $option($o['value'], $o['label'], $current), $whereoptions)
        );
        $when = [];
        foreach (builder::WHEN as $key) {
            $when[] = $option($key, get_string('ask:build:when:' . ($key ?: 'any'), self::C), $c['when']);
        }
        $by = [];
        foreach (builder::BY as $key) {
            $by[] = $option($key, get_string('ask:build:bylabel:' . $key, self::C), $c['by']);
        }
        $slot = fn(string $text) => \html_writer::span(s($text), 'lcc-ask-slot');
        $sentence = [get_string('ask:build:show', self::C), $slot(\core_text::strtolower(get_string(
            'ask:build:who:' . $c['who'],
            self::C
        ))), get_string('ask:build:link:' . $c['who'], self::C), $slot(\core_text::strtolower(get_string(
            'ask:build:what:' . $c['what'],
            self::C
        )))];
        foreach (['where', 'where2'] as $key) {
            if ($c[$key] !== '') {
                $sentence[] = get_string('ask:build:in', self::C);
                $sentence[] = $slot(builder::label(...explode(':', $c[$key], 2)));
            }
        }
        if ($c['when'] !== '') {
            $sentence[] = $slot(get_string('ask:build:when:' . $c['when'], self::C));
        }
        $sentence[] = get_string('ask:build:bylink', self::C);
        $sentence[] = $slot(get_string('ask:build:by:' . $c['by'], self::C));
        $kinds = [];
        foreach (array_keys(builder::GRAMMAR) as $key) {
            $kinds[] = ['who' => get_string('ask:build:who:' . $key, self::C),
                'what' => get_string('ask:build:about:' . $key . ':what', self::C),
                'where' => get_string('ask:build:about:' . $key . ':where', self::C),
                'when' => get_string('ask:build:about:' . $key . ':when', self::C)];
        }
        return [
            'actionurl' => (new moodle_url('/local/chronifycompliance/builder.php'))->out(false),
            'sentence' => implode(' ', $sentence),
            'who' => $who,
            'what' => $what,
            'where' => $where($c['where']),
            'where2' => $this->morefilter || $c['where2'] !== '' ? ['options' => $where($c['where2'])] : null,
            'when' => $when,
            'by' => $by,
            'cols' => $this->morefilter || $c['where2'] !== '' ? 6 : 5,
            'canadd' => !$this->morefilter && $c['where2'] === '',
            'preview' => $preview,
            'kinds' => $kinds,
        ];
    }
}
