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

namespace local_chronifycompliance\warn;

use local_chronifycompliance\local\scope;

/**
 * Advisors of people: whoever holds the advisor capability in the person's user context (as the Moodle mentor role
 * is given), or shares an advisor cohort with them. Lists for advisors are sent through prepared messages from the
 * administrator's own account.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class advisors {
    /** @var string Capability that makes an advisor. */
    public const CAPABILITY = 'local/chronifycompliance:viewadvisees';
    /** @var string Kind of prepared message in the message log. */
    public const KIND = 'advisor';

    /**
     * The advisors of some people.
     *
     * @param int[] $userids
     * @return array Person id => advisor user records (id and names)
     */
    public static function for_users(array $userids): array {
        global $DB;
        $out = [];
        if (!$userids) {
            return $out;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'au');
        $pairs = $DB->get_records_sql(
            "SELECT DISTINCT " . $DB->sql_concat('ctx.instanceid', "'-'", 'ra.userid') . " AS pairkey,
                    ctx.instanceid AS person, ra.userid AS advisor
               FROM {role_assignments} ra
               JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
               JOIN {role_capabilities} rc ON rc.roleid = ra.roleid AND rc.capability = :cap AND rc.permission = :allow
              WHERE ctx.instanceid {$insql}",
            $params + ['level' => CONTEXT_USER, 'cap' => self::CAPABILITY, 'allow' => CAP_ALLOW]
        );
        $map = [];
        foreach ($pairs as $pair) {
            $map[(int) $pair->person][(int) $pair->advisor] = true;
        }
        $cohorts = scope::advisor_cohorts();
        if ($cohorts) {
            [$cinsql, $cparams] = $DB->get_in_or_equal($cohorts, SQL_PARAMS_NAMED, 'ac');
            [$uinsql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'acu');
            $shared = $DB->get_recordset_sql(
                "SELECT a.cohortid, a.userid AS person, b.userid AS member
                   FROM {cohort_members} a
                   JOIN {cohort_members} b ON b.cohortid = a.cohortid AND b.userid <> a.userid
                  WHERE a.cohortid {$cinsql} AND a.userid {$uinsql}",
                $cparams + $uparams
            );
            $system = \context_system::instance();
            $isadvisor = [];
            foreach ($shared as $row) {
                $member = (int) $row->member;
                $isadvisor[$member] ??= has_capability(self::CAPABILITY, $system, $member);
                if ($isadvisor[$member]) {
                    $map[(int) $row->person][$member] = true;
                }
            }
            $shared->close();
        }
        $ids = [];
        foreach ($map as $advisors) {
            $ids += $advisors;
        }
        $users = $ids ? $DB->get_records_list('user', 'id', array_keys($ids), '', 'id, ' . implode(
            ', ',
            \core_user\fields::get_name_fields()
        ) . ', email, deleted, suspended') : [];
        foreach ($map as $person => $advisors) {
            foreach (array_keys($advisors) as $advisor) {
                if (isset($users[$advisor]) && !$users[$advisor]->deleted) {
                    $out[$person][] = $users[$advisor];
                }
            }
        }
        return $out;
    }

    /**
     * Group people by advisor.
     *
     * @param array[] $rows From measures::people(), with names: userid, name, courses (names)
     * @return array Advisor id => [advisor, rows]
     */
    public static function by_advisor(array $rows): array {
        $advisors = self::for_users(array_column($rows, 'userid'));
        $out = [];
        foreach ($rows as $row) {
            foreach ($advisors[$row['userid']] ?? [] as $advisor) {
                $out[(int) $advisor->id]['advisor'] = $advisor;
                $out[(int) $advisor->id]['rows'][] = $row;
            }
        }
        return $out;
    }

    /**
     * Send each advisor their part of a list, from the sender's account: a Moodle message when they accept messages
     * from the sender, a notification otherwise. Only the kind, counts and date are logged.
     *
     * @param array $grouped From by_advisor().
     * @param \stdClass $sender
     * @param string $title What the list is, for example the dashboard's name and measure.
     * @return int Advisors sent to.
     */
    public static function send(array $grouped, \stdClass $sender, string $title): int {
        global $DB;
        $sent = 0;
        foreach ($grouped as $advisorid => $group) {
            if ($advisorid === (int) $sender->id) {
                continue;
            }
            $lines = [];
            foreach ($group['rows'] as $row) {
                $lines[] = '- ' . $row['name'] . ($row['courses'] ? ': ' . implode(', ', $row['courses']) : '');
            }
            $text = get_string('warn:advisors:text', 'local_chronifycompliance', (object) [
                'name' => fullname($group['advisor']), 'title' => $title, 'count' => count($lines),
                'list' => implode("\n", $lines), 'sender' => fullname($sender)]);
            if (self::post($sender, $group['advisor'], $title, $text)) {
                $sent++;
            }
        }
        $DB->insert_record(\local_chronifycompliance\course\message::TABLE, ['courseid' => 0, 'kind' => self::KIND,
            'recipients' => $sent, 'managers' => 0, 'timecreated' => time()]);
        \local_chronifycompliance\event\course_message_sent::create([
            'context' => \context_system::instance(),
            'other' => ['kind' => self::KIND, 'recipients' => $sent, 'managers' => 0],
        ])->trigger();
        return $sent;
    }

    /**
     * One message from the sender.
     *
     * @param \stdClass $sender
     * @param \stdClass $to
     * @param string $subject
     * @param string $text
     * @return bool
     */
    private static function post(\stdClass $sender, \stdClass $to, string $subject, string $text): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/message/lib.php');
        $to = $DB->get_record('user', ['id' => $to->id, 'deleted' => 0]);
        if (!$to) {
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
        $message->courseid = SITEID;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text), false, false, true);
        $message->smallmessage = $subject;
        $message->notification = 1;
        return (bool) message_send($message);
    }
}
