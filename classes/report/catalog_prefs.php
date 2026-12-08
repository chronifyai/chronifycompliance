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

namespace local_chronifycompliance\report;

/**
 * Each administrator's reports catalog: pinned reports, recently opened reports, how often each report is opened and
 * the chosen sort, kept in one user preference.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalog_prefs {
    /** @var string User preference (JSON). */
    public const PREFERENCE = 'local_chronifycompliance_reports';
    /** @var string[] Pinned before the administrator pins anything. */
    public const DEFAULT_PINS = ['courseprogress', 'useraccess'];
    /** @var int Recently opened reports kept. */
    public const RECENT = 3;
    /** @var string Sort: reports that changed since last week first. */
    public const SORT_LOOK = 'look';
    /** @var string Sort: most opened first. */
    public const SORT_USED = 'used';
    /** @var string Sort: by name. */
    public const SORT_AZ = 'az';
    /** @var string[] Every sort, the default first. */
    public const SORTS = [self::SORT_LOOK, self::SORT_USED, self::SORT_AZ];

    /**
     * The administrator's catalog settings.
     *
     * @param int|null $userid Defaults to the current user.
     * @return array ['pins' => report ids, 'recent' => [['report', 'template', 'time']], 'used' => id => count,
     *     'sort' => one of SORTS]
     */
    public static function get(?int $userid = null): array {
        $value = get_user_preferences(self::PREFERENCE, null, $userid);
        $data = $value ? json_decode($value, true) : null;
        $data = is_array($data) ? $data : [];
        $known = array_keys(report_registry::get_reports());
        $sort = (string) ($data['sort'] ?? '');
        return [
            'pins' => array_values(array_intersect((array) ($data['pins'] ?? self::DEFAULT_PINS), $known)),
            'recent' => array_values(array_filter((array) ($data['recent'] ?? []), fn($r) => is_array($r)
                && in_array($r['report'] ?? '', $known, true))),
            'used' => array_map('intval', array_intersect_key((array) ($data['used'] ?? []), array_flip($known))),
            'sort' => in_array($sort, self::SORTS, true) ? $sort : self::SORT_LOOK,
        ];
    }

    /**
     * Pin a report, or unpin it when it is pinned.
     *
     * @param string $reportid
     * @param int|null $userid
     * @return bool Whether the report is pinned now.
     */
    public static function toggle_pin(string $reportid, ?int $userid = null): bool {
        $data = self::get($userid);
        $pinned = in_array($reportid, $data['pins'], true);
        $data['pins'] = $pinned ? array_values(array_diff($data['pins'], [$reportid]))
            : array_merge($data['pins'], [$reportid]);
        self::save($data, $userid);
        return !$pinned;
    }

    /**
     * Remember that the administrator opened a report, with the template they opened it with.
     *
     * @param string $reportid
     * @param int $templateid 0 without a template.
     * @param int|null $userid
     * @param int|null $now
     */
    public static function record_open(string $reportid, int $templateid = 0, ?int $userid = null, ?int $now = null): void {
        $data = self::get($userid);
        $recent = array_filter($data['recent'], fn($r) => !($r['report'] === $reportid
            && (int) ($r['template'] ?? 0) === $templateid));
        array_unshift($recent, ['report' => $reportid, 'template' => $templateid, 'time' => $now ?? time()]);
        $data['recent'] = array_slice(array_values($recent), 0, self::RECENT);
        $data['used'][$reportid] = ($data['used'][$reportid] ?? 0) + 1;
        self::save($data, $userid);
    }

    /**
     * Keep the chosen sort.
     *
     * @param string $sort
     * @param int|null $userid
     */
    public static function set_sort(string $sort, ?int $userid = null): void {
        if (!in_array($sort, self::SORTS, true)) {
            return;
        }
        $data = self::get($userid);
        $data['sort'] = $sort;
        self::save($data, $userid);
    }

    /**
     * Save the settings.
     *
     * @param array $data
     * @param int|null $userid
     */
    private static function save(array $data, ?int $userid): void {
        set_user_preference(self::PREFERENCE, json_encode($data), $userid);
    }
}
