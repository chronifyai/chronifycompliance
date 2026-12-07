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
use local_chronifycompliance\ask\pool;
use moodle_url;

/**
 * One dashboard: its questions answered from the plugin's tables, each with its sentence, first rows and where to go.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dash_view implements \renderable, \templatable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Rows shown per question. */
    public const ROWS = 5;

    /**
     * Constructor.
     *
     * @param string $name
     * @param array[] $items Each: q, d
     * @param string $role Ready made role, or gallery::YOURS.
     * @param int $id Saved dashboard id, 0 for a ready made one.
     * @param string $ready Ready made key, '' for a saved one.
     * @param bool $editing Whether the rename and remove controls show.
     */
    public function __construct(
        /** @var string Name. */
        private string $name,
        /** @var array[] Questions. */
        private array $items,
        /** @var string Role. */
        private string $role,
        /** @var int Saved id. */
        private int $id = 0,
        /** @var string Ready made key. */
        private string $ready = '',
        /** @var bool Editing. */
        private bool $editing = false
    ) {
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $base = new moodle_url(dash_gallery::URL, $this->id ? ['id' => $this->id] : ['ready' => $this->ready]);
        $panels = [];
        foreach ($this->items as $index => $item) {
            if (!pool::allowed($item['q'])) {
                continue;
            }
            $answer = answerer::answer($item['q'], $item['d']);
            $rows = [];
            foreach (array_slice($answer['items'], 0, self::ROWS) as $row) {
                $rows[] = ['text' => $row['text'], 'url' => $row['url'], 'meta' => $row['meta']];
            }
            $link = $answer['links'][0] ?? null;
            $panels[] = [
                'question' => $answer['question'],
                'sentence' => $answer['sentence'],
                'tone' => $answer['tone'],
                'rows' => $rows,
                'hasrows' => (bool) $rows,
                'more' => count($answer['items']) > self::ROWS ? get_string('dash:more', self::C, (object) ['shown' => self::ROWS,
                    'total' => count($answer['items'])]) : '',
                'link' => $link,
                'askurl' => (new moodle_url('/local/chronifycompliance/ask.php', ['id' => $item['q']]
                    + ask_view::detail_params($item['d'])))->out(false),
                'removeurl' => $this->editing ? (new moodle_url($base, ['action' => 'remove', 'item' => $index,
                    'sesskey' => sesskey(), 'edit' => 1]))->out(false) : null,
            ];
        }
        return [
            'kicker' => get_string('dash:kicker', self::C, get_string('dash:role:' . $this->role, self::C)),
            'heading' => $this->name,
            'note' => get_string('dash:note', self::C, userdate(time(), get_string('strftimetime', 'langconfig'))),
            'galleryurl' => (new moodle_url(dash_gallery::URL))->out(false),
            'own' => (bool) $this->id,
            'editing' => $this->editing,
            'editurl' => (new moodle_url($base, ['edit' => 1]))->out(false),
            'doneurl' => $base->out(false),
            'copyurl' => $this->ready ? (new moodle_url(dash_gallery::URL, ['action' => 'copy', 'ready' => $this->ready,
                'sesskey' => sesskey()]))->out(false) : null,
            'renameurl' => $base->out(false),
            'deleteurl' => $this->id ? (new moodle_url(dash_gallery::URL, ['action' => 'delete', 'id' => $this->id,
                'sesskey' => sesskey()]))->out(false) : null,
            'addurl' => (new moodle_url('/local/chronifycompliance/builder.php'))->out(false),
            'sesskey' => sesskey(),
            'panels' => $panels,
            'haspanels' => (bool) $panels,
        ];
    }
}
