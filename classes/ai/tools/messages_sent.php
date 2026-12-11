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
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;

/**
 * Tool: reminders and notifications sent: kinds, counts and days only.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class messages_sent extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'messages_sent';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Messages the plugin sent: prepared messages per course (kind, how many people, how many still  ' .
            'waiting to go at their usual hour, cancelled) and nudge sequences (people in each sequence now). For  ' .
            'people who see the whole site, also the notifications sent in the last 30 days by notification.  ' .
            'Counts and days only; the text of messages is not kept.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_MESSAGES;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['days' => [self::INT, 'Days back, 1 to 365. Default 30.', false, 'min' => 1, 'max' => 365]] + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        [$csql, $params] = $context->scope->course_sql('m.courseid');
        if (!$context->scope->site && !$context->scope->covers_courses()) {
            return result::unavailable();
        }
        $since = $context->now - ($args['days'] ?? 30) * DAYSECS;
        $records = $DB->get_records_sql(
            "SELECT m.id, m.courseid, m.kind, m.recipients, m.pending, m.cancelled, m.timecreated, c.fullname
               FROM {local_chronifycompliance_msglog} m JOIN {course} c ON c.id = m.courseid
              WHERE m.timecreated >= :since AND {$csql} ORDER BY m.timecreated DESC",
            $params + ['since' => $since],
            0,
            1000
        );
        $rows = [];
        foreach ($records as $m) {
            $rows[] = ['day' => self::day((int) $m->timecreated), 'course' => format_string($m->fullname),
                'kind' => (string) $m->kind,
                'people' => (int) $m->recipients, 'waiting_to_send' => (int) $m->pending, 'cancelled' => (int) $m->cancelled];
        }
        $r = (new result())->page($rows, $args);
        [$ssql, $sparams] = $context->scope->course_sql('s.courseid');
        $r->figures = ['prepared_messages' => count($rows), 'people_messaged' => array_sum(array_column($rows, 'people')),
            'people_in_nudge_sequences' => (int) $DB->count_records_sql(
                "SELECT COUNT(1) FROM {local_chronifycompliance_seqin} s WHERE s.timestopped = 0 AND {$ssql}",
                $sparams
            )];
        if ($context->scope->site) {
            $sent = $DB->get_records_sql(
                "SELECT notification, SUM(sent) AS sent FROM {local_chronifycompliance_nlog}
                  WHERE timecreated >= :since GROUP BY notification ORDER BY SUM(sent) DESC",
                ['since' => $since]
            );
            $r->figures['notifications_sent'] = array_map(fn($n) => (int) $n->sent, array_column(
                array_values($sent),
                null,
                'notification'
            ));
        }
        $r->source(get_string('nav:notifications', 'local_chronifycompliance'), context::url('notifications.php'));
        return $r;
    }
}
