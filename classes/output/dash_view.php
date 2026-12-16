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
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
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
     * @param string[] $measures Early warning measures explained, the main one first.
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
        private bool $editing = false,
        /** @var string[] Early warning measures explained, main first; none for no explanation. */
        private array $measures = []
    ) {
    }

    /**
     * The meeting briefing of this dashboard.
     *
     * @return \local_chronifycompliance\dash\briefing
     */
    public function briefing(): \local_chronifycompliance\dash\briefing {
        return new \local_chronifycompliance\dash\briefing($this->name, $this->items, $this->measures);
    }

    /**
     * Whether the dashboard explains early warnings.
     *
     * @return bool
     */
    public function has_explanation(): bool {
        return (bool) $this->measures;
    }

    /**
     * Name of the dashboard.
     *
     * @return string
     */
    public function get_name(): string {
        return $this->name;
    }

    /**
     * Name of the main measure.
     *
     * @return string
     */
    public function get_measure_name(): string {
        return $this->measures ? get_string('warn:measure:' . $this->measures[0], self::C) : '';
    }

    /**
     * The explainer of this dashboard.
     *
     * @return \local_chronifycompliance\warn\explainer
     */
    public function explainer(): \local_chronifycompliance\warn\explainer {
        return new \local_chronifycompliance\warn\explainer(
            $this->measures,
            new \local_chronifycompliance\warn\population(\local_chronifycompliance\warn\measures::details_of($this->items))
        );
    }

    /**
     * Tiles, what this shows, the chart and the list for advisors.
     *
     * @param moodle_url $base Address of the dashboard.
     * @return array
     */
    private function explain(moodle_url $base): array {
        $explainer = $this->explainer();
        $system = \context_system::instance();
        $cansend = \local_chronifycompliance\local\features::on('messages')
            && has_capability('local/chronifycompliance:sendcoursemessage', $system);
        $explanation = $explainer->explanation(
            has_capability('local/chronifycompliance:applyfix', $system),
            $cansend,
            new moodle_url($base, ['action' => 'advisors', 'sesskey' => sesskey()])
        );
        $list = $explainer->advisor_list();
        $rows = array_map(fn($r) => $r + ['coursetext' => implode(', ', $r['courses'])], $list['rows']);
        $tiles = $explainer->tiles();
        $chart = $explainer->chart();
        return [
            'note' => $explainer->note(),
            'tiles' => $tiles,
            'tilecount' => count($tiles),
            'changed' => $explanation['changed'],
            'why' => $explanation['why'],
            'next' => $explanation['next'],
            'actions' => $explanation['actions'],
            'hasactions' => (bool) $explanation['actions'],
            'chart' => $chart,
            'hasbars' => (bool) $chart['bars'],
            'advisors' => $list['total'] ? ['sub' => $list['sub'], 'rows' => $rows,
                'measure' => get_string('warn:measure:' . $this->measures[0], self::C),
                'csvurl' => (new moodle_url($base, ['action' => 'csv', 'sesskey' => sesskey()]))->out(false),
                'foot' => count($rows) < $list['total'] ? get_string('warn:advisors:foot', self::C, (object) [
                    'shown' => count($rows), 'total' => number_format($list['total'])]) : ''] : null,
        ];
    }

    /**
     * The schedule button: when the dashboard is sent, and the choices.
     *
     * @param moodle_url $base
     * @return array label, options (label, url, active)
     */
    private function schedule_menu(moodle_url $base): array {
        global $USER;
        $current = \local_chronifycompliance\dash\store::get($this->id, (int) $USER->id)->schedule ?? '';
        $options = [];
        foreach ([\local_chronifycompliance\dash\store::SCHEDULE_MONDAY, ''] as $value) {
            $options[] = ['label' => get_string('dash:schedule:' . ($value ?: 'never'), self::C), 'active' => $value === $current,
                'url' => (new moodle_url($base, ['action' => 'schedule', 'schedule' => $value, 'sesskey' => sesskey()]))
                    ->out(false)];
        }
        return ['label' => get_string('dash:schedule:' . ($current ?: 'off'), self::C), 'options' => $options,
            'url' => $options[$current ? 1 : 0]['url']];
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
            if (isset($item['t'])) {
                $answer = \local_chronifycompliance\ai\saved::answer($item);
                if (!$answer) {
                    continue;
                }
            } else if (!pool::allowed($item['q'])) {
                continue;
            } else {
                $answer = answerer::answer($item['q'], $item['d']);
            }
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
                'askurl' => $answer['askurl'] ?? (new moodle_url('/local/chronifycompliance/ask.php', ['id' => $item['q']]
                    + ask_view::detail_params($item['d'])))->out(false),
                'removeurl' => $this->editing ? (new moodle_url($base, ['action' => 'remove', 'item' => $index,
                    'sesskey' => sesskey(), 'edit' => 1]))->out(false) : null,
            ];
        }
        $explain = $this->measures ? $this->explain($base) : null;
        return [
            'kicker' => get_string('dash:kicker', self::C, get_string('dash:role:' . $this->role, self::C)),
            'heading' => $this->name,
            'note' => $explain['note'] ?? get_string('dash:note', self::C, userdate(time(), get_string(
                'strftimetime',
                'langconfig'
            ))),
            'explain' => $explain,
            'briefingurl' => (new moodle_url($base, ['action' => 'briefing']))->out(false),
            'schedule' => $this->id ? $this->schedule_menu($base) : null,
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
