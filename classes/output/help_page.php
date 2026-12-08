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

use local_chronifycompliance\help\help_content;
use renderer_base;

/**
 * The Help page: contents, sections with screenshots and numbered markers, tips, the check catalogue and the
 * trademark line.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class help_page implements \core\output\named_templatable, \renderable {
    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/help_page';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $sections = help_content::get_sections();
        $titles = [];
        foreach ($sections as $section) {
            $titles[$section['id']] = $section['title'];
            foreach ($section['subs'] as [$id, $title]) {
                $titles[$id] = $title;
            }
        }
        $out = [];
        foreach ($sections as $section) {
            $out[] = [
                'id' => $section['id'],
                'number' => (int) $section['number'],
                'title' => $section['title'],
                'subs' => array_map(fn($s) => ['id' => $s[0], 'title' => $s[1]], $section['subs']),
                'hassubs' => (bool) $section['subs'],
                'blocks' => array_values(array_filter(array_map(
                    fn($b) => self::block($b, $output, $titles),
                    $section['blocks']
                ))),
            ];
        }
        $release = \core_plugin_manager::instance()->get_plugin_info('local_chronifycompliance')->release ?? '';
        return [
            'sections' => $out,
            'version' => $release,
            'pdfurl' => (new \moodle_url('/local/chronifycompliance/help.php', ['format' => 'pdf']))->out(false),
        ];
    }

    /**
     * One block for the template.
     *
     * @param array $block From the content file.
     * @param renderer_base $output
     * @param string[] $titles Section and sub-section titles by anchor, for related links.
     * @return array|null
     */
    public static function block(array $block, renderer_base $output, array $titles): ?array {
        if (isset($block['p'])) {
            return ['isp' => true, 'text' => $block['p']];
        }
        if (isset($block['h3'])) {
            return ['ish3' => true, 'text' => $block['h3'], 'id' => $block['id'] ?? null];
        }
        if (isset($block['tip'])) {
            return ['istip' => true, 'title' => $block['tip'][0], 'text' => $block['tip'][1]];
        }
        if (isset($block['dl'])) {
            return ['isdl' => true, 'rows' => array_map(fn($r) => ['term' => $r[0], 'text' => $r[1]], $block['dl'])];
        }
        if (isset($block['ul'])) {
            return ['isul' => true, 'items' => array_map(fn($t) => ['text' => $t], $block['ul'])];
        }
        if (isset($block['related'])) {
            return ['isrelated' => true, 'links' => array_map(
                fn($r) => ['anchor' => $r[0], 'title' => $r[1] ?? ($titles[$r[0]] ?? $r[0])],
                $block['related']
            )];
        }
        if (!empty($block['checks'])) {
            $checks = help_content::get_checks();
            return ['ischecks' => true, 'checks' => $checks, 'packs' => help_content::get_pack_counts($checks)];
        }
        if (isset($block['figure'])) {
            $image = help_content::image($block['figure']);
            if (!$image) {
                return null;
            }
            $marks = [];
            foreach ($block['marks'] ?? [] as $i => [$x, $y]) {
                $marks[] = ['number' => $i + 1, 'left' => round(100 * $x / $image['width'], 2),
                    'top' => round(100 * $y / $image['height'], 2)];
            }
            $legend = [];
            foreach ($block['legend'] ?? [] as $i => [$term, $text]) {
                $legend[] = ['number' => $i + 1, 'term' => $term, 'text' => $text];
            }
            return [
                'isfigure' => true,
                'src' => $output->image_url('help/' . $block['figure'], 'local_chronifycompliance')->out(false),
                'width' => $image['width'],
                'height' => $image['height'],
                'caption' => $block['caption'] ?? '',
                'marks' => $marks,
                'legend' => $legend,
            ];
        }
        return null;
    }
}
