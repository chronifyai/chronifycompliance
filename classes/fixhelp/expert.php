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

use local_chronifycompliance\check\finding;

/**
 * Ask an expert: who the request goes to, the email the administrator sends from their own mail app, and the
 * record that they sent it. The plugin itself sends nothing.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expert {
    /** @var string Where requests go. */
    public const ADDRESS = 'hello@chronifyai.com';
    /** @var string Name shown to administrators. */
    public const NAME = 'ChronifyAI Experts';
    /** @var int Reply time promised, in hours. */
    public const REPLY_HOURS = 24;
    /** @var string Table of sent requests. */
    public const TABLE = 'local_chronifycompliance_expert';

    /**
     * Record that the administrator sent a request about these findings.
     *
     * @param finding[] $findings
     * @param int $userid
     * @param int|null $now
     */
    public static function record(array $findings, int $userid, ?int $now = null): void {
        global $DB;
        $now = $now ?? time();
        foreach ($findings as $finding) {
            $DB->insert_record(self::TABLE, (object) [
                'courseid' => $finding->courseid,
                'findingid' => $finding->id,
                'checkid' => $finding->checkid,
                'userid' => $userid,
                'usermodified' => $userid,
                'timecreated' => $now,
            ]);
        }
    }

    /**
     * When an expert was last asked about each finding.
     *
     * @param int[] $findingids
     * @return int[] Finding id => time.
     */
    public static function get_asked(array $findingids): array {
        global $DB;
        if (!$findingids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($findingids, SQL_PARAMS_NAMED);
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT findingid, MAX(timecreated) FROM {" . self::TABLE . "} WHERE findingid {$insql} GROUP BY findingid",
            $params
        ));
    }

    /**
     * Badge text when an expert was asked about an open finding: Expert asked and the date.
     * Loads the requests of the whole course once per request.
     *
     * @param int $findingid
     * @param int $courseid
     * @return string|null
     */
    public static function get_asked_label(int $findingid, int $courseid): ?string {
        global $DB;
        static $cache = [];
        if (!isset($cache[$courseid])) {
            $cache[$courseid] = array_map('intval', $DB->get_records_sql_menu(
                "SELECT findingid, MAX(timecreated) FROM {" . self::TABLE . "} WHERE courseid = :courseid GROUP BY findingid",
                ['courseid' => $courseid]
            ));
        }
        if (empty($cache[$courseid][$findingid])) {
            return null;
        }
        return get_string(
            'fixhelp:asked',
            'local_chronifycompliance',
            userdate($cache[$courseid][$findingid], get_string('strftimedateshort', 'langconfig'))
        );
    }

    /**
     * The email line for one finding: the problem, where it is and how far the guided fix got.
     *
     * @param finding $finding
     * @param string $where Course, or course and activity.
     * @return array Keys: id, message, where, steps (text, empty when no steps were ticked).
     */
    public static function line(finding $finding, string $where): array {
        $guide = guide_builder::build($finding);
        $done = progress::get((int) $finding->id);
        $steps = '';
        if ($done) {
            $titles = [];
            foreach ($guide->get_steps() as $step) {
                if (in_array($step->id, $done, true)) {
                    $titles[] = $step->title;
                }
            }
            $steps = get_string('fixhelp:email:steps', 'local_chronifycompliance', [
                'done' => count($titles), 'total' => count($guide->get_steps()), 'list' => implode(', ', $titles)]);
        }
        return ['id' => (int) $finding->id, 'message' => $finding->get_message(), 'where' => $where, 'steps' => $steps];
    }

    /**
     * Site line of the email: address and Moodle version.
     *
     * @return string
     */
    public static function site_line(): string {
        global $CFG;
        return get_string('fixhelp:email:site', 'local_chronifycompliance', [
            'url' => $CFG->wwwroot, 'release' => preg_replace('/\s*\(.*\)$/', '', (string) $CFG->release)]);
    }

    /**
     * Delete requests about findings that no longer exist, and requests older than a year.
     *
     * @param int|null $now
     * @return int Rows deleted.
     */
    public static function cleanup(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $where = 'timecreated < :before OR NOT EXISTS (SELECT 1 FROM {local_chronifycompliance_finding} f
                  WHERE f.id = {' . self::TABLE . '}.findingid)';
        $params = ['before' => $now - 365 * DAYSECS];
        $count = $DB->count_records_select(self::TABLE, $where, $params);
        $DB->delete_records_select(self::TABLE, $where, $params);
        return $count;
    }
}
