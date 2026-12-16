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
 * Sends a notification: tells each person once per problem unless it gets worse, within the limit, never on Saturday
 * or Sunday except critical alerts, nothing while notifications are paused, and stops when the reason is gone. Logs
 * counts only: how many were sent, skipped and why, and through which channels.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sender {
    /** @var string What was sent to whom about which problem, so nothing is sent twice. */
    public const TABLE_SENT = 'local_chronifycompliance_nsent';
    /** @var string Sent log: counts only. */
    public const TABLE_LOG = 'local_chronifycompliance_nlog';
    /** @var string Skipped: the person turned this notification off in their preferences. */
    public const OFF = 'off';
    /** @var string Skipped: the account is suspended or deleted. */
    public const SUSPENDED = 'suspended';
    /** @var string Skipped: the limit per person was reached. */
    public const LIMIT = 'limit';
    /** @var string Held: not on Saturday or Sunday. */
    public const WEEKEND = 'weekend';
    /** @var string Skipped: notifications are paused. */
    public const PAUSED = 'paused';
    /** @var int Most notifications one person gets in a day from the plugin, critical alerts aside. */
    public const PER_DAY = 5;
    /** @var string Setting: most notifications one person gets in a day. */
    public const PER_DAY_SETTING = 'notifyperday';

    /**
     * Run one notification now.
     *
     * @param notification $n
     * @param int|null $now
     * @param bool $force Run even when it is off (Send now from tests and the load test).
     * @return array sent, skipped (reason => count), held (true when held for the weekend or paused).
     */
    public static function run(notification $n, ?int $now = null, bool $force = false): array {
        global $DB;
        $now ??= time();
        $rule = registry::rule($n);
        $result = ['sent' => 0, 'skipped' => [], 'held' => false];
        if (!$rule->enabled && !$force) {
            return $result;
        }
        $settings = $rule->settings;
        $scheduled = $n->get_schedule() !== notification::NOW;
        if (registry::paused()) {
            // A scheduled one that falls in a pause is skipped, not sent late; one that sends right away waits.
            if ($scheduled) {
                registry::save($n, ['lastrun' => $now]);
                self::log($n, $now, 0, [self::PAUSED => 1], []);
            }
            $result['held'] = true;
            return $result;
        }
        if (!$n->is_critical() && empty($settings['weekends']) && schedule::weekend($now)) {
            // Held until Monday. A scheduled one is logged once so the Sent log shows it.
            if ($scheduled) {
                registry::save($n, ['lastrun' => $now]);
                self::log($n, $now, 0, [self::WEEKEND => 1], []);
            }
            $result['held'] = true;
            return $result;
        }
        $first = $rule->lastrun === 0;
        registry::save($n, ['lastrun' => $now]);
        $items = $n->find($settings, $now);
        $existing = [];
        $fields = 'id, userid, problemkey, problemlevel, times, timelast';
        $rows = $DB->get_recordset(self::TABLE_SENT, ['notification' => $n->get_id()], '', $fields);
        foreach ($rows as $row) {
            $existing[$row->userid . '|' . $row->problemkey] = $row;
        }
        $rows->close();
        $keys = [];
        $sentby = [];
        $channels = ['popup' => 0, 'email' => 0, 'airnotifier' => 0];
        $skipped = [];
        $limit = max(1, (int) ($settings['limit'] ?? 1));
        $perday = (int) (get_config('local_chronifycompliance', self::PER_DAY_SETTING) ?: self::PER_DAY);
        $today = usergetmidnight($now, \core_date::get_server_timezone());
        $userids = [];
        foreach ($items as $item) {
            $keys[$item->key] = true;
            foreach ($item->userids as $userid) {
                $userids[$userid] = true;
            }
        }
        $users = [];
        foreach (array_chunk(array_keys($userids), 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk);
        }
        $daycounts = $n->is_critical() || !$userids ? [] : self::day_counts(array_keys($userids), $today);
        foreach ($items as $item) {
            if ($n->is_change()) {
                if (isset($existing['0|' . $item->key])) {
                    continue;
                }
                self::mark($n, 0, $item, null, $now);
                if ($first) {
                    // The first run only notes what is there.
                    continue;
                }
            }
            foreach ($item->userids as $userid) {
                $row = $existing[$userid . '|' . $item->key] ?? null;
                if ($row && (int) $row->problemlevel >= $item->level) {
                    continue;
                }
                if ($row && (int) $row->times >= $limit) {
                    $skipped[self::LIMIT] = ($skipped[self::LIMIT] ?? 0) + 1;
                    continue;
                }
                $user = $users[$userid] ?? null;
                if (!$user || $user->deleted || $user->suspended) {
                    $skipped[self::SUSPENDED] = ($skipped[self::SUSPENDED] ?? 0) + 1;
                    continue;
                }
                if (!$n->is_critical() && ($daycounts[$userid] ?? 0) >= $perday) {
                    $skipped[self::LIMIT] = ($skipped[self::LIMIT] ?? 0) + 1;
                    continue;
                }
                $through = self::channels($user, $n->get_provider());
                if (!$through) {
                    $skipped[self::OFF] = ($skipped[self::OFF] ?? 0) + 1;
                    continue;
                }
                if (self::send($n, $item, $user, $settings)) {
                    $result['sent']++;
                    $sentby[$userid] = true;
                    $daycounts[$userid] = ($daycounts[$userid] ?? 0) + 1;
                    foreach ($through as $channel) {
                        $channels[$channel] = ($channels[$channel] ?? 0) + 1;
                    }
                    self::mark($n, $userid, $item, $row, $now);
                }
            }
        }
        // The reason is gone (finished, graded, fixed): forget it, so it is told again if it comes back.
        $gone = [];
        $resolved = 0;
        foreach ($existing as $row) {
            if (!isset($keys[$row->problemkey])) {
                $gone[] = (int) $row->id;
                // Told within a week and the reason went away: counted for Did it help?
                if ((int) $row->userid > 0 && (int) $row->timelast >= $now - WEEKSECS) {
                    $resolved++;
                }
            }
        }
        foreach (array_chunk($gone, 1000) as $chunk) {
            $DB->delete_records_list(self::TABLE_SENT, 'id', $chunk);
        }
        $result['skipped'] = $skipped;
        if ($result['sent'] || $skipped || $resolved) {
            self::log($n, $now, $result['sent'], $skipped, $channels, count($sentby), $resolved);
        }
        return $result;
    }

    /**
     * Send one message.
     *
     * @param notification $n
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @param bool $test A test to the person asking: the subject says so.
     * @return bool
     */
    public static function send(notification $n, item $item, \stdClass $user, array $settings, bool $test = false): bool {
        // Nothing goes out while Notifications (or, for a nudge, Nudge sequences) is turned off; a test still does.
        $feature = $n instanceof \local_chronifycompliance\notify\sequences\sequence ? 'sequences' : 'notify';
        if (!$test && !\local_chronifycompliance\local\features::on($feature)) {
            return false;
        }
        $words = $n->compose($item, $user, $settings);
        $message = new \core\message\message();
        $message->component = 'local_chronifycompliance';
        $message->name = $n->get_provider();
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->courseid = $item->courseid ?: SITEID;
        $message->subject = $test ? get_string('notify:testsubject', 'local_chronifycompliance', $words['subject'])
            : $words['subject'];
        $message->fullmessage = $words['text'];
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = $words['html'] ?? text_to_html(s($words['text']), false, false, true);
        $message->smallmessage = $words['subject'];
        $message->notification = 1;
        $message->contexturl = $words['url']->out(false);
        $message->contexturlname = $words['subject'];
        return (bool) message_send($message);
    }

    /**
     * Remember that a person was told about a problem at a level.
     *
     * @param notification $n
     * @param int $userid 0 for the note a change notification keeps of what it saw.
     * @param item $item
     * @param \stdClass|null $row The earlier record.
     * @param int $now
     */
    private static function mark(notification $n, int $userid, item $item, ?\stdClass $row, int $now): void {
        global $DB;
        if ($row) {
            $DB->update_record(self::TABLE_SENT, (object) ['id' => $row->id, 'problemlevel' => $item->level,
                'times' => (int) $row->times + 1, 'timelast' => $now]);
        } else {
            $DB->insert_record(self::TABLE_SENT, ['notification' => $n->get_id(), 'userid' => $userid,
                'problemkey' => $item->key, 'problemlevel' => $item->level, 'times' => $userid ? 1 : 0, 'timefirst' => $now,
                'timelast' => $now]);
        }
    }

    /**
     * Notifications each person got today, critical alerts aside.
     *
     * @param int[] $userids
     * @param int $today Midnight.
     * @return int[] User id => count.
     */
    private static function day_counts(array $userids, int $today): array {
        global $DB;
        $critical = array_keys(array_filter(registry::all(), fn($n) => $n->is_critical()));
        $out = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $where = "userid {$insql} AND timelast >= :today";
            if ($critical) {
                [$notsql, $notparams] = $DB->get_in_or_equal($critical, SQL_PARAMS_NAMED, 'c', false);
                $where .= " AND notification {$notsql}";
                $params += $notparams;
            }
            $out += array_map('intval', $DB->get_records_sql_menu(
                "SELECT userid, COUNT(1) FROM {" . self::TABLE_SENT . "} WHERE {$where} GROUP BY userid",
                $params + ['today' => $today]
            ));
        }
        return $out;
    }

    /**
     * Channels a message would go through to a person, by their preferences and the site defaults, as Moodle™ decides
     * it: popup (web), email and airnotifier (the app).
     *
     * @param \stdClass $user
     * @param string $provider
     * @return string[]
     */
    public static function channels(\stdClass $user, string $provider): array {
        global $CFG;
        static $processors = null;
        static $defaults = null;
        require_once($CFG->dirroot . '/message/lib.php');
        $processors ??= get_message_processors(true);
        $defaults ??= get_message_output_default_preferences();
        $base = 'local_chronifycompliance_' . $provider;
        $name = 'message_provider_' . $base . '_enabled';
        $preference = get_user_preferences($name, null, $user);
        $out = [];
        foreach ($processors as $processor) {
            $locked = !empty($defaults->{$processor->name . '_provider_' . $base . '_locked'});
            $forced = $locked && !empty($defaults->{$name}) && in_array($processor->name, explode(',', $defaults->{$name}));
            if (!$processor->object->is_user_configured($user)) {
                continue;
            }
            if ($forced) {
                $out[] = $processor->name;
            } else if (!$locked && empty($user->emailstop)) {
                $list = $preference ?: ($defaults->{$name} ?? '');
                if (in_array($processor->name, explode(',', (string) $list))) {
                    $out[] = $processor->name;
                }
            }
        }
        return $out;
    }

    /**
     * Add a row to the sent log.
     *
     * @param notification $n
     * @param int $now
     * @param int $sent
     * @param int[] $skipped Reason => count.
     * @param int[] $channels Channel => count.
     * @param int $people People who got it.
     * @param int $resolved People told within a week whose reason went away.
     */
    public static function log(
        notification $n,
        int $now,
        int $sent,
        array $skipped,
        array $channels,
        int $people = 0,
        int $resolved = 0
    ): void {
        global $DB;
        $DB->insert_record(self::TABLE_LOG, [
            'notification' => $n->get_id(),
            'audience' => $n->get_audience(),
            'timecreated' => $now,
            'sent' => $sent,
            'people' => $people,
            'resolved' => $resolved,
            'skipped' => array_sum($skipped),
            'reasons' => $skipped ? json_encode($skipped) : null,
            'web' => (int) ($channels['popup'] ?? 0),
            'email' => (int) ($channels['email'] ?? 0),
            'app' => (int) ($channels['airnotifier'] ?? 0),
        ]);
    }
}
