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

namespace local_chronifycompliance\local;

/**
 * Time tracking: measured active time on every page. A small script on each page counts seconds while the tab is
 * visible and the person was active in the last 60 seconds (a click, a key, a scroll, touch, or playing media), and
 * sends a beat with the seconds and a signed page token to beat.php. Beats go into a buffer; a task every minute adds
 * them up into daily totals per person, course, activity and kind of page, and into sessions. Nothing leaves the site,
 * and no page address, text or link is stored.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class timetrack {
    /** @var string Buffer of beats. */
    public const TABLE_BEAT = 'local_chronifycompliance_timebeat';
    /** @var string Daily totals. */
    public const TABLE_DAY = 'local_chronifycompliance_timeday';
    /** @var string Sessions. */
    public const TABLE_SESSION = 'local_chronifycompliance_timesess';
    /** @var int Seconds without activity after which time pauses (fixed, so hours mean the same on every site). */
    public const IDLE_SECONDS = 60;
    /** @var int Most seconds one beat can carry, and one person can get in a minute. */
    public const MAX_SECONDS = 60;
    /** @var int Hours a page token stays valid. */
    public const TOKEN_HOURS = 24;
    /** @var int Minutes without a beat that end a session. */
    public const SESSION_GAP = 30;
    /** @var int Default days daily totals are kept. */
    public const DEFAULT_RETENTION = 730;
    /** @var int[] Choices for keeping daily totals, in days. */
    public const RETENTION_CHOICES = [365, 730, 1095, 1825];
    /** @var string Preference set when a site administrator has seen the first visit message. */
    public const NOTICE_PREFERENCE = 'local_chronifycompliance_timenotice';

    /** @var string Kind: the course page and other course pages. */
    public const KIND_COURSE = 'course';
    /** @var string Kind: an activity. */
    public const KIND_ACTIVITY = 'activity';
    /** @var string Kind: a quiz attempt. */
    public const KIND_QUIZ = 'quiz';
    /** @var string Kind: a forum. */
    public const KIND_FORUM = 'forum';
    /** @var string Kind: grading pages. */
    public const KIND_GRADING = 'grading';
    /** @var string Kind: profile and messages. */
    public const KIND_PROFILE = 'profile';
    /** @var string Kind: site administration. */
    public const KIND_ADMIN = 'admin';
    /** @var string Kind: anything else. */
    public const KIND_OTHER = 'other';
    /** @var string[] Every kind. */
    public const KINDS = [self::KIND_COURSE, self::KIND_ACTIVITY, self::KIND_QUIZ, self::KIND_FORUM, self::KIND_GRADING,
        self::KIND_PROFILE, self::KIND_ADMIN, self::KIND_OTHER];

    /**
     * Whether time tracking is on.
     *
     * @return bool
     */
    public static function enabled(): bool {
        $value = get_config('local_chronifycompliance', 'timetracking');
        return $value === false || (bool) $value;
    }

    /**
     * Whether site administrators are measured.
     *
     * @return bool
     */
    public static function track_admins(): bool {
        return (bool) get_config('local_chronifycompliance', 'timetrackingadmins');
    }

    /**
     * Days daily totals are kept.
     *
     * @return int
     */
    public static function retention(): int {
        $days = (int) get_config('local_chronifycompliance', 'timeretention');
        return in_array($days, self::RETENTION_CHOICES, true) ? $days : self::DEFAULT_RETENTION;
    }

    /**
     * Whether a person is measured.
     *
     * @param int $userid
     * @return bool
     */
    public static function tracks_user(int $userid): bool {
        if (!self::enabled() || $userid <= 0 || isguestuser($userid)) {
            return false;
        }
        return self::track_admins() || !is_siteadmin($userid);
    }

    /**
     * The site secret that signs page tokens, made the first time it is needed.
     *
     * @return string
     */
    private static function secret(): string {
        $secret = (string) get_config('local_chronifycompliance', 'timetracksecret');
        if (strlen($secret) < 32) {
            $secret = random_string(48);
            set_config('timetracksecret', $secret, 'local_chronifycompliance');
        }
        return $secret;
    }

    /**
     * Kind of a page.
     *
     * @param string $path Script path, for example /mod/quiz/attempt.php.
     * @param array $params Page URL parameters.
     * @param string $layout Page layout.
     * @param bool $incourse Whether the page belongs to a course.
     * @param bool $inactivity Whether the page belongs to an activity.
     * @return string One of the KIND_* constants.
     */
    public static function kind(string $path, array $params, string $layout, bool $incourse, bool $inactivity): string {
        $action = (string) ($params['action'] ?? '');
        $mode = (string) ($params['mode'] ?? '');
        if (
            str_starts_with($path, '/grade/report/grader/') || str_starts_with($path, '/grade/report/singleview/')
            || ($path === '/mod/assign/view.php' && in_array($action, ['grading', 'grader', 'grade'], true))
            || ($path === '/mod/quiz/report.php' && $mode === 'grading') || $path === '/mod/quiz/comment.php'
            || str_starts_with($path, '/mod/forum/grade')
        ) {
            return self::KIND_GRADING;
        }
        if (in_array($path, ['/mod/quiz/attempt.php', '/mod/quiz/summary.php'], true)) {
            return self::KIND_QUIZ;
        }
        if (str_starts_with($path, '/mod/forum/')) {
            return self::KIND_FORUM;
        }
        if (str_starts_with($path, '/admin/') || ($layout === 'admin' && !$incourse)) {
            return self::KIND_ADMIN;
        }
        if ($inactivity) {
            return self::KIND_ACTIVITY;
        }
        if ($incourse) {
            return self::KIND_COURSE;
        }
        if (str_starts_with($path, '/user/') || str_starts_with($path, '/message/')) {
            return self::KIND_PROFILE;
        }
        return self::KIND_OTHER;
    }

    /**
     * A signed token naming the person, course, activity and kind of page, for the page's beats.
     *
     * @param int $userid
     * @param int $courseid 0 for the site.
     * @param int $cmid 0 for none.
     * @param string $kind
     * @param int|null $time When it was made.
     * @return string
     */
    public static function token(int $userid, int $courseid, int $cmid, string $kind, ?int $time = null): string {
        $payload = implode('.', [$userid, $courseid, $cmid, $kind, $time ?? time()]);
        return $payload . '.' . hash_hmac('sha256', $payload, self::secret());
    }

    /**
     * Read a token.
     *
     * @param string $token
     * @param int|null $now
     * @return array|null ['userid', 'courseid', 'cmid', 'kind'], or null when it is not valid.
     */
    public static function read_token(string $token, ?int $now = null): ?array {
        $parts = explode('.', $token);
        if (count($parts) !== 6) {
            return null;
        }
        [$userid, $courseid, $cmid, $kind, $time, $mac] = $parts;
        $payload = implode('.', [$userid, $courseid, $cmid, $kind, $time]);
        if (!hash_equals(hash_hmac('sha256', $payload, self::secret()), $mac)) {
            return null;
        }
        $now ??= time();
        if (
            !ctype_digit($userid) || !ctype_digit($courseid) || !ctype_digit($cmid) || !ctype_digit($time)
            || !in_array($kind, self::KINDS, true) || (int) $time > $now + 60
            || (int) $time < $now - self::TOKEN_HOURS * HOURSECS
        ) {
            return null;
        }
        return ['userid' => (int) $userid, 'courseid' => (int) $courseid, 'cmid' => (int) $cmid, 'kind' => $kind];
    }

    /**
     * Keep a beat in the buffer.
     *
     * @param string $token
     * @param int $seconds Active seconds since the last beat of the page.
     * @param bool $focus Whether the page had the focus.
     * @return bool Whether it was kept.
     */
    public static function record_beat(string $token, int $seconds, bool $focus): bool {
        global $DB;
        if (!self::enabled() || $seconds <= 0) {
            return false;
        }
        $data = self::read_token($token);
        if (!$data) {
            return false;
        }
        $DB->insert_record(self::TABLE_BEAT, (object) ($data + ['seconds' => min(self::MAX_SECONDS, $seconds),
            'focus' => (int) $focus, 'timecreated' => time()]));
        return true;
    }

    /**
     * Ask the page to load the tracking script, when the person is measured.
     *
     * @param \moodle_page $page
     */
    public static function add_script(\moodle_page $page): void {
        global $USER;
        if (
            during_initial_install() || (defined('AJAX_SCRIPT') && AJAX_SCRIPT) || !isloggedin()
                || !self::tracks_user((int) $USER->id) || \core\session\manager::is_loggedinas()
        ) {
            return;
        }
        $url = $page->has_set_url() ? $page->url : null;
        if (!$url) {
            return;
        }
        $courseid = (int) ($page->course->id ?? 0);
        $courseid = $courseid === (int) SITEID ? 0 : $courseid;
        $cmid = (int) ($page->cm->id ?? 0);
        $path = $url->get_path(false);
        $root = (new \moodle_url('/'))->get_path(false);
        $path = '/' . ltrim(substr($path, strlen(rtrim($root, '/'))), '/');
        $kind = self::kind($path, $url->params(), (string) $page->pagelayout, $courseid > 0, $cmid > 0);
        $page->requires->js_call_amd('local_chronifycompliance/timetrack', 'init', [
            (new \moodle_url('/local/chronifycompliance/beat.php'))->out(false),
            self::token((int) $USER->id, $courseid, $cmid, $kind),
            self::IDLE_SECONDS,
            self::MAX_SECONDS,
        ]);
    }

    /**
     * Day as YYYYMMDD of a time, in the server time zone.
     *
     * @param int $time
     * @return int
     */
    public static function day(int $time): int {
        return (int) (new \DateTime('@' . $time))->setTimezone(\core_date::get_server_timezone_object())->format('Ymd');
    }

    /**
     * Add the buffered beats to the daily totals and sessions, and empty the buffer. A person gets at most 60 seconds
     * a minute: when several pages beat in the same minute, the page with the focus counts, else the one with the most.
     *
     * @param int $limit Most beats in one run.
     * @return int Beats added.
     */
    public static function flush(int $limit = 50000): int {
        global $DB;
        $beats = $DB->get_records(self::TABLE_BEAT, null, 'id', '*', 0, $limit);
        if (!$beats) {
            return 0;
        }
        // One beat per person and minute.
        $chosen = [];
        foreach ($beats as $b) {
            $key = $b->userid . '-' . intdiv((int) $b->timecreated, 60);
            $current = $chosen[$key] ?? null;
            if (!$current || [(int) $b->focus, (int) $b->seconds] > [(int) $current->focus, (int) $current->seconds]) {
                $chosen[$key] = $b;
            }
        }
        $totals = [];
        $byuser = [];
        $byuserkeys = [];
        foreach ($chosen as $b) {
            $day = self::day((int) $b->timecreated);
            $key = implode('-', [$b->userid, $b->courseid, $b->cmid, $b->kind, $day]);
            $totals[$key] ??= ['userid' => (int) $b->userid, 'courseid' => (int) $b->courseid, 'cmid' => (int) $b->cmid,
                'kind' => $b->kind, 'day' => $day, 'seconds' => 0];
            $totals[$key]['seconds'] += min(self::MAX_SECONDS, (int) $b->seconds);
            $byuser[(int) $b->userid][] = $b;
            $byuserkeys[(int) $b->userid][$key] = $key;
        }
        $days = array_values(array_unique(array_column($totals, 'day')));
        $transaction = $DB->start_delegated_transaction();
        foreach (array_chunk(array_keys($byuser), 1000) as $userids) {
            [$usql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
            [$dsql, $dparams] = $DB->get_in_or_equal($days, SQL_PARAMS_NAMED, 'd');
            // The daily rows these people already have, in one read.
            $existing = [];
            $rs = $DB->get_recordset_select(
                self::TABLE_DAY,
                "userid {$usql} AND day {$dsql}",
                $uparams + $dparams,
                '',
                'id, userid, courseid, cmid, kind, day, seconds'
            );
            foreach ($rs as $row) {
                $existing[implode('-', [$row->userid, $row->courseid, $row->cmid, $row->kind, $row->day])] = $row;
            }
            $rs->close();
            $insert = [];
            $add = [];
            foreach ($userids as $userid) {
                foreach ($byuserkeys[$userid] as $key) {
                    if (isset($existing[$key])) {
                        $add[(int) $existing[$key]->id] = (int) $totals[$key]['seconds'];
                    } else {
                        $insert[] = $totals[$key];
                    }
                }
            }
            self::update_many(self::TABLE_DAY, ['seconds' => array_map(fn($v) => ['add', $v], $add)]);
            if ($insert) {
                $DB->insert_records(self::TABLE_DAY, $insert);
            }
            // Each person's latest session, in one read.
            $latest = [];
            $rs = $DB->get_recordset_sql(
                "SELECT s.* FROM {" . self::TABLE_SESSION . "} s
                  WHERE s.userid {$usql}
                    AND s.timeend = (SELECT MAX(s2.timeend) FROM {" . self::TABLE_SESSION . "} s2 WHERE s2.userid = s.userid)
               ORDER BY s.id",
                $uparams
            );
            foreach ($rs as $row) {
                $latest[(int) $row->userid] = $row;
            }
            $rs->close();
            $updates = ['timeend' => [], 'seconds' => []];
            $newsessions = [];
            foreach ($userids as $userid) {
                self::add_to_sessions($userid, $byuser[$userid], $latest[$userid] ?? null, $updates, $newsessions);
            }
            self::update_many(self::TABLE_SESSION, $updates);
            if ($newsessions) {
                $DB->insert_records(self::TABLE_SESSION, $newsessions);
            }
        }
        if (!get_config('local_chronifycompliance', 'timetrackstart')) {
            set_config('timetrackstart', min(array_column($totals, 'day')), 'local_chronifycompliance');
        }
        $max = max(array_keys($beats));
        $DB->delete_records_select(self::TABLE_BEAT, 'id <= :max', ['max' => $max]);
        $transaction->allow_commit();
        return count($beats);
    }

    /**
     * First day with measured time, YYYYMMDD, or 0 before the first beat was added up.
     *
     * @return int
     */
    public static function start_day(): int {
        return (int) get_config('local_chronifycompliance', 'timetrackstart');
    }

    /**
     * Time per person, course and day for reports: estimates from clicks (the sessions dataset) before measuring
     * began, measured time from then on. A derived table with userid, courseid, day, seconds, sessions (a measured day
     * counts as one visit) and est (1 for an estimate).
     *
     * @return string SQL to use in FROM, without an alias.
     */
    public static function days_sql(): string {
        $start = self::start_day();
        $estimate = "SELECT es.userid, es.courseid, es.day, es.seconds, es.sessions, 1 AS est
                       FROM {" . \local_chronifycompliance\data\datasets\sessions::TABLE . "} es";
        if (!$start) {
            return "({$estimate})";
        }
        return "({$estimate} WHERE es.day < {$start}
                 UNION ALL
                 SELECT mt.userid, mt.courseid, mt.day, SUM(mt.seconds) AS seconds, 1 AS sessions, 0 AS est
                   FROM {" . self::TABLE_DAY . "} mt
                  WHERE mt.day >= {$start} AND mt.courseid > 0
               GROUP BY mt.userid, mt.courseid, mt.day)";
    }

    /**
     * Add beats to a person's sessions: a beat more than 30 minutes after the last one starts a new session. Collects
     * the writes: each session is written once, with its final length.
     *
     * @param int $userid
     * @param \stdClass[] $beats
     * @param \stdClass|null $session The person's latest session.
     * @param array $updates Changes to existing sessions, column => [id => ['set', value]].
     * @param array $inserts New sessions.
     */
    private static function add_to_sessions(
        int $userid,
        array $beats,
        ?\stdClass $session,
        array &$updates,
        array &$inserts
    ): void {
        usort($beats, fn($a, $b) => (int) $a->timecreated <=> (int) $b->timecreated);
        $dirty = false;
        $write = function () use (&$session, &$dirty, &$updates, &$inserts): void {
            if ($session && $dirty) {
                if (empty($session->id)) {
                    $inserts[] = (array) $session;
                } else {
                    $updates['timeend'][(int) $session->id] = ['set', (int) $session->timeend];
                    $updates['seconds'][(int) $session->id] = ['set', (int) $session->seconds];
                }
            }
            $dirty = false;
        };
        foreach ($beats as $b) {
            $time = (int) $b->timecreated;
            $seconds = min(self::MAX_SECONDS, (int) $b->seconds);
            if ($session && $time >= (int) $session->timeend && $time - (int) $session->timeend <= self::SESSION_GAP * MINSECS) {
                $session->timeend = $time;
                $session->seconds = (int) $session->seconds + $seconds;
                $dirty = true;
            } else if (!$session || $time > (int) $session->timeend) {
                $write();
                $session = (object) ['userid' => $userid, 'timestart' => $time - $seconds, 'timeend' => $time,
                    'seconds' => $seconds];
                $dirty = true;
            }
        }
        $write();
    }

    /**
     * Update many rows in few queries: one UPDATE with CASE per 500 rows.
     *
     * @param string $table
     * @param array $changes Column => [id => ['set' or 'add', integer]].
     */
    private static function update_many(string $table, array $changes): void {
        global $DB;
        $ids = [];
        foreach ($changes as $values) {
            $ids += array_fill_keys(array_keys($values), true);
        }
        foreach (array_chunk(array_keys($ids), 500) as $chunk) {
            $sets = [];
            foreach ($changes as $column => $values) {
                $cases = '';
                foreach ($chunk as $id) {
                    if (isset($values[$id])) {
                        [$op, $value] = $values[$id];
                        $cases .= ' WHEN ' . (int) $id . ' THEN ' . ($op === 'add' ? "{$column} + " : '') . (int) $value;
                    }
                }
                if ($cases !== '') {
                    $sets[] = "{$column} = CASE id{$cases} ELSE {$column} END";
                }
            }
            $DB->execute("UPDATE {" . $table . "} SET " . implode(', ', $sets) . " WHERE id IN (" .
                implode(',', array_map('intval', $chunk)) . ")");
        }
    }

    /**
     * Delete daily totals and sessions past the retention, and beats nobody added up within a day.
     *
     * @return int Rows deleted.
     */
    public static function cleanup(): int {
        global $DB;
        $old = time() - self::retention() * DAYSECS;
        $count = $DB->count_records_select(self::TABLE_DAY, 'day < :day', ['day' => self::day($old)])
            + $DB->count_records_select(self::TABLE_SESSION, 'timeend < :old', ['old' => $old])
            + $DB->count_records_select(self::TABLE_BEAT, 'timecreated < :stale', ['stale' => time() - DAYSECS]);
        $DB->delete_records_select(self::TABLE_DAY, 'day < :day', ['day' => self::day($old)]);
        $DB->delete_records_select(self::TABLE_SESSION, 'timeend < :old', ['old' => $old]);
        $DB->delete_records_select(self::TABLE_BEAT, 'timecreated < :stale', ['stale' => time() - DAYSECS]);
        return $count;
    }

    /**
     * Remove a person's time.
     *
     * @param int $userid
     */
    public static function delete_user(int $userid): void {
        global $DB;
        foreach ([self::TABLE_BEAT, self::TABLE_DAY, self::TABLE_SESSION] as $table) {
            $DB->delete_records($table, ['userid' => $userid]);
        }
    }

    /**
     * Remove the time of a course.
     *
     * @param int $courseid
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE_BEAT, ['courseid' => $courseid]);
        $DB->delete_records(self::TABLE_DAY, ['courseid' => $courseid]);
    }

    /**
     * Whether the first visit message shows for the current person.
     *
     * @return bool
     */
    public static function show_notice(): bool {
        global $USER;
        // Behat runs show it only in the scenario about it, so other scenarios see the screens as designed.
        if (defined('BEHAT_SITE_RUNNING') && !get_config('local_chronifycompliance', 'behattimenotice')) {
            return false;
        }
        return self::enabled() && is_siteadmin() && !get_user_preferences(self::NOTICE_PREFERENCE, 0, $USER);
    }
}
