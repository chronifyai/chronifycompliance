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
 * Badges: every badge earned, then one row per badge with its type, whether it can be earned, what earns it, and how
 * often and when it was last earned. A snapshot of the issued badges, read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class badges extends row_dataset {
    /** @var string Badges earned. */
    public const TABLE = 'local_chronifycompliance_bissue';
    /** @var string Badges. */
    public const TABLE_ITEM = 'local_chronifycompliance_bitem';
    /** @var int[] Badge statuses people can earn (active, active and locked). */
    public const ACTIVE = [1, 3];

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'badges';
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
        ];
    }

    /**
     * Read badges earned after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        $sql = "SELECT bi.id AS rowkey, bi.badgeid, bi.userid, bi.dateissued, b.type, b.courseid
                  FROM {badge_issued} bi
                  JOIN {badge} b ON b.id = bi.badgeid
                  JOIN {user} u ON u.id = bi.userid AND u.deleted = 0
                 WHERE bi.id > :after
              ORDER BY bi.id";
        return array_values($DB->get_records_sql($sql, ['after' => $after], 0, $limit));
    }

    /**
     * Rows of a batch.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        $rows = [];
        foreach ($records as $r) {
            $rows[] = ['badgeid' => (int) $r->badgeid, 'userid' => (int) $r->userid, 'courseid' => (int) $r->courseid,
                'type' => (int) $r->type, 'dateissued' => (int) $r->dateissued];
        }
        return [self::TABLE => $rows];
    }

    /**
     * What earns a badge, in a few words.
     *
     * @param \stdClass[] $criteria Criteria rows of the badge with type and the number of their parameters.
     * @return string
     */
    public static function criteria_text(array $criteria): string {
        $component = 'local_chronifycompliance';
        $parts = [];
        foreach ($criteria as $c) {
            $type = (int) $c->criteriatype;
            $n = (int) $c->params;
            $key = match ($type) {
                1 => 'activities', 2 => 'manual', 4 => 'course', 5 => 'courses', 6 => 'profile', 7 => 'badges',
                8 => 'cohort', 9 => 'competencies', default => null,
            };
            if ($key !== null) {
                $parts[] = get_string('report:badges:criteria:' . $key, $component, max(1, $n));
            }
        }
        return $parts ? implode('; ', $parts) : get_string('report:badges:criteria:none', $component);
    }

    /**
     * One row per badge.
     */
    protected function finish_pass(): void {
        global $DB;
        $counts = $DB->get_records_sql(
            "SELECT badgeid, COUNT(1) AS issued, MAX(dateissued) AS lastissued
               FROM {" . self::TABLE . "} WHERE pass = :pass GROUP BY badgeid",
            ['pass' => $this->pass]
        );
        $criteria = [];
        $rs = $DB->get_recordset_sql(
            "SELECT c.id, c.badgeid, c.criteriatype, COUNT(p.id) AS params
               FROM {badge_criteria} c
          LEFT JOIN {badge_criteria_param} p ON p.critid = c.id
              WHERE c.criteriatype <> 0
           GROUP BY c.id, c.badgeid, c.criteriatype"
        );
        foreach ($rs as $c) {
            $criteria[(int) $c->badgeid][] = $c;
        }
        $rs->close();
        $rows = [];
        $badges = $DB->get_recordset('badge', null, 'id', 'id, name, type, courseid, status');
        foreach ($badges as $badge) {
            if ((int) $badge->status === 4) {
                // Archived badges are kept for the people who earned them only.
                continue;
            }
            $count = $counts[$badge->id] ?? null;
            $rows[] = ['pass' => $this->pass, 'badgeid' => (int) $badge->id,
                'name' => \core_text::substr((string) $badge->name, 0, 1333), 'type' => (int) $badge->type,
                'courseid' => (int) $badge->courseid, 'active' => (int) in_array((int) $badge->status, self::ACTIVE, true),
                'criteria' => \core_text::substr(self::criteria_text($criteria[(int) $badge->id] ?? []), 0, 1333),
                'issued' => $count ? (int) $count->issued : 0, 'lastissued' => $count ? (int) $count->lastissued : 0];
        }
        $badges->close();
        $DB->insert_records(self::TABLE_ITEM, $rows);
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {badge_issued}');
    }
}
