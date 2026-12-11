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

namespace local_chronifycompliance\ai\reads;

/**
 * The list of prepared reads Chronify may ask for.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reads {
    /** @var string[] Read classes, in the order the model reads about them. */
    public const READS = [quizattempts::class, gradebook::class, submissions::class, courselog::class, enrolmethods::class];

    /**
     * Every prepared read.
     *
     * @return read[] Id => read.
     */
    public static function all(): array {
        $out = [];
        foreach (self::READS as $class) {
            $read = new $class();
            $out[$read->id()] = $read;
        }
        return $out;
    }

    /**
     * One read.
     *
     * @param string $id
     * @return read|null
     */
    public static function get(string $id): ?read {
        return self::all()[$id] ?? null;
    }
}
