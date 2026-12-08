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

namespace local_chronifycompliance\data;

/**
 * A snapshot dataset that copies source rows into plugin tables, one pass at a time: each refresh reads the source in
 * batches by id, writes rows tagged with the pass, and drops older passes when the pass is complete. Reports read the
 * last complete pass only.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class row_dataset extends dataset {
    /**
     * Tables of the dataset, with the person columns of each (user id columns, deleted with the person; other person
     * columns, such as a grader, set to 0).
     *
     * @return array Table => ['user' => column or null, 'others' => columns].
     */
    abstract protected function get_tables(): array;

    /**
     * Rows to write for a batch of source records.
     *
     * @param \stdClass[] $records
     * @return array Table => rows (arrays without pass).
     */
    abstract protected function to_rows(array $records): array;

    /**
     * Read the whole source on each refresh.
     *
     * @return bool
     */
    public function is_snapshot(): bool {
        return true;
    }

    /**
     * Write a batch into the current pass.
     *
     * @param \stdClass[] $rows
     */
    public function store(array $rows): void {
        global $DB;
        foreach ($this->to_rows($rows) as $table => $list) {
            if ($list) {
                $DB->insert_records($table, array_map(fn($r) => $r + ['pass' => $this->pass], $list));
            }
        }
    }

    /**
     * Pass complete: anything computed on the whole pass, then drop older passes and record the day's totals.
     */
    public function end_pass(): void {
        $this->finish_pass();
        $this->delete_old_passes(array_keys($this->get_tables()));
        $this->set_totals(self::day_of(), $this->get_pass_totals());
    }

    /**
     * Work on the whole pass before older passes go (for example per item summaries).
     */
    protected function finish_pass(): void {
    }

    /**
     * Site totals of the pass, kept per day for the change on the period before.
     *
     * @return array Metric => value.
     */
    protected function get_pass_totals(): array {
        return [];
    }

    /**
     * Delete everything stored.
     */
    public function purge(): void {
        global $DB;
        foreach (array_keys($this->get_tables()) as $table) {
            $DB->delete_records($table);
        }
    }

    /**
     * Course deleted.
     *
     * @param int $courseid
     */
    public function delete_course(int $courseid): void {
        global $DB;
        foreach (array_keys($this->get_tables()) as $table) {
            $DB->delete_records($table, ['courseid' => $courseid]);
        }
    }

    /**
     * Person deleted: their own rows go, and they are no longer named as a grader or teacher.
     *
     * @param int $userid
     */
    public function delete_user(int $userid): void {
        global $DB;
        foreach ($this->get_tables() as $table => $columns) {
            if (!empty($columns['user'])) {
                $DB->delete_records($table, [$columns['user'] => $userid]);
            }
            foreach ($columns['others'] ?? [] as $column) {
                $DB->set_field($table, $column, 0, [$column => $userid]);
            }
        }
    }

    /**
     * Last complete pass of this dataset.
     *
     * @return int
     */
    public function get_pass(): int {
        return self::get_complete_pass($this->get_id());
    }
}
