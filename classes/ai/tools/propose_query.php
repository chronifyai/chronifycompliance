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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\query;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;

/**
 * Tool: propose a query of Moodle's own tables when neither the plugin's data nor a prepared read can answer. The plugin
 * checks it first; the chat pauses on a card and runs it only after the person allows it once. Offered only to people
 * with the capability to allow AI queries; called any other way it reads nothing.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class propose_query extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'propose_query';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Last resort, when no other tool and no prepared_read can answer: write one SELECT of Moodle\'s own tables ' .
            'about one course. Name tables as {table} (allowed: ' . implode(', ', query::TABLES) . '), choose columns by ' .
            'name (no *), and use only the named parameters :courseid (required), :from, :to and :person, which the plugin ' .
            'fills in. Include userid in the columns when rows are about people. No LIMIT, comments, WITH, UNION, writes, ' .
            'functions that wait, or columns such as password or email. The person sees your question and the query and ' .
            'must allow it once.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_COURSES;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return [
            'question' => [self::TEXT, 'The read as a short question to the person, ending in a question mark, for example: ' .
                'Read quiz attempts in Fire safety since 1 November?', true],
            'explain' => [self::TEXT, 'One plain sentence: what each row is and for whom.', true],
            'sql' => [self::TEXT, 'The SELECT.', true],
            'course' => [self::INT, 'Course id, from find_course.', true, 'min' => 1],
            'person' => [self::INT, 'Person id for :person, from find_person.', false, 'min' => 1],
            'from' => [self::TEXT, 'First day for :from, YYYY-MM-DD.', false],
            'to' => [self::TEXT, 'Last day for :to, YYYY-MM-DD.', false],
        ];
    }

    /**
     * Only with the capability to allow AI queries.
     *
     * @param context $context
     * @return bool
     */
    public function allowed(context $context): bool {
        return parent::allowed($context) && has_capability(query::CAPABILITY, \context_system::instance(), $context->userid);
    }

    /**
     * Never reads by itself.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        return result::error('A query needs the person\'s permission, which only the chat can ask for.');
    }
}
