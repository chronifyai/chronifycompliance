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

namespace local_chronifycompliance\ask;

/**
 * A person's recent questions, kept in their own user preference for the Overview's Your recent.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recent {
    /** @var string User preference. */
    public const PREFERENCE = 'local_chronifycompliance_askrecent';
    /** @var int Questions kept. */
    public const KEEP = 5;

    /**
     * Note a question asked.
     *
     * @param string $typed
     * @param string $id
     */
    public static function add(string $typed, string $id): void {
        if (!isset(pool::questions()[$id])) {
            return;
        }
        $list = array_values(array_filter(self::get(), fn($r) => $r['q'] !== $typed));
        array_unshift($list, ['q' => \core_text::substr($typed, 0, 200), 'id' => $id]);
        set_user_preference(self::PREFERENCE, json_encode(array_slice($list, 0, self::KEEP)));
    }

    /**
     * The person's recent questions, newest first.
     *
     * @return array[] Each: q (what was typed), id (the question).
     */
    public static function get(): array {
        $list = json_decode((string) get_user_preferences(self::PREFERENCE, ''), true);
        return is_array($list) ? array_values(array_filter($list, fn($r) => isset($r['q'], $r['id']))) : [];
    }
}
