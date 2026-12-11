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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\reads\reads;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;

/**
 * Tool: ask to read Moodle's own records with a prepared read, when the plugin's data cannot answer. The chat pauses on a
 * card and reads only after the person allows it once; called any other way it reads nothing.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prepared_read extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'prepared_read';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        $lines = array_map(fn($r) => $r->description(), reads::all());
        return 'Read Moodle\'s own records when no other tool has what the question needs. The person must allow each ' .
            'read, so use it only when the plugin\'s data cannot answer, one read at a time, as narrow as the question ' .
            'allows. Reads: ' . implode(' ', $lines) . ' Dates as YYYY-MM-DD.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COURSES;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return [
            'read' => [self::TEXT, 'Which prepared read.', true, 'enum' => array_keys(reads::all())],
            'course' => [self::INT, 'Course id, from find_course.', true, 'min' => 1],
            'person' => [self::INT, 'Only this person, from find_person.', false, 'min' => 1],
            'from' => [self::TEXT, 'First day, YYYY-MM-DD.', false],
            'to' => [self::TEXT, 'Last day, YYYY-MM-DD.', false],
        ];
    }

    /**
     * Never reads by itself.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        return result::error('This read needs the person\'s permission, which only the chat can ask for.');
    }
}
