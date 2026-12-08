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

namespace local_chronifycompliance\notify;

/**
 * One problem a notification tells about, and who gets told.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class item {
    /**
     * Constructor.
     *
     * @param string $key Identifies the problem, such as "course:5"; at most 200 characters.
     * @param int[] $userids Who gets told.
     * @param array $a Values for the words, such as course and due.
     * @param \moodle_url $url Where the message links to.
     * @param int $level Rises when it gets worse; a person is told again when it rises.
     * @param int $courseid The course, 0 for none.
     */
    public function __construct(
        /** @var string Identifies the problem. */
        public string $key,
        /** @var int[] Who gets told. */
        public array $userids,
        /** @var array Values for the words. */
        public array $a,
        /** @var \moodle_url Where the message links to. */
        public \moodle_url $url,
        /** @var int Rises when it gets worse. */
        public int $level = 1,
        /** @var int The course, 0 for none. */
        public int $courseid = 0
    ) {
        $this->key = \core_text::substr($key, 0, 200);
        $this->userids = array_values(array_unique(array_map('intval', $userids)));
    }
}
