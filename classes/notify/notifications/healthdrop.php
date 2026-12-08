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

use local_chronifycompliance\notify\item;
use local_chronifycompliance\score\health_score;

/**
 * Health score dropped: after the nightly scan, when the site's health score is a set number of points below a week
 * ago. At most once a week.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class healthdrop extends admin_base {
    /** @var int Points down from a week ago. */
    public const POINTS = 5;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'healthdrop';
    }

    /**
     * Daily, after the nightly scan.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Defaults: 7:00, after the scan at 3:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 7] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'score', 'before', 'link'];
    }

    /**
     * The drop, keyed by week so it is told at most once a week.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $score = health_score::site()->overall;
        $before = health_score::last_week($now);
        if ($score === null || $before === null || $before - $score < self::POINTS) {
            return [];
        }
        return [new item('w' . date('oW', $now), self::admins(), ['score' => $score, 'before' => $before,
            'drop' => $before - $score], new \moodle_url('/local/chronifycompliance/index.php'))];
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
            ['score' => 68, 'before' => 76, 'drop' => 8],
            new \moodle_url('/local/chronifycompliance/index.php')
        );
    }

    /**
     * The health score.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $score = health_score::site()->overall;
        return $score === null ? null : ['value' => $score, 'display' => (string) $score];
    }
}
