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
 * An answer while it is worked out: the question, its details, and what has been found so far.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_context {
    /** @var string Kind of answer. */
    public string $kind;
    /** @var string The short answer. */
    public string $sentence = '';
    /** @var string ok, warn, crit or ''. */
    public string $tone = '';
    /** @var array[] Items listed under the sentence. */
    public array $items = [];
    /** @var array[] Where to go next. */
    public array $links = [];

    /**
     * Constructor.
     *
     * @param array $q The question from the pool.
     * @param array $details Blank => [value, label].
     * @param int $now
     */
    public function __construct(
        /** @var array The question. */
        public readonly array $q,
        /** @var array Details. */
        public readonly array $details,
        /** @var int Now. */
        public readonly int $now
    ) {
        $this->kind = $q['kind'];
    }

    /**
     * Add an item.
     *
     * @param string $text
     * @param \moodle_url|null $url
     * @param string $meta A second, quieter line.
     */
    public function item(string $text, ?\moodle_url $url = null, string $meta = ''): void {
        if (trim($text) === '' || count($this->items) >= answerer::ITEMS) {
            return;
        }
        $this->items[] = ['text' => $text, 'url' => $url ? $url->out(false) : null, 'meta' => $meta];
    }

    /**
     * Add a place to go next, once.
     *
     * @param string $text
     * @param \moodle_url|null $url
     */
    public function link(string $text, ?\moodle_url $url): void {
        if (!$url) {
            return;
        }
        $out = $url->out(false);
        foreach ($this->links as $link) {
            if ($link['url'] === $out) {
                return;
            }
        }
        $this->links[] = ['text' => $text, 'url' => $out];
    }

    /**
     * What the answer found.
     *
     * @return array sentence, items, links, tone
     */
    public function export(): array {
        return ['sentence' => $this->sentence, 'items' => $this->items, 'links' => $this->links, 'tone' => $this->tone];
    }
}
