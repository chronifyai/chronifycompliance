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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;

/**
 * Ask an expert: which team the request goes to (ChronifyAI Experts for every check, Kanonik Experts for framework
 * controls that are not met and for other frameworks), the email the administrator sends from their own mail app, and the
 * record that they sent it. The plugin itself sends nothing.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expert {
    /** @var string Completion, SCORM and content problems. */
    public const TEAM_CHRONIFY = 'chronify';
    /** @var string Security problems, site problems and framework gaps. */
    public const TEAM_KANONIK = 'kanonik';
    /** @var array[] Each team: name shown to administrators and where requests go. */
    public const TEAMS = [
        self::TEAM_CHRONIFY => ['name' => 'ChronifyAI Experts', 'address' => 'hello@chronifyai.com'],
        self::TEAM_KANONIK => ['name' => 'Kanonik Experts', 'address' => 'hello@kanonik.ai'],
    ];
    /** @var string[] Packs Kanonik Experts help with: none since Stage T. Every check goes to ChronifyAI Experts; Kanonik
     *  Experts help with framework controls that are not met and with other frameworks. */
    public const KANONIK_PACKS = [];
    /** @var string Where completion requests go. */
    public const ADDRESS = 'hello@chronifyai.com';
    /** @var string Name of the completion team. */
    public const NAME = 'ChronifyAI Experts';
    /** @var int Reply time promised, in hours. */
    public const REPLY_HOURS = 24;
    /** @var string Table of sent requests. */
    public const TABLE = 'local_chronifycompliance_expert';

    /**
     * The team that helps with a check: the check's pack decides, not the page that shows it.
     *
     * @param string $checkid
     * @return string One of the TEAM_* constants.
     */
    public static function team_for_check(string $checkid): string {
        $check = check_registry::get_check($checkid);
        return $check && in_array($check->get_pack(), self::KANONIK_PACKS, true) ? self::TEAM_KANONIK : self::TEAM_CHRONIFY;
    }

    /**
     * A known team, or the completion team.
     *
     * @param string|null $team
     * @return string
     */
    public static function clean_team(?string $team): string {
        return isset(self::TEAMS[$team ?? '']) ? $team : self::TEAM_CHRONIFY;
    }

    /**
     * Name of a team, for example Kanonik Experts.
     *
     * @param string $team
     * @return string
     */
    public static function name(string $team): string {
        return self::TEAMS[self::clean_team($team)]['name'];
    }

    /**
     * Address of a team.
     *
     * @param string $team
     * @return string
     */
    public static function address(string $team): string {
        return self::TEAMS[self::clean_team($team)]['address'];
    }

    /**
     * Check ids each team helps with.
     *
     * @param string $team
     * @return string[]
     */
    public static function checkids(string $team): array {
        $ids = [];
        foreach (check_registry::get_checks() as $id => $check) {
            $kanonik = in_array($check->get_pack(), self::KANONIK_PACKS, true);
            if ($kanonik === ($team === self::TEAM_KANONIK)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Record that the administrator sent a request about these findings.
     *
     * @param finding[] $findings
     * @param int $userid
     * @param int|null $now
     * @param string|null $team The team written to; by default the team of each finding's check.
     */
    public static function record(array $findings, int $userid, ?int $now = null, ?string $team = null): void {
        global $DB;
        $now = $now ?? time();
        foreach ($findings as $finding) {
            $DB->insert_record(self::TABLE, (object) [
                'courseid' => $finding->courseid,
                'findingid' => $finding->id,
                'checkid' => $finding->checkid,
                'team' => $team !== null ? self::clean_team($team) : self::team_for_check($finding->checkid),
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
     * Badge text when an expert was asked about an open finding: the team, Asked and the date of the last request.
     * Loads the requests of the whole course once per request.
     *
     * @param int $findingid
     * @param int $courseid
     * @return string|null
     */
    public static function get_asked_label(int $findingid, int $courseid): ?string {
        global $DB;
        static $cache = [];
        if (!isset($cache[$courseid]) || PHPUNIT_TEST) {
            $cache[$courseid] = [];
            $rows = $DB->get_records(self::TABLE, ['courseid' => $courseid], 'timecreated, id', 'id, findingid, team, timecreated');
            foreach ($rows as $row) {
                $cache[$courseid][(int) $row->findingid] = $row;
            }
        }
        if (empty($cache[$courseid][$findingid])) {
            return null;
        }
        $row = $cache[$courseid][$findingid];
        return self::asked_label((string) $row->team, (int) $row->timecreated);
    }

    /**
     * Badge text: Kanonik Experts asked and the date.
     *
     * @param string $team
     * @param int $time
     * @return string
     */
    public static function asked_label(string $team, int $time): string {
        return get_string('fixhelp:asked', 'local_chronifycompliance', [
            'name' => self::name($team),
            'date' => userdate($time, get_string('strftimedateshort', 'langconfig')),
        ]);
    }

    /**
     * The email line for one finding: the problem, where it is and how far the guided fix got.
     *
     * @param finding $finding
     * @param string $where Course, or course and activity.
     * @return array Keys: id, message, where, steps (text, empty when no steps were ticked), counts (the framework
     *     controls it counts toward, empty when none).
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
        $counts = \local_chronifycompliance\framework\counts_toward::line($finding->checkid);
        return ['id' => (int) $finding->id, 'message' => $finding->get_message(), 'where' => $where, 'steps' => $steps,
            'counts' => $counts === '' ? '' : get_string('fixhelp:email:counts', 'local_chronifycompliance', $counts)];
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
