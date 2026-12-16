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

namespace local_chronifycompliance\review;

use local_chronifycompliance\local\features;

/**
 * The free review offer: when the Overview card and the short lines show, and what each administrator chose about them.
 * Only site administrators see it, and only while the feature Free review offer is on.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class offer {
    /** @var string The request form, on the ChronifyAI site. */
    public const URL = 'https://www.chronifyai.com/freereview';
    /** @var string User preference: what this administrator chose about the card (JSON: hideuntil, never). */
    public const PREFERENCE = 'local_chronifycompliance_offer';
    /** @var string User preference: the parts and course names chosen for the review file, and when it was made. */
    public const FILEPREFERENCE = 'local_chronifycompliance_reviewfile';
    /** @var int Not now hides the card this long. */
    public const NOT_NOW = 30 * DAYSECS;
    /** @var int Downloading the review file hides the card this long. */
    public const AFTER_DOWNLOAD = 90 * DAYSECS;

    /**
     * Whether the offer shows at all for the current person: the feature is on and they are a site administrator.
     *
     * @return bool
     */
    public static function on(): bool {
        return features::on('offer') && is_siteadmin();
    }

    /**
     * This administrator's choices about the card.
     *
     * @return array hideuntil, never
     */
    public static function choices(): array {
        $raw = json_decode((string) get_user_preferences(self::PREFERENCE, ''), true);
        return ['hideuntil' => (int) ($raw['hideuntil'] ?? 0), 'never' => !empty($raw['never'])];
    }

    /**
     * Whether the Overview card shows: the offer is on, there is a score to talk about, and it was not put away.
     *
     * @param int|null $score The overall score, null before the first scan.
     * @param int|null $now
     * @return bool
     */
    public static function card(?int $score, ?int $now = null): bool {
        if (!self::on() || $score === null) {
            return false;
        }
        $choices = self::choices();
        return !$choices['never'] && $choices['hideuntil'] <= ($now ?? time());
    }

    /**
     * Put the card away: not now (30 days), never, or after the review file was downloaded (90 days).
     *
     * @param string $how notnow, never or downloaded
     * @param int|null $now
     */
    public static function put_away(string $how, ?int $now = null): void {
        $choices = self::choices();
        $now = $now ?? time();
        if ($how === 'never') {
            $choices['never'] = true;
        } else {
            $for = $how === 'downloaded' ? self::AFTER_DOWNLOAD : self::NOT_NOW;
            $choices['hideuntil'] = max($choices['hideuntil'], $now + $for);
        }
        set_user_preference(self::PREFERENCE, json_encode($choices));
    }

    /**
     * The review file this administrator chose last: parts, course names and when it was made.
     *
     * @return array parts, coursenames, made (0 before the first), size
     */
    public static function file_choice(): array {
        $raw = json_decode((string) get_user_preferences(self::FILEPREFERENCE, ''), true) ?: [];
        $parts = array_values(array_intersect(review_file::PARTS, (array) ($raw['parts'] ?? review_file::default_parts())));
        return ['parts' => $parts, 'coursenames' => !empty($raw['coursenames']), 'made' => (int) ($raw['made'] ?? 0),
            'size' => (int) ($raw['size'] ?? 0)];
    }

    /**
     * Keep the choice and when the file was made.
     *
     * @param string[] $parts
     * @param bool $coursenames
     * @param int $made
     * @param int $size Bytes.
     */
    public static function keep_file_choice(array $parts, bool $coursenames, int $made, int $size): void {
        set_user_preference(self::FILEPREFERENCE, json_encode(['parts' => array_values(array_intersect(
            review_file::PARTS,
            $parts
        )), 'coursenames' => $coursenames, 'made' => $made, 'size' => $size]));
    }

    /**
     * Address of the review page in the plugin.
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function page(array $params = []): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/review.php', $params);
    }

    /**
     * One short line where the question comes up, or null when the offer is off.
     *
     * @param string $where criticals, upgrade or frameworks
     * @return array|null text, link, url
     */
    public static function line(string $where): ?array {
        if (!self::on()) {
            return null;
        }
        $c = 'local_chronifycompliance';
        return ['text' => get_string('offer:line:' . $where, $c), 'link' => get_string('offer:line:' . $where . ':link', $c),
            'url' => self::page()->out(false)];
    }
}
