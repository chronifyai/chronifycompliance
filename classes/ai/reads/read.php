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

namespace local_chronifycompliance\ai\reads;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;

/**
 * A prepared read: one fixed, safe query of Moodle's own tables that Chronify may ask for when the plugin's tables cannot
 * answer. It runs only after the person allows it once, within their scope, read only, at most MAX_ROWS rows.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class read {
    /** @var int Most rows read. */
    public const MAX_ROWS = 1000;
    /** @var string Component. */
    protected const C = 'local_chronifycompliance';

    /**
     * Id, as the model names it.
     *
     * @return string
     */
    abstract public function id(): string;

    /**
     * What it reads, for the model.
     *
     * @return string
     */
    abstract public function description(): string;

    /**
     * The card's question, for example: Read the grade book for Fire safety?
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    abstract public function title(array $args, context $context): string;

    /**
     * Why the plugin's own data is not enough, for the card.
     *
     * @return string
     */
    public function why(): string {
        return get_string('ai:read:' . $this->id() . ':why', self::C);
    }

    /**
     * The query: SQL and parameters, without the row limit.
     *
     * @param array $args
     * @param context $context
     * @return array [select sql, count sql, params]
     */
    abstract protected function sql(array $args, context $context): array;

    /**
     * One row for the model.
     *
     * @param \stdClass $record
     * @param context $context
     * @return array
     */
    abstract protected function row(\stdClass $record, context $context): array;

    /**
     * Whether the read needs from and to dates.
     *
     * @return bool
     */
    public function needs_dates(): bool {
        return false;
    }

    /**
     * Check the arguments against the person's scope; the course must be theirs to see.
     *
     * @param array $args course, person, from, to
     * @param context $context
     * @return array The arguments, with from and to as times.
     * @throws \local_chronifycompliance\ai\unavailable Outside their scope.
     * @throws \invalid_parameter_exception When something is missing.
     */
    public function check(array $args, context $context): array {
        if (empty($args['course'])) {
            throw new \invalid_parameter_exception('course is needed.');
        }
        $context->course((int) $args['course']);
        if (!empty($args['person'])) {
            $context->person((int) $args['person']);
        }
        foreach (['from', 'to'] as $key) {
            if (!empty($args[$key])) {
                $time = strtotime((string) $args[$key] . ($key === 'to' ? ' 23:59:59' : ' 00:00:00'));
                if ($time === false) {
                    throw new \invalid_parameter_exception($key . ' must be a date like 2026-11-01.');
                }
                $args[$key] = $time;
            }
        }
        if ($this->needs_dates() && empty($args['from'])) {
            throw new \invalid_parameter_exception('from is needed.');
        }
        $args['from'] = (int) ($args['from'] ?? 0);
        $args['to'] = (int) ($args['to'] ?? $context->now);
        return $args;
    }

    /**
     * Rows it would read, for the card.
     *
     * @param array $args Checked.
     * @param context $context
     * @return int
     */
    public function estimate(array $args, context $context): int {
        global $DB;
        [, $count, $params] = $this->sql($args, $context);
        return (int) $DB->count_records_sql($count, $params);
    }

    /**
     * Read, within the person's scope: people they may not see are left out.
     *
     * @param array $args Checked.
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        [$select, , $params] = $this->sql($args, $context);
        $rows = [];
        $read = 0;
        foreach ($DB->get_recordset_sql($select, $params, 0, self::MAX_ROWS) as $record) {
            $read++;
            if (isset($record->userid) && !$context->scope->site && !$context->scope->allows_user((int) $record->userid)) {
                continue;
            }
            $rows[] = $this->row($record, $context);
        }
        $r = (new result())->page($rows, ['limit' => result::MAX_ROWS]);
        $r->figures = ['rows_read' => $read, 'rows' => count($rows), 'limit_reached' => $read >= self::MAX_ROWS];
        $r->notes[] = 'Read from Moodle\'s own tables after the person allowed it once.';
        $r->dataof = $context->now;
        $r->source(get_string('ai:read:' . $this->id() . ':source', self::C), context::url(
            'course.php',
            ['id' => (int) $args['course']]
        ));
        return $r;
    }

    /**
     * The course's name.
     *
     * @param array $args
     * @param context $context
     * @return string
     */
    protected static function course(array $args, context $context): string {
        return context::course_name($context->course((int) $args['course']));
    }

    /**
     * A day, as the model reads it.
     *
     * @param int $time
     * @return string|null
     */
    protected static function day(int $time): ?string {
        return $time ? date('Y-m-d', $time) : null;
    }
}
