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

namespace local_chronifycompliance\course;

/**
 * Prepared messages from the course report: a reminder to overdue, stuck or at risk learners, or a note to teachers
 * about work waiting for a grade. The administrator reads and edits the text, then sends it through Moodle™ messaging
 * from their own account. Only counts and dates are stored.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class message {
    /** @var string To learners overdue on required training. */
    public const OVERDUE = 'overdue';
    /** @var string To stuck learners. */
    public const STUCK = 'stuck';
    /** @var string To learners at risk. */
    public const AT_RISK = 'atrisk';
    /** @var string To teachers with work waiting for a grade. */
    public const TEACHER = 'teacher';
    /** @var string[] Kinds. */
    public const KINDS = [self::OVERDUE, self::STUCK, self::AT_RISK, self::TEACHER];
    /** @var string Table of sent messages: counts and dates only. */
    public const TABLE = 'local_chronifycompliance_msglog';
    /** @var string[] Kinds that go to learners, the groups of Change who gets it. */
    public const LEARNER_KINDS = [self::OVERDUE, self::STUCK, self::AT_RISK];
    /** @var int Recipients sent at once; more go to a background task. */
    public const SEND_NOW = 50;
    /** @var int Longest message, in characters. */
    public const MAX_LENGTH = 20000;

    /** @var string[] Placeholders a prepared message can use. */
    public const TOKENS = ['firstname', 'fullname', 'progress', 'due', 'waiting', 'stoppedat', 'timeleft', 'reasons',
        'coursename', 'courselink', 'gradinglink'];
    /** @var string Setting: shortname of the profile field that holds each person's manager (email or username). */
    public const MANAGER_SETTING = 'managerfield';

    /**
     * Who gets a message of a kind.
     *
     * @param \stdClass $course
     * @param string $kind
     * @param int $teacherid For teachers: one teacher, 0 for every teacher with work waiting.
     * @return \stdClass[] Recipients keyed by user id, with user, progress, due and waiting.
     */
    public static function recipients(\stdClass $course, string $kind, int $teacherid = 0): array {
        global $DB;
        $rows = [];
        if ($kind === self::TEACHER) {
            foreach (teachers::all((int) $course->id) as $t) {
                if (($teacherid && $t->userid === $teacherid) || (!$teacherid && $t->waiting > 0)) {
                    $rows[$t->userid] = (object) ['progress' => 0, 'due' => 0, 'waiting' => $t->waiting];
                }
            }
        } else if (in_array($kind, [self::OVERDUE, self::STUCK, self::AT_RISK], true)) {
            foreach ((new learners($course))->with_status($kind) as $userid => $l) {
                $rows[$userid] = (object) ['progress' => $l->progress, 'due' => $l->due, 'waiting' => 0,
                    'stopped' => $l->stopped, 'left' => $l->left, 'reasons' => $l->reasons, 'parts' => $l->parts];
            }
        }
        if (!$rows) {
            return [];
        }
        $users = $DB->get_records_list('user', 'id', array_keys($rows), '', '*');
        $out = [];
        foreach ($rows as $userid => $row) {
            if (isset($users[$userid]) && !$users[$userid]->deleted && !$users[$userid]->suspended) {
                $row->user = $users[$userid];
                $out[$userid] = $row;
            }
        }
        return $out;
    }

    /**
     * The prepared text of a kind, with placeholders filled per person when sent.
     *
     * @param \stdClass $course
     * @param string $kind
     * @param \stdClass $sender
     * @return string
     */
    public static function default_text(\stdClass $course, string $kind, \stdClass $sender): string {
        $a = (object) [
            'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'sender' => fullname($sender),
        ];
        if ($kind === self::STUCK) {
            $top = summary::stuck((int) $course->id)['top'];
            $a->activity = $top ? $top['name'] : '';
        }
        return get_string('coursereport:msg:text:' . $kind, 'local_chronifycompliance', $a);
    }

    /**
     * The text for one person: placeholders replaced.
     *
     * @param string $text
     * @param \stdClass $course
     * @param \stdClass $recipient From recipients().
     * @return string
     */
    public static function fill(string $text, \stdClass $course, \stdClass $recipient): string {
        $pairs = [];
        foreach (self::values($course, $recipient) as $key => $value) {
            $pairs['{' . $key . '}'] = $value;
        }
        return strtr($text, $pairs);
    }

    /**
     * The message for one person as HTML: the editor's text cleaned, its placeholders filled as words (links only from
     * the link placeholders, and only to safe addresses), then cleaned again.
     *
     * @param string $html From prepare().
     * @param \stdClass $course
     * @param \stdClass $recipient From recipients().
     * @return string
     */
    public static function fill_html(string $html, \stdClass $course, \stdClass $recipient): string {
        return \local_chronifycompliance\local\richtext::fill($html, self::values($course, $recipient), ['courselink',
            'gradinglink']);
    }

    /**
     * What each placeholder stands for, for one person.
     *
     * @param \stdClass $course
     * @param \stdClass $recipient From recipients().
     * @return string[] Placeholder (without braces) => value.
     */
    private static function values(\stdClass $course, \stdClass $recipient): array {
        $date = get_string('strftimedate', 'langconfig');
        return [
            'firstname' => (string) $recipient->user->firstname,
            'fullname' => fullname($recipient->user),
            'progress' => ($recipient->progress ?? 0) . '%',
            'due' => !empty($recipient->due) ? userdate($recipient->due, $date) : '',
            'waiting' => (string) ($recipient->waiting ?? ''),
            'stoppedat' => (string) ($recipient->stopped ?? ''),
            'timeleft' => !empty($recipient->left) ? format_time((int) $recipient->left) : '',
            'reasons' => self::reasons_text($recipient),
            'coursename' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            'courselink' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'gradinglink' => (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id,
                'tab' => 'assessment']))->out(false),
        ];
    }

    /**
     * A message as the editor sent it, made safe: plain text (older drafts, sites without an editor) becomes paragraphs,
     * then everything is cleaned to the few tags a message may have.
     *
     * @param string $text
     * @return string HTML.
     */
    public static function prepare(string $text): string {
        $text = \core_text::substr(trim($text), 0, self::MAX_LENGTH);
        if (!preg_match('~<(p|br|div|strong|b|em|i|u|s|a|ul|ol|li|h[1-6]|blockquote|span|hr)\b~i', $text)) {
            $text = \local_chronifycompliance\local\richtext::from_plain($text, ['courselink', 'gradinglink']);
        }
        return \local_chronifycompliance\local\richtext::clean($text);
    }

    /**
     * A recipient's risk reasons in plain words, joined: not back for 22 days, behind the expected pace.
     *
     * @param \stdClass $recipient
     * @return string
     */
    private static function reasons_text(\stdClass $recipient): string {
        $parts = \local_chronifycompliance\report\risk_score::decode($recipient->parts ?? null);
        $out = [];
        foreach ($recipient->reasons ?? [] as $code) {
            $out[] = \core_text::strtolower(\local_chronifycompliance\course\risk_explain::reason(
                $code,
                $parts[$code]['facts'] ?? []
            ));
        }
        return implode(', ', $out);
    }

    /**
     * The profile field that holds managers, null when none is set or it no longer exists.
     *
     * @return \stdClass|null With id, shortname and name.
     */
    public static function manager_field(): ?\stdClass {
        global $DB;
        $shortname = (string) get_config('local_chronifycompliance', self::MANAGER_SETTING);
        if ($shortname === '') {
            return null;
        }
        return $DB->get_record('user_info_field', ['shortname' => $shortname], 'id, shortname, name') ?: null;
    }

    /**
     * Managers of people, from the manager profile field (an email address or a username).
     *
     * @param int[] $userids
     * @return array Manager user id => ['manager' => user, 'names' => names of their people].
     */
    public static function managers(array $userids): array {
        global $DB;
        $field = self::manager_field();
        if (!$field || !$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $values = $DB->get_records_select_menu(
            'user_info_data',
            "fieldid = :fieldid AND userid {$insql} AND data <> ''",
            $params + ['fieldid' => $field->id],
            '',
            'userid, data'
        );
        $out = [];
        $cache = [];
        foreach ($values as $userid => $value) {
            $value = trim((string) $value);
            if (!array_key_exists($value, $cache)) {
                $cache[$value] = $DB->get_record_select(
                    'user',
                    'deleted = 0 AND suspended = 0 AND (' . $DB->sql_equal('email', ':email', false) . ' OR username = :username)',
                    ['email' => $value, 'username' => \core_text::strtolower($value)],
                    '*',
                    IGNORE_MULTIPLE
                ) ?: null;
            }
            $manager = $cache[$value];
            if ($manager && (int) $manager->id !== (int) $userid) {
                $out[(int) $manager->id] ??= ['manager' => $manager, 'userids' => []];
                $out[(int) $manager->id]['userids'][] = (int) $userid;
            }
        }
        return $out;
    }

    /**
     * Send a prepared message now, or queue it for a background task when it goes to many people. At their usual
     * time: each person whose usual hour is known gets it at that hour within 24 hours, through ad hoc tasks from the
     * sender's account; the others get it now.
     *
     * @param \stdClass $course
     * @param \stdClass $sender
     * @param string $kind
     * @param string $text Edited text with placeholders.
     * @param bool $managers Also send a copy to each person's manager.
     * @param int $teacherid For teachers: one teacher, 0 for all with work waiting.
     * @param bool $usual Send at each person's usual time.
     * @param int|null $now
     * @param int[] $skip People the sender left out (Change who gets it).
     * @return array queued (bool), count (recipients), now (sent or queued now), later (scheduled), by (last send time).
     */
    public static function send(
        \stdClass $course,
        \stdClass $sender,
        string $kind,
        string $text,
        bool $managers,
        int $teacherid = 0,
        bool $usual = false,
        ?int $now = null,
        array $skip = []
    ): array {
        global $DB;
        $now ??= time();
        $recipients = array_diff_key(self::recipients($course, $kind, $teacherid), array_flip($skip));
        if (!$recipients) {
            return ['queued' => false, 'count' => 0, 'now' => 0, 'later' => 0, 'by' => 0];
        }
        if (!$usual || $kind === self::TEACHER) {
            if (count($recipients) > self::SEND_NOW) {
                // Everyone it is for when it runs, unless the sender left people out: then exactly these.
                self::queue(
                    $course,
                    $sender,
                    $kind,
                    $text,
                    $managers,
                    $teacherid,
                    $skip ? array_keys($recipients) : null,
                    0,
                    $now
                );
                return ['queued' => true, 'count' => count($recipients), 'now' => count($recipients), 'later' => 0, 'by' => 0];
            }
            $sent = self::deliver($course, $sender, $kind, $text, $managers, $recipients);
            return ['queued' => false, 'count' => $sent, 'now' => $sent, 'later' => 0, 'by' => 0];
        }
        $hours = \local_chronifycompliance\local\activehours::usual_hours(array_keys($recipients));
        $groups = [];
        $nowids = [];
        foreach (array_keys($recipients) as $userid) {
            if (isset($hours[$userid])) {
                $groups[\local_chronifycompliance\local\activehours::next_at($hours[$userid], $now)][] = $userid;
            } else {
                $nowids[] = $userid;
            }
        }
        $later = array_sum(array_map('count', $groups));
        $by = $groups ? max(array_keys($groups)) : 0;
        $logid = (int) $DB->insert_record(self::TABLE, ['courseid' => (int) $course->id, 'kind' => $kind, 'recipients' => 0,
            'managers' => 0, 'pending' => $later, 'lastsend' => $by, 'cancelled' => 0, 'timecreated' => $now]);
        if ($nowids) {
            if (count($nowids) > self::SEND_NOW) {
                self::queue($course, $sender, $kind, $text, $managers, 0, $nowids, $logid, $now);
            } else {
                self::deliver(
                    $course,
                    $sender,
                    $kind,
                    $text,
                    $managers,
                    array_intersect_key($recipients, array_flip($nowids)),
                    $logid
                );
            }
        }
        foreach ($groups as $time => $ids) {
            self::queue($course, $sender, $kind, $text, $managers, 0, $ids, $logid, $time, true);
        }
        return ['queued' => false, 'count' => count($recipients), 'now' => count($nowids), 'later' => $later, 'by' => $by];
    }

    /**
     * Queue the ad hoc task that sends the message, now or at a time.
     *
     * @param \stdClass $course
     * @param \stdClass $sender
     * @param string $kind
     * @param string $text
     * @param bool $managers
     * @param int $teacherid
     * @param int[]|null $userids Only these people, null for everyone it is for when it runs.
     * @param int $logid The message's log row, 0 to add one when it is sent.
     * @param int $time When to run.
     * @param bool $scheduled Whether these people wait for their usual time (counted as still to send).
     */
    private static function queue(
        \stdClass $course,
        \stdClass $sender,
        string $kind,
        string $text,
        bool $managers,
        int $teacherid,
        ?array $userids,
        int $logid,
        int $time,
        bool $scheduled = false
    ): void {
        $task = new \local_chronifycompliance\task\send_course_message();
        $task->set_custom_data(['courseid' => (int) $course->id, 'senderid' => (int) $sender->id, 'kind' => $kind,
            'text' => $text, 'managers' => $managers, 'teacherid' => $teacherid, 'userids' => $userids, 'logid' => $logid,
            'scheduled' => $scheduled]);
        $task->set_userid((int) $sender->id);
        $task->set_next_run_time($time);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Stop the messages of a log row still waiting for their usual time.
     *
     * @param int $logid
     * @param int $courseid
     * @return int People who will not get it.
     */
    public static function cancel(int $logid, int $courseid): int {
        global $DB;
        $log = $DB->get_record(self::TABLE, ['id' => $logid, 'courseid' => $courseid]);
        if (!$log) {
            return 0;
        }
        $cancelled = 0;
        $tasks = $DB->get_records('task_adhoc', ['classname' => '\\' . \local_chronifycompliance\task\send_course_message::class]);
        foreach ($tasks as $task) {
            $data = json_decode((string) $task->customdata, true);
            if ((int) ($data['logid'] ?? 0) === $logid && !empty($data['scheduled'])) {
                $cancelled += count((array) ($data['userids'] ?? []));
                $DB->delete_records('task_adhoc', ['id' => $task->id]);
            }
        }
        $DB->update_record(self::TABLE, ['id' => $logid, 'pending' => 0, 'cancelled' => (int) $log->cancelled + $cancelled]);
        return $cancelled;
    }

    /**
     * Deliver a message to each recipient, and the copies to managers; log the counts.
     *
     * @param \stdClass $course
     * @param \stdClass $sender
     * @param string $kind
     * @param string $text
     * @param bool $managers
     * @param \stdClass[] $recipients From recipients().
     * @param int $logid The message's log row to add the counts to, 0 to add a row.
     * @param int $waited People of this delivery who waited for their usual time (no longer still to send).
     * @return int Messages delivered to recipients.
     */
    public static function deliver(
        \stdClass $course,
        \stdClass $sender,
        string $kind,
        string $text,
        bool $managers,
        array $recipients,
        int $logid = 0,
        int $waited = 0
    ): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/message/lib.php');
        // Cleaned here again: a queued task's text is read back from the task's data.
        $text = self::prepare($text);
        $sent = 0;
        foreach ($recipients as $recipient) {
            if (self::post($course, $sender, $recipient->user, self::fill_html($text, $course, $recipient))) {
                $sent++;
            }
        }
        $copies = 0;
        if ($managers && $kind !== self::TEACHER) {
            foreach (self::managers(array_keys($recipients)) as $m) {
                $names = array_map(fn($id) => fullname($recipients[$id]->user), $m['userids']);
                $copy = \html_writer::tag('p', s(get_string('coursereport:msg:copy', 'local_chronifycompliance', (object) [
                    'names' => implode(', ', $names), 'sender' => fullname($sender)]))) .
                    self::fill_html($text, $course, reset($recipients));
                if (self::post($course, $sender, $m['manager'], $copy)) {
                    $copies++;
                }
            }
        }
        $log = $logid ? $DB->get_record(self::TABLE, ['id' => $logid]) : null;
        if ($log) {
            $DB->update_record(self::TABLE, ['id' => $log->id, 'recipients' => (int) $log->recipients + $sent,
                'managers' => (int) $log->managers + $copies, 'pending' => max(0, (int) $log->pending - $waited)]);
        } else {
            $DB->insert_record(self::TABLE, ['courseid' => (int) $course->id, 'kind' => $kind, 'recipients' => $sent,
                'managers' => $copies, 'timecreated' => time()]);
        }
        \local_chronifycompliance\event\course_message_sent::create([
            'context' => \context_course::instance($course->id),
            'other' => ['kind' => $kind, 'recipients' => $sent, 'managers' => $copies],
        ])->trigger();
        return $sent;
    }

    /**
     * One message from the sender: a Moodle™ message when the person accepts messages from them, a notification
     * otherwise.
     *
     * @param \stdClass $course
     * @param \stdClass $sender
     * @param \stdClass $to
     * @param string $html Cleaned and filled.
     * @return bool Whether it was sent.
     */
    private static function post(\stdClass $course, \stdClass $sender, \stdClass $to, string $html): bool {
        if ((int) $to->id === (int) $sender->id) {
            return false;
        }
        $text = \local_chronifycompliance\local\richtext::to_text($html);
        if (\core_message\api::can_send_message((int) $to->id, (int) $sender->id)) {
            return (bool) message_post_message($sender, $to, $html, FORMAT_HTML);
        }
        $message = new \core\message\message();
        $message->component = 'local_chronifycompliance';
        $message->name = 'coursemessage';
        $message->userfrom = $sender;
        $message->userto = $to;
        $message->courseid = (int) $course->id;
        $message->subject = get_string(
            'coursereport:msg:subject',
            'local_chronifycompliance',
            format_string($course->fullname, true, ['context' => \context_course::instance($course->id)])
        );
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = $html;
        $message->smallmessage = $text;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);
        $message->contexturlname = $message->subject;
        return (bool) message_send($message);
    }

    /**
     * Messages sent from the course report in a period, newest first.
     *
     * @param int $courseid
     * @param int $from
     * @return \stdClass[]
     */
    public static function sent(int $courseid, int $from): array {
        global $DB;
        return array_values($DB->get_records_select(
            self::TABLE,
            'courseid = :courseid AND timecreated >= :from',
            ['courseid' => $courseid, 'from' => $from],
            'timecreated DESC'
        ));
    }
}
