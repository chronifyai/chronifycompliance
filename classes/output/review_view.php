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

use local_chronifycompliance\review\offer;
use local_chronifycompliance\review\review_file;
use renderer_base;

/**
 * Your free compliance review: make the review file, then send it with the request form on chronifyai.com. Built from
 * the OfferPage board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_view implements \core\output\named_templatable, \renderable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param array|null $counts Part => how much it holds, worked out by counts(); null to work it out here.
     */
    public function __construct(
        /** @var array|null Part => how much it holds. */
        private ?array $counts = null
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/review';
    }

    /**
     * How much each part holds, from a file made with every part (numbers only).
     *
     * @param array $file From review_file::build().
     * @return array Part => count.
     */
    public static function counts(array $file): array {
        $site = $file['site'] ?? [];
        $upgrade = $file['upgrade']['targets'][0] ?? null;
        return [
            'site' => count($site),
            'score' => count($file['score']['history'] ?? []),
            'redflags' => count($file['redflags'] ?? []),
            'problems' => array_sum(array_intersect_key(
                $file['problems']['counts'] ?? [],
                array_flip(['critical', 'warning', 'info'])
            )),
            'upgrade' => $upgrade['target'] ?? '',
            'plugins' => (int) ($site['addonplugins'] ?? count($file['plugins'] ?? [])),
            'frameworks' => count($file['frameworks'] ?? []),
            'courses' => (int) ($file['courses']['total'] ?? 0),
            'settings' => count($file['settings']['features'] ?? []),
            'plan' => (int) (($file['plan']['open'] ?? 0) + ($file['plan']['done'] ?? 0)),
        ];
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $choice = offer::file_choice();
        $counts = $this->counts ?? self::counts((new review_file(review_file::PARTS))->build());
        $parts = [];
        foreach (review_file::PARTS as $part) {
            $count = $counts[$part] ?? '';
            $parts[] = [
                'key' => $part,
                'name' => get_string('review:part:' . $part, self::C),
                'desc' => get_string('review:part:' . $part . ':desc', self::C),
                'count' => $part === 'upgrade' ? ($count !== '' ? get_string('review:count:upgrade', self::C, $count) : '')
                    : get_string('review:count:' . $part, self::C, $count),
                'checked' => in_array($part, $choice['parts'], true),
            ];
        }
        $made = $choice['made'] ? [
            'name' => review_file::filename($choice['made']),
            'note' => get_string('review:ready:note', self::C, (object) ['size' => display_size($choice['size']),
                'time' => userdate($choice['made'], get_string('strftimedatetimeshort', 'langconfig'))]),
            'downloadurl' => offer::page(['action' => 'download', 'sesskey' => sesskey()])->out(false),
            'viewurl' => offer::page(['action' => 'view'])->out(false),
        ] : null;
        return [
            'kicker' => get_string('review:kicker', self::C),
            'heading' => get_string('review:title', self::C),
            'note' => get_string('review:note', self::C),
            'formurl' => offer::page()->out(false),
            'sesskey' => sesskey(),
            'parts' => $parts,
            'coursenames' => $choice['coursenames'],
            'made' => $made,
            'requesturl' => offer::URL,
        ];
    }
}
