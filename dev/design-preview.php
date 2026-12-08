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

/**
 * Development only (not in the release ZIP): a designed report drawn with the sample values of its design board, in
 * the real Moodle page, for dev/design-check.py to compare with the board.
 *
 * Open /local/chronifycompliance/dev/design-preview.php?board=RepAssignments as an administrator.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_chronifycompliance\report\design;

require(__DIR__ . '/../../../config.php');

require_login(null, false);
require_capability('moodle/site:config', context_system::instance());
$board = required_param('board', PARAM_ALPHANUM);
$file = __DIR__ . '/design/fixtures/' . $board . '.json';
if (!is_readable($file)) {
    throw new moodle_exception('invalidparameter');
}
$fx = json_decode(file_get_contents($file), true);
$text = fn($s) => html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8');

\local_chronifycompliance\local\page::setup_site(
    new moodle_url('/local/chronifycompliance/dev/design-preview.php', ['board' => $board]),
    $text($fx['name'])
);

$cards = function (array $card) use ($text): array {
    $c = $card['chart'];
    switch ($c['type']) {
        case 'hbars':
            $chart = design::hbars(array_map(fn($r) => [$text($r[0]), $r[1], $text($r[2]), $r[3]], $c['rows']), $c['labelwidth']);
            break;
        case 'columns':
            $chart = design::columns(array_map(fn($r) => [$text($r[0]), $r[1], $r[2]], $c['cols']), $c['height'], $c['marker']);
            break;
        case 'line':
            $chart = design::line($c['values'], array_map($text, $c['labels']), $c['height']);
            break;
        case 'stack':
            $chart = design::stack(
                array_map(fn($r) => [$text($r[0]), $r[1]], $c['rows']),
                array_map(fn($l) => [$text($l[0]), $l[1]], $c['legend'])
            );
            break;
        case 'ranges':
            $chart = design::ranges(
                array_map(fn($r) => [$text($r[0]), $r[1], $r[2], $r[3], $r[4], $text($r[5])], $c['rows']),
                $c['scale'],
                $c['ticks'],
                $c['legend']
            );
            break;
        default:
            $chart = design::steps(array_map(fn($r) => [$text($r[0]), $r[1]], $c['rows']), $c['started'], $c['stopped']);
    }
    return ['title' => $text($card['title']), 'sub' => $text($card['sub']), 'note' => $text($card['note']), 'chart' => $chart];
};

$periods = [];
foreach (['7 days', '30 days', '90 days', '1 year'] as $label) {
    $periods[] = ['label' => $label, 'active' => $label === '30 days', 'url' => '#'];
}
$selects = [];
foreach ($fx['selects'] as $i => $select) {
    $selects[] = ['id' => 'lcc-dsel-' . $i, 'field' => 'x[' . $i . ']', 'label' => $text($select['label']),
        'options' => [['value' => '', 'label' => $text($select['value']), 'selected' => true]]];
}
$rows = [];
foreach ($fx['cardrows'] as $row) {
    $rows[] = ['ratio' => $row['ratio'], 'two' => count($row['cards']) > 1, 'cards' => array_map($cards, $row['cards'])];
}
$head = [];
foreach ($fx['table']['cols'] ?? [] as $i => $col) {
    $sorted = $i === $fx['table']['sortcol'];
    $head[] = ['title' => trim($col), 'right' => str_ends_with($col, ' '), 'sortable' => true, 'sorted' => $sorted,
        'ariasort' => $sorted ? 'descending' : null, 'arrow' => $sorted ? "\u{25BC}" : "\u{2195}", 'url' => '#'];
}
$tablerows = [];
foreach ($fx['table']['rows'] ?? [] as $row) {
    $cells = [];
    foreach ($row as $i => $cell) {
        $tone = null;
        if (preg_match('/color:#(C2300F|8A5A00|2F6B00|4A4F57)/i', $cell, $m)) {
            $tone = ['C2300F' => 'crit', '8A5A00' => 'warn', '2F6B00' => 'ok', '4A4F57' => 'info'][strtoupper($m[1])];
        }
        $cells[] = ['html' => s($text($cell)), 'url' => str_starts_with($cell, '<a') ? '#' : null,
            'tone' => str_starts_with($cell, '<span') ? $tone : null, 'right' => str_ends_with($fx['table']['cols'][$i], ' ')];
    }
    $tablerows[] = ['cells' => $cells];
}
$context = [
    'id' => strtolower($board), 'name' => $text($fx['name']), 'tag' => $text($fx['tag']), 'catalogurl' => '#',
    'headline' => $text($fx['headline']), 'description' => $text($fx['description']),
    'dataage' => '<p class="local-chronifycompliance-dataage">Data as of 4:00 AM today. '
        . '<button type="button" class="btn btn-link p-0 align-baseline">Refresh now</button></p>',
    'pinned' => false, 'pinlabel' => 'Pin', 'sesskey' => sesskey(), 'returnto' => 'report', 'actionurl' => '#',
    'reports' => [['name' => $text($fx['name']), 'active' => true, 'pinned' => false, 'url' => '#']],
    'exports' => [], 'ready' => true, 'hascontrols' => true,
    'periods' => $fx['period'] ? $periods : [], 'selects' => $selects, 'hidden' => [],
    'numbers' => array_map(fn($n) => ['label' => $text($n['label']), 'value' => $text($n['value']), 'sub' => $text($n['sub']),
        'tone' => $n['tone']], $fx['numbers']),
    'numbercount' => count($fx['numbers']),
    'cardrows' => $rows,
    'leadpanel' => isset($fx['wave']) ? $OUTPUT->render_from_template(
        'local_chronifycompliance/renewal_wave',
        $fx['wave'] + ['panel' => false]
    ) : (isset($fx['lead']) ? $OUTPUT->render_from_template($fx['lead']['template'], $fx['lead']['context']) : null),
    'designedtable' => !isset($fx['table']) ? null : ['head' => $head, 'rows' => $tablerows, 'hasrows' => true,
        'showing' => 'Showing 1 to ' . count($tablerows) . ' of 186',
        'pages' => [['label' => 1, 'active' => true, 'url' => '#'], ['label' => 2, 'active' => false, 'url' => '#'],
            ['label' => 3, 'active' => false, 'url' => '#']], 'prev' => null, 'next' => '#'],
];

echo $OUTPUT->header();
\local_chronifycompliance\local\page::$ask = false;
echo \local_chronifycompliance\local\page::open('reports', true, null);
echo $OUTPUT->render_from_template('local_chronifycompliance/report_designed', $context);
echo \local_chronifycompliance\local\page::close();
echo $OUTPUT->footer();
