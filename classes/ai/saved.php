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

namespace local_chronifycompliance\ai;

/**
 * An answer of Chronify saved on a dashboard: the tool call behind its report, read again with today's data each time
 * the dashboard opens or its briefing is made, as the person who opens it. No AI is asked again.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class saved {
    /** @var int Rows of the answer kept. */
    public const ROWS = 50;
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * The dashboard item of an answer's report: t (tool), a (arguments), s (title, figures, columns, chart, parts).
     *
     * @param int $messageid
     * @param int $userid Whose chat it is.
     * @return array|null Null when the answer has no report that can be read again.
     */
    public static function item_from_message(int $messageid, int $userid): ?array {
        global $DB;
        $m = $DB->get_record(chat::MSG, ['id' => $messageid, 'userid' => $userid, 'role' => 'assistant']);
        $r = $m ? ((array) json_decode((string) $m->blocks, true))['report'] ?? null : null;
        if (empty($r['call']['name']) || empty($r['spec'])) {
            return null;
        }
        $spec = $r['spec'];
        $spec['title'] = (string) $r['title'];
        return self::clean(['t' => $r['call']['name'], 'a' => $r['call']['args'], 's' => $spec]);
    }

    /**
     * A saved item as stored: a known tool, scalar arguments, and the drawing.
     *
     * @param array $item
     * @return array|null
     */
    public static function clean(array $item): ?array {
        $tool = (string) ($item['t'] ?? '');
        if (!isset(toolbox::all()[$tool])) {
            return null;
        }
        $args = array_filter((array) ($item['a'] ?? []), fn($v) => is_scalar($v));
        $s = (array) ($item['s'] ?? []);
        $words = fn($list) => array_values(array_filter(
            array_map('strval', (array) $list),
            fn($w) => preg_match('/^[a-z0-9_]+$/', $w)
        ));
        return ['t' => $tool, 'a' => $args, 's' => [
            'title' => \core_text::substr(trim(strip_tags((string) ($s['title'] ?? ''))), 0, 120),
            'figures' => $words($s['figures'] ?? []),
            'columns' => $words($s['columns'] ?? []),
            'chart' => preg_match('/^[a-z0-9_]+$/', (string) ($s['chart'] ?? '')) || ($s['chart'] ?? '') === answer::FIGURE_BARS
                ? (string) $s['chart'] : '',
            'parts' => $words($s['parts'] ?? []),
            // A summary card's completion against the target: the figures it reads.
            'target' => is_array($s['target'] ?? null) ? array_map(
                fn($w) => preg_match('/^[a-z0-9_]+$/', (string) $w) ? (string) $w : '',
                array_intersect_key($s['target'], array_flip(['value', 'goal', 'more']))
            ) : null,
        ]];
    }

    /**
     * The saved answer with today's data, shaped like an answer of Ask (question, sentence, tone, items, links), for
     * dashboards and their briefings. Read as the current user, within what they may see.
     *
     * @param array $item
     * @param int|null $now
     * @return array|null Null when there is nothing to show (the tool gave nothing or is not theirs to use).
     */
    public static function answer(array $item, ?int $now = null): ?array {
        $item = self::clean($item);
        if (!$item) {
            return null;
        }
        // Nothing is sent anywhere here, so names stay as they are.
        $context = context::current($now, true);
        $result = toolbox::call($item['t'], $item['a'], $context);
        $spec = $item['s'] + ['call' => 'c'];
        $report = answer::report($spec, ['c' => ['name' => $item['t'], 'args' => $item['a'], 'result' => $result]]);
        if (!$report) {
            return null;
        }
        $sentence = implode(' · ', array_map(fn($f) => $f['label'] . ' ' . $f['value'], $report['figures']));
        if ($report['target']) {
            $sentence .= ($sentence !== '' ? ' · ' : '') . $report['target']['label'] . ' ' . $report['target']['value'];
        }
        $items = [];
        foreach (array_slice($report['rows'], 0, self::ROWS) as $row) {
            $cells = array_column($row['cells'], 'value');
            $items[] = ['text' => (string) array_shift($cells), 'url' => null,
                'meta' => implode(' · ', array_filter($cells, fn($c) => $c !== ''))];
        }
        $links = array_map(fn($s) => ['text' => $s['label'], 'url' => $s['url']], $report['sources']);
        return [
            'question' => $item['s']['title'] !== '' ? $item['s']['title'] : $report['title'],
            'sentence' => $sentence !== '' ? $sentence . '.' : get_string('ai:saved:rows', self::C, count($items)),
            'tone' => '',
            'items' => $items,
            'links' => $links,
            'askurl' => (new \moodle_url('/local/chronifycompliance/chat.php'))->out(false),
        ];
    }
}
