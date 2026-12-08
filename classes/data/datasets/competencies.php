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
 * Competencies: for every competency in a person's learning plans, whether they are proficient, in progress or not
 * started; plus competencies rated outside any plan. Then one row per competency. A snapshot of the learning plans,
 * read by id.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competencies extends row_dataset {
    /** @var string Ratings. */
    public const TABLE = 'local_chronifycompliance_ucomp';
    /** @var string Competencies. */
    public const TABLE_ITEM = 'local_chronifycompliance_citem';
    /** @var int Not started. */
    public const NOT_STARTED = 0;
    /** @var int In progress. */
    public const IN_PROGRESS = 1;
    /** @var int Proficient. */
    public const PROFICIENT = 2;

    /**
     * Dataset id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'competencies';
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
     * Competencies are not kept per course: nothing to delete with a course.
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
    }

    /**
     * Read learning plans (drafts left out) after the high water mark.
     *
     * @param int $after
     * @param int $limit
     * @return \stdClass[]
     */
    public function read(int $after, int $limit): array {
        global $DB;
        return array_values($DB->get_records_sql(
            "SELECT p.id AS rowkey, p.id, p.userid, p.templateid, p.status
               FROM {competency_plan} p
               JOIN {user} u ON u.id = p.userid AND u.deleted = 0
              WHERE p.id > :after AND p.status <> 0
           ORDER BY p.id",
            ['after' => $after],
            0,
            $limit
        ));
    }

    /**
     * State of a rating.
     *
     * @param \stdClass|null $rating With proficiency, grade and status (status may be missing).
     * @return int
     */
    public static function state(?\stdClass $rating): int {
        if (!$rating) {
            return self::NOT_STARTED;
        }
        if ((int) $rating->proficiency === 1) {
            return self::PROFICIENT;
        }
        if ($rating->grade !== null || (int) ($rating->status ?? 0) > 0) {
            return self::IN_PROGRESS;
        }
        return self::NOT_STARTED;
    }

    /**
     * Rows of a batch: the competencies of each plan with the person's rating.
     *
     * @param \stdClass[] $records
     * @return array
     */
    protected function to_rows(array $records): array {
        global $DB;
        $plans = array_column($records, null, 'id');
        [$insql, $params] = $DB->get_in_or_equal(array_keys($plans), SQL_PARAMS_NAMED);
        [$insql2, $params2] = $DB->get_in_or_equal(array_keys($plans), SQL_PARAMS_NAMED, 'pp');
        $comps = $DB->get_recordset_sql(
            "SELECT p.id AS planid, c.id AS competencyid, c.competencyframeworkid
               FROM {competency_plan} p
               JOIN {competency_templatecomp} tc ON tc.templateid = p.templateid
               JOIN {competency} c ON c.id = tc.competencyid
              WHERE p.id {$insql} AND p.templateid > 0
              UNION
             SELECT p.id AS planid, c.id AS competencyid, c.competencyframeworkid
               FROM {competency_plan} p
               JOIN {competency_plancomp} pc ON pc.planid = p.id
               JOIN {competency} c ON c.id = pc.competencyid
              WHERE p.id {$insql2} AND (p.templateid IS NULL OR p.templateid = 0)",
            $params + $params2
        );
        $wanted = [];
        foreach ($comps as $c) {
            $wanted[] = $c;
        }
        $comps->close();
        if (!$wanted) {
            return [];
        }
        $users = array_unique(array_column($records, 'userid'));
        [$usql, $uparams] = $DB->get_in_or_equal($users, SQL_PARAMS_NAMED);
        $ratings = [];
        foreach (
            $DB->get_records_select(
                'competency_usercomp',
                "userid {$usql}",
                $uparams,
                '',
                'id, userid, competencyid, proficiency, grade, status'
            ) as $r
        ) {
            $ratings[$r->userid . '-' . $r->competencyid] = $r;
        }
        $frozen = [];
        foreach (
            $DB->get_records_select(
                'competency_usercompplan',
                "planid {$insql}",
                $params,
                '',
                'id, planid, competencyid, proficiency, grade'
            ) as $r
        ) {
            $frozen[$r->planid . '-' . $r->competencyid] = $r;
        }
        $rows = [];
        foreach ($wanted as $c) {
            $plan = $plans[$c->planid];
            // A completed plan keeps the ratings it had when it was completed.
            $rating = (int) $plan->status === 2 ? ($frozen[$c->planid . '-' . $c->competencyid] ?? null)
                : ($ratings[$plan->userid . '-' . $c->competencyid] ?? null);
            $key = $plan->userid . '-' . $c->competencyid;
            $state = self::state($rating);
            if (isset($rows[$key]) && $rows[$key]['state'] >= $state) {
                continue;
            }
            $rows[$key] = ['userid' => (int) $plan->userid, 'competencyid' => (int) $c->competencyid,
                'frameworkid' => (int) $c->competencyframeworkid, 'templateid' => (int) $plan->templateid, 'state' => $state];
        }
        return [self::TABLE => array_values($rows)];
    }

    /**
     * Add ratings outside any plan, and one row per competency.
     */
    protected function finish_pass(): void {
        global $DB;
        $pass = ['pass' => $this->pass];
        $extra = $DB->get_recordset_sql(
            "SELECT uc.id, uc.userid, uc.competencyid, uc.proficiency, uc.grade, uc.status, c.competencyframeworkid
               FROM {competency_usercomp} uc
               JOIN {competency} c ON c.id = uc.competencyid
               JOIN {user} u ON u.id = uc.userid AND u.deleted = 0
              WHERE (uc.proficiency = 1 OR uc.grade IS NOT NULL)
                AND NOT EXISTS (SELECT 1 FROM {" . self::TABLE . "} t
                                 WHERE t.pass = :pass AND t.userid = uc.userid AND t.competencyid = uc.competencyid)",
            $pass
        );
        $rows = [];
        foreach ($extra as $r) {
            $rows[] = ['pass' => $this->pass, 'userid' => (int) $r->userid, 'competencyid' => (int) $r->competencyid,
                'frameworkid' => (int) $r->competencyframeworkid, 'templateid' => 0, 'state' => self::state($r)];
            if (count($rows) >= 1000) {
                $DB->insert_records(self::TABLE, $rows);
                $rows = [];
            }
        }
        $extra->close();
        $DB->insert_records(self::TABLE, $rows);

        $items = $DB->get_records_sql(
            "SELECT c.id, c.competencyframeworkid, c.shortname, f.shortname AS framework
               FROM {competency} c
               JOIN {competency_framework} f ON f.id = c.competencyframeworkid
              WHERE c.id IN (SELECT DISTINCT competencyid FROM {" . self::TABLE . "} WHERE pass = :pass)",
            $pass
        );
        $rows = [];
        foreach ($items as $item) {
            $rows[] = ['pass' => $this->pass, 'competencyid' => (int) $item->id,
                'frameworkid' => (int) $item->competencyframeworkid,
                'name' => \core_text::substr((string) $item->shortname, 0, 1333),
                'framework' => \core_text::substr((string) $item->framework, 0, 1333)];
        }
        $DB->insert_records(self::TABLE_ITEM, $rows);
    }

    /**
     * Share of proficient ratings today, in tenths of a percent, for the change over time.
     *
     * @return array
     */
    protected function get_pass_totals(): array {
        global $DB;
        $t = $DB->get_record_sql(
            "SELECT COUNT(1) AS n, COALESCE(SUM(CASE WHEN state = :p THEN 1 ELSE 0 END), 0) AS proficient
               FROM {" . self::TABLE . "} WHERE pass = :pass",
            ['pass' => $this->pass, 'p' => self::PROFICIENT]
        );
        return ['ratings' => (int) $t->n, 'proficient' => (int) $t->proficient];
    }

    /**
     * Highest key in the source.
     *
     * @return int|null
     */
    public function get_max_key(): ?int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(id) FROM {competency_plan}');
    }
}
