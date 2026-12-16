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
 * What an administrator set on Connect AI, with the defaults of a new site: AI off, names sent.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var array Setting => default. */
    public const DEFAULTS = [
        'aienabled' => 0,
        'aiprovider' => connection::ANTHROPIC,
        'aiapikey' => '',
        'aimodel' => '',
        context::SENDNAMES => 1,
        'aiperday' => 40,
        'aimonthtokens' => 5000000,
        'aikeepdays' => 30,
        'aipreparedreads' => 1,
        'aiqueries' => 1,
        'aibriefing' => 0,
    ];
    /** @var array Whole number settings => [min, max]. */
    public const RANGES = [
        'aiperday' => [1, 1000],
        'aimonthtokens' => [10000, 1000000000],
        'aikeepdays' => [1, 365],
    ];

    /**
     * A setting.
     *
     * @param string $name One of DEFAULTS.
     * @return mixed
     */
    public static function get(string $name): mixed {
        if (!array_key_exists($name, self::DEFAULTS)) {
            throw new \coding_exception('Unknown AI setting ' . $name);
        }
        $value = get_config(self::C, $name);
        if ($value === false || $value === null) {
            return self::DEFAULTS[$name];
        }
        return is_int(self::DEFAULTS[$name]) ? (int) $value : (string) $value;
    }

    /**
     * Set settings, keeping whole numbers in range and the key when none was given.
     *
     * @param array $values Name => value.
     */
    public static function set(array $values): void {
        foreach ($values as $name => $value) {
            if (!array_key_exists($name, self::DEFAULTS)) {
                continue;
            }
            if ($name === 'aiapikey' && trim((string) $value) === '') {
                // An empty key box keeps the stored key: it is never shown again.
                continue;
            }
            if (is_int(self::DEFAULTS[$name])) {
                $value = (int) $value;
                if (isset(self::RANGES[$name])) {
                    $value = max(self::RANGES[$name][0], min(self::RANGES[$name][1], $value));
                }
            } else {
                $value = trim((string) $value);
            }
            set_config($name, $value, self::C);
        }
    }

    /**
     * Whether AI is on: turned on and a connection is set up.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) self::get('aienabled') && connection::for_site() !== null;
    }

    /**
     * Whether the person may ask Chronify: AI on, the capability on the site or in a course, and something in their
     * scope.
     *
     * @param int|null $userid
     * @return bool
     */
    public static function can_ask(?int $userid = null): bool {
        global $USER;
        $userid ??= (int) $USER->id;
        if (!self::enabled() || !\local_chronifycompliance\local\scope::for_user($userid)->any()) {
            return false;
        }
        $cap = 'local/chronifycompliance:useai';
        // Given on the site, or in a course: a teacher's role is usually given in their courses.
        return has_capability($cap, \context_system::instance(), $userid)
            || (bool) get_user_capability_course($cap, $userid, false, '', 'id', 1);
    }
}
