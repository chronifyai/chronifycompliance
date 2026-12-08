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

namespace local_chronifycompliance\framework;

/**
 * Reviews of a framework mapping recorded on this site. Kanonik prepares each mapping from the official text; someone
 * at the organization checks how a revision applies to their site and records it here, so an auditor sees both.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review_store {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_fwreview';
    /** @var string State: nobody recorded a review yet. */
    public const NONE = 'none';
    /** @var string State: the current revision was reviewed. */
    public const DONE = 'done';
    /** @var string State: an older revision was reviewed and the mapping changed since. */
    public const UPDATED = 'updated';

    /**
     * Record a review of the current revision and log it.
     *
     * @param framework $framework
     * @param int $userid Account recording it.
     * @param string $name Reviewer as entered.
     * @param string $role Optional role.
     * @param string $note Optional note.
     * @param int|null $now
     * @return \stdClass The stored review.
     */
    public static function record(
        framework $framework,
        int $userid,
        string $name,
        string $role = '',
        string $note = '',
        ?int $now = null
    ): \stdClass {
        global $DB;
        $name = trim($name);
        if ($name === '') {
            throw new \invalid_parameter_exception('A reviewer name is required.');
        }
        $review = (object) [
            'framework' => $framework->id,
            'revision' => $framework->revision,
            'userid' => $userid,
            'name' => \core_text::substr($name, 0, 255),
            'role' => trim($role) === '' ? null : \core_text::substr(trim($role), 0, 255),
            'note' => trim($note) === '' ? null : trim($note),
            'timecreated' => $now ?? time(),
        ];
        $review->id = $DB->insert_record(self::TABLE, $review);
        \local_chronifycompliance\event\framework_reviewed::create([
            'context' => \context_system::instance(),
            'objectid' => $review->id,
            'other' => ['framework' => $framework->id, 'revision' => $framework->revision],
        ])->trigger();
        return $review;
    }

    /**
     * The latest review of a framework on this site.
     *
     * @param string $frameworkid
     * @return \stdClass|null
     */
    public static function latest(string $frameworkid): ?\stdClass {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['framework' => $frameworkid], 'timecreated DESC, id DESC', '*', 0, 1);
        return $records ? reset($records) : null;
    }

    /**
     * Review state of a framework: none, done for the current revision, or updated since the last review.
     *
     * @param framework $framework
     * @return array state, review (or null) and changed (control ids changed since the reviewed revision).
     */
    public static function state(framework $framework): array {
        $review = self::latest($framework->id);
        if (!$review) {
            return ['state' => self::NONE, 'review' => null, 'changed' => []];
        }
        if ((int) $review->revision >= (int) $framework->revision) {
            return ['state' => self::DONE, 'review' => $review, 'changed' => []];
        }
        return ['state' => self::UPDATED, 'review' => $review, 'changed' => $framework->changed_since((string) $review->revision)];
    }
}
