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

use local_chronifycompliance\local\features;
use renderer_base;

/**
 * Features, under Data processing: the sections in the menu and what is inside them. Built from the Features and
 * FeaturesConfirm boards.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class features_view implements \core\output\named_templatable, \renderable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param bool[]|null $confirm Posted switches waiting for the confirmation of sections turned off, or null.
     */
    public function __construct(
        /** @var bool[]|null Posted switches waiting for confirmation. */
        private ?array $confirm = null
    ) {
    }

    /**
     * Address of the page.
     *
     * @return \moodle_url
     */
    public static function url(): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/features.php');
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/features';
    }

    /**
     * The switches a form posted: every section and feature, on when its box was ticked.
     *
     * @param string[] $ticked Keys of the ticked boxes.
     * @return bool[] Key => on.
     */
    public static function posted(array $ticked): array {
        $out = [];
        foreach (array_merge(features::SECTIONS, ...array_values(features::FEATURES)) as $key) {
            $out[$key] = in_array($key, $ticked, true);
        }
        return $out;
    }

    /**
     * Sections a change would turn off, in menu order.
     *
     * @param bool[] $changes Key => on.
     * @return string[]
     */
    public static function sections_turned_off(array $changes): array {
        return array_values(array_filter(
            features::SECTIONS,
            fn($s) => features::switched_on($s) && array_key_exists($s, $changes) && !$changes[$s]
        ));
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $data = [
            'kicker' => get_string('features:kicker', self::C),
            'heading' => get_string('features:title', self::C),
            'note' => get_string('features:note', self::C),
            'formurl' => self::url()->out(false),
            'sesskey' => sesskey(),
            'confirm' => $this->confirm !== null ? $this->confirm_data() : null,
        ];
        if ($this->confirm !== null) {
            return $data;
        }
        $sections = [];
        $groups = [];
        $n = 2;
        foreach (features::SECTIONS as $section) {
            $on = features::switched_on($section);
            $items = features::FEATURES[$section];
            $sections[] = [
                'key' => $section,
                'name' => features::name($section),
                'desc' => get_string('feature:' . $section . ':desc', self::C),
                'on' => $on,
                'state' => get_string($on ? 'features:inmenu' : 'features:notinmenu', self::C),
                'count' => get_string('features:inside', self::C, count($items)),
            ];
            $groups[] = $this->group($section, $n++, $on);
        }
        $data['sections'] = $sections;
        $data['sectionscount'] = get_string('features:ofon', self::C, (object) ['on' => count(features::sections_on()),
            'total' => count(features::SECTIONS)]);
        $data['groups'] = $groups;
        $data['everywhere'] = $this->group(features::EVERYWHERE, $n, true);
        [$data['menu'], $data['opens'], $data['score']] = $this->summary();
        return $data;
    }

    /**
     * One group of switches: a section's features, or those on every page.
     *
     * @param string $group
     * @param int $number Its number on the page.
     * @param bool $on Whether its section is on.
     * @return array
     */
    private function group(string $group, int $number, bool $on): array {
        $items = [];
        $names = [];
        $count = 0;
        foreach (features::FEATURES[$group] as $feature) {
            $itemon = features::switched_on($feature);
            $count += $itemon ? 1 : 0;
            $names[] = features::name($feature);
            $items[] = [
                'key' => $feature,
                'name' => features::name($feature),
                'desc' => get_string('feature:' . $feature . ':desc', self::C),
                'on' => $itemon,
            ];
        }
        $section = $group !== features::EVERYWHERE;
        return [
            'key' => $group,
            'number' => $number,
            'title' => $section ? get_string('features:insidesection', self::C, features::name($group))
                : get_string('features:everywhere', self::C),
            'on' => $on,
            'issection' => $section,
            'count' => get_string('features:ofon', self::C, (object) ['on' => $count, 'total' => count($items)]),
            'offstate' => get_string('features:sectionoff', self::C),
            'offnote' => $section ? get_string('features:offnote', self::C, (object) [
                'names' => implode(', ', $names), 'section' => features::name($group)]) : '',
            'items' => $items,
        ];
    }

    /**
     * The three lines under the sections: the menu now, where the plugin opens, the health score.
     *
     * @return string[]
     */
    private function summary(): array {
        $on = features::sections_on();
        $names = array_map(fn($s) => features::name($s), $on);
        $menu = $names ? get_string('features:menu', self::C, implode(', ', $names))
            : get_string('features:menu:none', self::C);
        if (features::overview_on()) {
            $opens = get_string('features:opens:overview', self::C);
        } else if ($on) {
            $opens = get_string('features:opens:one', self::C, features::name($on[0]));
        } else {
            $opens = get_string('features:opens:help', self::C);
        }
        $counts = array_intersect($on, [features::COMPLETION, features::SECURITY]);
        $score = get_string($counts ? 'features:score:on' : 'features:score:hidden', self::C);
        return [$menu, $opens, $score];
    }

    /**
     * The confirmation of sections turned off: what stops for each, and the posted switches to send again.
     *
     * @return array
     */
    private function confirm_data(): array {
        $off = self::sections_turned_off($this->confirm);
        $names = array_map(fn($s) => features::name($s), $off);
        $last = array_pop($names);
        $list = $names ? get_string('features:confirm:and', self::C, (object) ['first' => implode(', ', $names),
            'last' => $last]) : $last;
        $blocks = [];
        foreach ($off as $section) {
            $rows = [];
            foreach (['menu', 'pages', 'night', 'score'] as $part) {
                $rows[] = ['label' => get_string('features:confirm:' . $part, self::C),
                    'text' => get_string('feature:' . $section . ':off:' . $part, self::C)];
            }
            $blocks[] = ['name' => features::name($section), 'rows' => $rows, 'named' => count($off) > 1];
        }
        $hidden = [];
        foreach ($this->confirm as $key => $on) {
            if ($on) {
                $hidden[] = ['name' => 'on[]', 'value' => $key];
            }
        }
        return [
            'title' => get_string('features:confirm:title', self::C, $list),
            'intro' => get_string('features:confirm:intro', self::C),
            'blocks' => $blocks,
            'keep' => get_string('features:confirm:keep', self::C),
            'button' => get_string('features:confirm:button', self::C, $list),
            'hidden' => $hidden,
            'cancelurl' => self::url()->out(false),
        ];
    }
}
