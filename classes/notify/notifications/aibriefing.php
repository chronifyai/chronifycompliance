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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\ai\briefing;
use local_chronifycompliance\notify\item;
use local_chronifycompliance\output\chat_view;

/**
 * Your week with Chronify: Monday morning, the weekly AI briefing that Chronify wrote for each site administrator (what
 * changed last week and what to do first), with a link to reply in its chat. On whenever AI is connected.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aibriefing extends admin_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'aibriefing';
    }

    /**
     * Weekly.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::WEEKLY;
    }

    /**
     * On from the start: the briefing is part of Ask Chronify.
     *
     * @return bool
     */
    public function is_default_on(): bool {
        return true;
    }

    /**
     * Defaults: Monday 7:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 7, 'weekday' => 1] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'week', 'first', 'link'];
    }

    /**
     * This week's briefings, one item per person.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $items = [];
        foreach (briefing::of_week(self::admins(), $now) as $c) {
            $items[] = new item(
                'b' . $c->id,
                [(int) $c->userid],
                self::values($c->answer->blocks, (string) $c->answer->text),
                chat_view::url((int) $c->id)
            );
        }
        return $items;
    }

    /**
     * Values for the words, from the answer.
     *
     * @param array $blocks
     * @param string $text
     * @return array
     */
    private static function values(array $blocks, string $text): array {
        $plain = fn($t) => trim(str_replace('**', '', (string) $t));
        $first = $plain($blocks['next']['text'] ?? '');
        return ['week' => $plain($text), 'first' => $first !== '' ? $first : get_string('notify:aibriefing:nofirst', self::C),
            'paragraphs' => array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $plain($text))), 'strlen')),
            'firstparagraphs' => array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', $first)), 'strlen'))];
    }

    /**
     * The briefing as HTML.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @param string $text
     * @return string|null
     */
    protected function html(item $item, \stdClass $user, array $settings, string $text): ?string {
        global $OUTPUT;
        if (trim((string) $settings['text']) !== '') {
            return null;
        }
        return $OUTPUT->render_from_template('local_chronifycompliance/notify_aibriefing', [
            'firstname' => $user->firstname,
            'paragraphs' => array_map(fn($p) => ['text' => $p], $item->a['paragraphs']),
            'first' => array_map(fn($p) => ['text' => $p], $item->a['firstparagraphs']),
            'url' => $item->url->out(false),
        ]);
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item(
            'sample',
            [(int) $user->id],
            self::values(
                ['next' => ['text' => get_string('notify:aibriefing:examplefirst', self::C)]],
                get_string('notify:aibriefing:exampleweek', self::C)
            ),
            chat_view::url()
        );
    }

    /**
     * Briefings written this week.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $n = count(briefing::of_week(self::admins(), $now));
        return ['value' => $n, 'display' => (string) $n];
    }
}
