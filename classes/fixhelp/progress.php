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
 * Which steps of a guided fix an administrator ticked, kept in a user preference so they can stop and come back.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /** @var string User preference: JSON of finding id => ticked step ids. */
    public const PREFERENCE = 'local_chronifycompliance_fixhelp';
    /** @var int Guides kept per administrator; the oldest go first. */
    public const KEEP = 30;

    /**
     * Ticked steps of one finding.
     *
     * @param int $findingid
     * @param int|null $userid Defaults to the current user.
     * @return string[]
     */
    public static function get(int $findingid, ?int $userid = null): array {
        return self::all($userid)[$findingid] ?? [];
    }

    /**
     * Save the ticked steps of one finding.
     *
     * @param int $findingid
     * @param string[] $steps
     * @param int|null $userid Defaults to the current user.
     */
    public static function set(int $findingid, array $steps, ?int $userid = null): void {
        $all = self::all($userid);
        unset($all[$findingid]);
        $steps = array_values(array_unique(array_filter(array_map('strval', $steps))));
        if ($steps) {
            $all[$findingid] = $steps;
        }
        $all = array_slice($all, -self::KEEP, null, true);
        set_user_preference(self::PREFERENCE, $all ? json_encode($all) : null, $userid);
    }

    /**
     * Ticked steps of every finding.
     *
     * @param int|null $userid Defaults to the current user.
     * @return array Finding id => step ids.
     */
    public static function all(?int $userid = null): array {
        $value = get_user_preferences(self::PREFERENCE, null, $userid);
        $all = $value ? json_decode($value, true) : [];
        return is_array($all) ? $all : [];
    }
}
