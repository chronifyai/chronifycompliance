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

namespace local_chronifycompliance\fixhelp;

/**
 * One step of a guided fix: what to do, who does it, values to set, a link and text to copy.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class step {
    /** @var string The site administrator does it in Moodle. */
    public const WHO_ADMIN = 'admin';
    /** @var string The course author does it in the authoring tool. */
    public const WHO_AUTHOR = 'author';
    /** @var string IT does it on the server. */
    public const WHO_IT = 'it';

    /** @var array[] Values to set: label, now, need. */
    private array $values = [];
    /** @var \moodle_url|null Page that opens the place to change. */
    private ?\moodle_url $url = null;
    /** @var string Label of the link. */
    private string $urllabel = '';
    /** @var string|null Text to copy, for example a command. */
    private ?string $copy = null;
    /** @var bool Whether the step has a Done box (the last step, Check again, has none). */
    private bool $tick = true;

    /**
     * A step.
     *
     * @param string $id Short id, stable for the check, used to save progress.
     * @param string $title What to do, in a few words.
     * @param string $text How to do it.
     * @param string $who One of the WHO_* constants.
     */
    public function __construct(
        /** @var string Short id, stable for the check. */
        public readonly string $id,
        /** @var string What to do, in a few words. */
        public readonly string $title,
        /** @var string How to do it. */
        public readonly string $text,
        /** @var string One of the WHO_* constants. */
        public readonly string $who = self::WHO_ADMIN
    ) {
    }

    /**
     * Add a value to set.
     *
     * @param string $label Setting name.
     * @param string|null $now Current value, null when unknown.
     * @param string $need Value it needs.
     * @return self
     */
    public function value(string $label, ?string $now, string $need): self {
        $this->values[] = ['label' => $label, 'now' => $now, 'need' => $need];
        return $this;
    }

    /**
     * Add a link that opens the place to change.
     *
     * @param \moodle_url $url
     * @param string $label
     * @return self
     */
    public function link(\moodle_url $url, string $label): self {
        $this->url = $url;
        $this->urllabel = $label;
        return $this;
    }

    /**
     * Add text to copy.
     *
     * @param string $text
     * @return self
     */
    public function copy(string $text): self {
        $this->copy = $text;
        return $this;
    }

    /**
     * No Done box: the step is done by the panel's own button.
     *
     * @return self
     */
    public function no_tick(): self {
        $this->tick = false;
        return $this;
    }

    /**
     * Data for the template.
     *
     * @param int $number Position, from 1.
     * @param bool $done Whether the administrator ticked it.
     * @return array
     */
    public function export(int $number, bool $done): array {
        return [
            'id' => $this->id,
            'number' => $number,
            'title' => $this->title,
            'text' => $this->text,
            'who' => get_string('fixhelp:who:' . $this->who, 'local_chronifycompliance'),
            'whokey' => $this->who,
            'values' => array_map(fn($v) => $v + ['same' => $v['now'] !== null && $v['now'] === $v['need'],
                'hasnow' => $v['now'] !== null], $this->values),
            'hasvalues' => (bool) $this->values,
            'url' => $this->url ? $this->url->out(false) : null,
            'urllabel' => $this->urllabel,
            'copy' => $this->copy,
            'tick' => $this->tick,
            'done' => $done && $this->tick,
        ];
    }
}
