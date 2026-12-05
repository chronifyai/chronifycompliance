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
 * @copyright  2026 Sebale {@link https://sebale.net}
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
    /** @var int Recipients sent at once; more go to a background task. */
    public const SEND_NOW = 50;
    /** @var int Longest message, in characters. */
    public const MAX_LENGTH = 5000;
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
                $rows[$userid] = (object) ['progress' => $l->progress, 'due' => $l->due, 'waiting' => 0];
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
        $date = get_string('strftimedate', 'langconfig');
        return strtr($text, [
            '{firstname}' => $recipient->user->firstname,
            '{fullname}' => fullname($recipient->user),
            '{progress}' => $recipient->progress . '%',
            '{due}' => $recipient->due ? userdate($recipient->due, $date) : '',
            '{waiting}' => (string) $recipient->waiting,
            '{coursename}' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
            '{courselink}' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            '{gradinglink}' => (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id,
                'tab' => 'assessment']))->out(false),
        ]);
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
     * Send a prepared message now, or queue it for a background task when it goes to many people.
     *
     * @param \stdClass $course
     * @param \stdClass $sender
     * @param string $kind
     * @param string $text Edited text with placeholders.
     * @param bool $managers Also send a copy to each person's manager.
     * @param int $teacherid For teachers: one teacher, 0 for all with work waiting.
     * @return array queued (bool), count (recipients).
     */
    public static function send(
        \stdClass $course,
        \stdClass $sender,
        string $kind,
        string $text,
        bool $managers,
        int $teacherid = 0
    ): array {
        $recipients = self::recipients($course, $kind, $teacherid);
        if (count($recipients) > self::SEND_NOW) {
            $task = new \local_chronifycompliance\task\send_course_message();
            $task->set_custom_data(['courseid' => (int) $course->id, 'senderid' => (int) $sender->id, 'kind' => $kind,
                'text' => $text, 'managers' => $managers, 'teacherid' => $teacherid]);
            $task->set_userid((int) $sender->id);
            \core\task\manager::queue_adhoc_task($task);
            return ['queued' => true, 'count' => count($recipients)];
        }
        $sent = self::deliver($course, $sender, $kind, $text, $managers, $recipients);
        return ['queued' => false, 'count' => $sent];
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
     * @return int Messages delivered to recipients.
     */
    public static function deliver(
        \stdClass $course,
        \stdClass $sender,
        string $kind,
        string $text,
        bool $managers,
        array $recipients
    ): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/message/lib.php');
        $text = \core_text::substr(trim($text), 0, self::MAX_LENGTH);
        $sent = 0;
        foreach ($recipients as $recipient) {
            if (self::post($course, $sender, $recipient->user, self::fill($text, $course, $recipient))) {
                $sent++;
            }
        }
        $copies = 0;
        if ($managers && $kind !== self::TEACHER) {
            foreach (self::managers(array_keys($recipients)) as $m) {
                $names = array_map(fn($id) => fullname($recipients[$id]->user), $m['userids']);
                $copy = get_string('coursereport:msg:copy', 'local_chronifycompliance', (object) ['names' => implode(', ', $names),
                    'sender' => fullname($sender)]) . "\n\n" . self::fill($text, $course, reset($recipients));
                if (self::post($course, $sender, $m['manager'], $copy)) {
                    $copies++;
                }
            }
        }
        $DB->insert_record(self::TABLE, ['courseid' => (int) $course->id, 'kind' => $kind, 'recipients' => $sent,
            'managers' => $copies, 'timecreated' => time()]);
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
     * @param string $text
     * @return bool Whether it was sent.
     */
    private static function post(\stdClass $course, \stdClass $sender, \stdClass $to, string $text): bool {
        if ((int) $to->id === (int) $sender->id) {
            return false;
        }
        if (\core_message\api::can_send_message((int) $to->id, (int) $sender->id)) {
            return (bool) message_post_message($sender, $to, $text, FORMAT_PLAIN);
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
        $message->fullmessagehtml = text_to_html(s($text), false, false, true);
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
