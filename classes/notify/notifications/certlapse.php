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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\notify\item;

/**
 * Certificate lapses soon: 30 days before a completion or certificate expires, to its holder. Once.
 * Variant Your training is open again: the day a course was opened again for renewal (Reset when due or Reset now).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class certlapse extends learner_base {
    /** @var int Days before it lapses. */
    public const DAYS = 30;
    /** @var string The Your training is open again variant. */
    public const OPEN = 'open';

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'certlapse';
    }

    /**
     * Daily.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'duedate', 'link'];
    }

    /**
     * Certificates lapsing within 30 days.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_cert',
            'pass = :pass AND expires > :now AND expires <= :until',
            ['pass' => dataset::get_complete_pass('certifications'), 'now' => $now, 'until' => $now + self::DAYS * DAYSECS],
            '',
            'id, certkey, name, courseid, userid, expires'
        );
        $items = [];
        foreach ($rows as $row) {
            if (!self::covers($settings, (int) $row->courseid)) {
                continue;
            }
            $items[] = new item(
                'c' . $row->certkey . ':' . $row->expires,
                [(int) $row->userid],
                ['course' => format_string($row->name), 'duedate' => self::date((int) $row->expires)],
                self::course_url((int) $row->courseid),
                1,
                (int) $row->courseid
            );
        }
        $rows->close();
        $resets = \local_chronifycompliance\recert\history::since($now - DAYSECS);
        $names = $resets ? self::names(array_map(fn($r) => (int) $r->courseid, $resets)) : [];
        foreach ($resets as $reset) {
            if (!self::covers($settings, (int) $reset->courseid)) {
                continue;
            }
            $items[] = new item(
                'open:' . $reset->courseid . ':' . $reset->timereset,
                [(int) $reset->userid],
                ['course' => $names[(int) $reset->courseid] ?? '', 'duedate' => '', 'variant' => self::OPEN],
                self::course_url((int) $reset->courseid),
                1,
                (int) $reset->courseid
            );
        }
        return $items;
    }

    /**
     * The open again variant has its own words; the edited text is for the lapse message.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @return array
     */
    public function compose(item $item, \stdClass $user, array $settings): array {
        if (($item->a['variant'] ?? '') !== self::OPEN) {
            return parent::compose($item, $user, $settings);
        }
        global $SITE;
        $a = (object) ['firstname' => $user->firstname, 'course' => $item->a['course'], 'link' => $item->url->out(false),
            'site' => format_string($SITE->fullname)];
        return ['subject' => get_string('notify:certlapse:open:subject', self::C, $a),
            'text' => get_string('notify:certlapse:open:text', self::C, $a), 'url' => $item->url, 'html' => null];
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['duedate' => self::date(time() + 30 * DAYSECS)]);
    }

    /**
     * Certificates lapsing within 30 days.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $count = count(array_filter($this->find([], $now), fn($item) => ($item->a['variant'] ?? '') !== self::OPEN));
        return ['value' => $count, 'display' => (string) $count];
    }
}
