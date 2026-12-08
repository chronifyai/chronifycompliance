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
 * Forums: every forum post with its forum, course and author, and for posts that start a discussion how long the first
 * reply by someone else took. Then one row per forum, and each forum's figures for each report period (posts, starting
 * posts with no reply after 3 days, median time to the first reply, last post). A snapshot of the posts, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forums extends row_dataset {
    /** @var string Posts. */
    public const TABLE = 'local_chronifycompliance_fpost';
    /** @var string Forums. */
    public const TABLE_ITEM = 'local_chronifycompliance_fitem';
    /** @var string Figures per forum and period. */
    public const TABLE_FORUM = 'local_chronifycompliance_fforum';
    /** @var int Seconds after which a starting post with no reply counts as unanswered. */
    public const NO_REPLY = 3 * DAYSECS;
    /** @var string[] Forum types where replies are not expected. */
    public const NO_REPLY_EXPECTED = ['news'];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'forums';
    }

    /**
     * Tables and their person columns.
     *
     * @return array
     */
    protected function get_tables(): array {
        return [
            self::TABLE => ['user' => 'userid', 'others' => []],
            self::TABLE_ITEM => ['user' => null, 'others' => []],
            self::TABLE_FORUM => ['user' => null, 'others' => []],
        ];
    }

    /**
     * Course deleted: its posts and forums go (figures are per forum).
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
        global $DB;
        $forums = $DB->get_fieldset_select(self::TABLE_ITEM, 'forumid', 'courseid = :course', ['course' => $courseid]);
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
        $DB->delete_records(self::TABLE_ITEM, ['courseid' => $courseid]);
        foreach (array_chunk($forums, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select(self::TABLE_FORUM, "forumid {$insql}", $params);
        }
    }

    /**
     * Read posts after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT p.id AS rowkey, p.discussion, p.parent, p.userid, p.created, d.forum, d.course
                  FROM {forum_posts} p
                  JOIN {forum_discussions} d ON d.id = p.discussion
                 WHERE p.id > :after AND p.deleted = 0
              ORDER BY p.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Rows of a batch, with the first reply to each starting post.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $starts = array_filter($records, fn($r) => (int) $r->parent === 0);
        $replies = [];
        if ($starts) {
            [$insql, $params] = $DB->get_in_or_equal(array_column($starts, 'discussion'), SQL_PARAMS_NAMED);
            $rs = $DB->get_recordset_sql(
                "SELECT r.id, r.discussion, r.created
                   FROM {forum_posts} r
                   JOIN {forum_posts} s ON s.discussion = r.discussion AND s.parent = 0
                  WHERE r.discussion {$insql} AND r.parent > 0 AND r.deleted = 0 AND r.userid <> s.userid",
                $params
            );
            foreach ($rs as $r) {
                $replies[$r->discussion] = min($replies[$r->discussion] ?? PHP_INT_MAX, (int) $r->created);
            }
            $rs->close();
        }
        $rows = [];
        foreach ($records as $r) {
            $start = (int) $r->parent === 0;
            $first = $start && isset($replies[$r->discussion]) ? max(1, $replies[$r->discussion] - (int) $r->created) : 0;
            $rows[] = ['forumid' => (int) $r->forum, 'courseid' => (int) $r->course, 'discussionid' => (int) $r->discussion,
                'userid' => (int) $r->userid, 'isstart' => (int) $start, 'created' => (int) $r->created, 'replytime' => $first];
        }
        return [self::TABLE => $rows];
    }

    /**
     * One row per forum, and the figures of each forum for each report period.
     */
    protected function finish_pass(): void {
        global $DB;
        $items = $DB->get_records_sql(
            "SELECT f.id, f.course, f.name, f.type, cm.id AS cmid
               FROM {forum} f
               JOIN {modules} m ON m.name = 'forum'
               JOIN {course_modules} cm ON cm.module = m.id AND cm.instance = f.id"
        );
        $rows = [];
        foreach ($items as $f) {
            $rows[] = ['pass' => $this->pass, 'forumid' => (int) $f->id, 'cmid' => (int) $f->cmid, 'courseid' => (int) $f->course,
                'name' => \core_text::substr((string) $f->name, 0, 1333), 'type' => (string) $f->type];
        }
        $DB->insert_records(self::TABLE_ITEM, $rows);

        $now = time();
        $rows = [];
        foreach (\local_chronifycompliance\report\filters::PERIODS as $days) {
            $from = usergetmidnight($now - ($days - 1) * DAYSECS, \core_date::get_server_timezone());
            $params = ['pass' => $this->pass, 'from' => $from];
            $figures = $DB->get_records_sql(
                "SELECT p.forumid, COUNT(1) AS posts, MAX(p.created) AS lastpost,
                        COALESCE(SUM(CASE WHEN p.isstart = 1 AND p.replytime = 0 AND p.created < :old THEN 1 ELSE 0 END), 0)
                            AS noreply
                   FROM {" . self::TABLE . "} p
                  WHERE p.pass = :pass AND p.created >= :from
               GROUP BY p.forumid",
                $params + ['old' => $now - self::NO_REPLY]
            );
            $medians = [];
            $rs = $DB->get_recordset_sql(
                "SELECT p.id, p.forumid, p.replytime FROM {" . self::TABLE . "} p
                  WHERE p.pass = :pass AND p.created >= :from AND p.isstart = 1 AND p.replytime > 0
               ORDER BY p.forumid, p.replytime",
                $params
            );
            foreach ($rs as $r) {
                $medians[$r->forumid][] = (int) $r->replytime;
            }
            $rs->close();
            foreach ($figures as $f) {
                $times = $medians[$f->forumid] ?? [];
                $rows[] = ['pass' => $this->pass, 'forumid' => (int) $f->forumid, 'period' => $days, 'posts' => (int) $f->posts,
                    'noreply' => ($items[$f->forumid]->type ?? '') === 'news' ? 0 : (int) $f->noreply,
                    'medianreply' => $times ? (int) round(completiontime::quantile($times, .5)) : 0,
                    'lastpost' => (int) $f->lastpost];
            }
        }
        $DB->insert_records(self::TABLE_FORUM, $rows);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {forum_posts}');
    }
}
