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

namespace local_chronifycompliance\data\datasets;

use local_chronifycompliance\data\row_dataset;

/**
 * Messages: how many messages each person sent each day in the last year, counted per course they share with the
 * person they wrote to and per kind (learner to learner, learner to teacher, teacher to learner, group conversation),
 * and how many were not read within 7 days. Counts only: what a message says is never read. A snapshot of the
 * messages of the last 365 days, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class messages extends row_dataset {
    /** @var string Counts per day, course, sender and kind. */
    public const TABLE = 'local_chronifycompliance_msgfact';
    /** @var string Figures per course, period and kind. */
    public const TABLE_COURSE = 'local_chronifycompliance_msgcourse';
    /** @var int Learner to learner. */
    public const LEARNER_LEARNER = 1;
    /** @var int Learner to teacher. */
    public const LEARNER_TEACHER = 2;
    /** @var int Teacher to learner. */
    public const TEACHER_LEARNER = 3;
    /** @var int Group conversation. */
    public const GROUP = 4;
    /** @var int Days of messages kept. */
    public const DAYS = 365;
    /** @var int Days after which a message not read counts as unread. */
    public const UNREAD_DAYS = 7;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'messages';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_COURSE => ['user' => null, 'others' => []],
        ];
    }

    /**
     * First message id to read: the last 365 days only.
     *
     * @return int
     */
    public function get_start(): int {
        global $DB;
        $first = $DB->get_field_sql(
            'SELECT MIN(id) FROM {messages} WHERE timecreated >= :since',
            ['since' => time() - self::DAYS * DAYSECS]
        );
        return $first ? (int) $first - 1 : (int) $DB->get_field_sql('SELECT MAX(id) FROM {messages}');
    }

    /**
     * Read messages after the high water mark: who sent them, when, and the kind of conversation. Never their text.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT m.id AS rowkey, m.id, m.useridfrom, m.conversationid, m.timecreated, c.type, c.itemtype, c.itemid
                  FROM {messages} m
                  JOIN {message_conversations} c ON c.id = m.conversationid
                 WHERE m.id > :after AND c.type IN (1, 2) AND m.useridfrom > 0
              ORDER BY m.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Courses of each person, and whether they teach there.
     *
     * @param int[] $userids
     * @return array [user id => [course id => true]], [user id => [course id => true]] for teaching
     */
    private static function courses(array $userids): array {
        global $DB;
        $courses = [];
        $teaching = [];
        foreach (array_chunk($userids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $rs = $DB->get_recordset_sql(
                "SELECT DISTINCT ue.userid, e.courseid
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE ue.userid {$insql}",
                $params
            );
            foreach ($rs as $r) {
                $courses[(int) $r->userid][(int) $r->courseid] = true;
            }
            $rs->close();
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $rs = $DB->get_recordset_sql(
                "SELECT DISTINCT ra.userid, ctx.instanceid AS courseid
                   FROM {role_assignments} ra
                   JOIN {role} r ON r.id = ra.roleid AND r.archetype IN ('editingteacher', 'teacher')
                   JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                  WHERE ra.userid {$insql}",
                $params + ['level' => CONTEXT_COURSE]
            );
            foreach ($rs as $r) {
                $teaching[(int) $r->userid][(int) $r->courseid] = true;
            }
            $rs->close();
        }
        return [$courses, $teaching];
    }

    /**
     * Course and kind of a private message: a course both people share (one where either teaches first), and who
     * teaches there.
     *
     * @param int $from
     * @param int $to
     * @param array $courses
     * @param array $teaching
     * @return int[] [course id, kind]
     */
    public static function attribute(int $from, int $to, array $courses, array $teaching): array {
        $shared = array_keys(array_intersect_key($courses[$from] ?? [], $courses[$to] ?? []));
        sort($shared);
        foreach ($shared as $courseid) {
            if (isset($teaching[$from][$courseid]) && !isset($teaching[$to][$courseid])) {
                return [$courseid, self::TEACHER_LEARNER];
            }
            if (isset($teaching[$to][$courseid]) && !isset($teaching[$from][$courseid])) {
                return [$courseid, self::LEARNER_TEACHER];
            }
        }
        return [$shared[0] ?? 0, self::LEARNER_LEARNER];
    }

    /**
     * Rows of a batch: counts per day, course, sender and kind.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $conversations = array_unique(array_column($records, 'conversationid'));
        [$insql, $params] = $DB->get_in_or_equal($conversations, SQL_PARAMS_NAMED);
        $members = [];
        $rs = $DB->get_recordset_select(
            'message_conversation_members',
            "conversationid {$insql}",
            $params,
            '',
            'id, conversationid, userid'
        );
        foreach ($rs as $m) {
            $members[(int) $m->conversationid][] = (int) $m->userid;
        }
        $rs->close();
        [$insql, $params] = $DB->get_in_or_equal(array_column($records, 'id'), SQL_PARAMS_NAMED);
        $read = [];
        $rs = $DB->get_recordset_select(
            'message_user_actions',
            "messageid {$insql} AND action = 1",
            $params,
            '',
            'id, messageid, userid, timecreated'
        );
        foreach ($rs as $a) {
            $read[$a->messageid . '-' . $a->userid] = (int) $a->timecreated;
        }
        $rs->close();
        $groups = array_unique(array_map(fn($r) => (int) $r->itemid, array_filter(
            $records,
            fn($r) => (int) $r->type === 2 && $r->itemtype === 'groups'
        )));
        $groupcourses = $groups ? $DB->get_records_list('groups', 'id', $groups, '', 'id, courseid') : [];
        $users = [];
        foreach ($records as $r) {
            if ((int) $r->type === 1) {
                $users[(int) $r->useridfrom] = true;
                foreach ($members[(int) $r->conversationid] ?? [] as $userid) {
                    $users[$userid] = true;
                }
            }
        }
        [$courses, $teaching] = self::courses(array_keys($users));
        $tz = \core_date::get_server_timezone();
        $old = time() - self::UNREAD_DAYS * DAYSECS;
        $facts = [];
        foreach ($records as $r) {
            $from = (int) $r->useridfrom;
            $time = (int) $r->timecreated;
            $older = 0;
            $unread = 0;
            if ((int) $r->type === 2) {
                $courseid = (int) ($groupcourses[(int) $r->itemid]->courseid ?? 0);
                $kind = self::GROUP;
            } else {
                $to = current(array_diff($members[(int) $r->conversationid] ?? [], [$from]));
                if (!$to) {
                    continue;
                }
                [$courseid, $kind] = self::attribute($from, (int) $to, $courses, $teaching);
                if ($time < $old) {
                    $older = 1;
                    $seen = $read[$r->id . '-' . $to] ?? 0;
                    $unread = (int) (!$seen || $seen > $time + self::UNREAD_DAYS * DAYSECS);
                }
            }
            $day = usergetmidnight($time, $tz);
            $key = "{$day}-{$courseid}-{$from}-{$kind}";
            $facts[$key] = $facts[$key] ?? ['day' => $day, 'courseid' => $courseid, 'userid' => $from, 'kind' => $kind,
                'messages' => 0, 'older' => 0, 'unread' => 0];
            $facts[$key]['messages']++;
            $facts[$key]['older'] += $older;
            $facts[$key]['unread'] += $unread;
        }
        return [self::TABLE => array_values($facts)];
    }

    /**
     * Figures of each course with messages for each report period, for every kind together and for each kind.
     */
    protected function finish_pass(): void {
        global $DB;
        $now = time();
        $rows = [];
        foreach (\local_chronifycompliance\report\filters::PERIODS as $days) {
            $from = usergetmidnight($now - ($days - 1) * DAYSECS, \core_date::get_server_timezone());
            $params = ['pass' => $this->pass, 'from' => $from, 'teacher' => self::LEARNER_TEACHER];
            foreach (['0', 'f.kind'] as $kind) {
                $group = $kind === '0' ? 'f.courseid' : 'f.courseid, f.kind';
                $figures = $DB->get_recordset_sql(
                    "SELECT {$group}, {$kind} AS kindvalue, SUM(f.messages) AS messages, COUNT(DISTINCT f.userid) AS people,
                            SUM(CASE WHEN f.kind = :teacher THEN f.messages ELSE 0 END) AS toteacher,
                            SUM(f.older) AS older, SUM(f.unread) AS unread
                       FROM {" . self::TABLE . "} f
                      WHERE f.pass = :pass AND f.courseid > 0 AND f.day >= :from
                   GROUP BY {$group}",
                    $params
                );
                foreach ($figures as $f) {
                    $rows[] = ['pass' => $this->pass, 'courseid' => (int) $f->courseid, 'period' => $days,
                        'kind' => (int) $f->kindvalue, 'messages' => (int) $f->messages, 'people' => (int) $f->people,
                        'toteacher' => (int) $f->toteacher, 'older' => (int) $f->older, 'unread' => (int) $f->unread];
                    if (count($rows) >= 1000) {
                        $DB->insert_records(self::TABLE_COURSE, $rows);
                        $rows = [];
                    }
                }
                $figures->close();
            }
        }
        $DB->insert_records(self::TABLE_COURSE, $rows);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {messages}');
    }
}
