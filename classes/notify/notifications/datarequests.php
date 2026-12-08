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

use local_chronifycompliance\notify\item;

/**
 * Data requests waiting: daily, to the compliance contact when privacy requests (export or delete my data) wait over
 * 3 days for a decision. Told again when more wait.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class datarequests extends compliance_base {
    /** @var int Days waiting. */
    public const DAYS = 3;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'datarequests';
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
     * Defaults: told up to 5 times as the number grows.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['limit' => 5] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'count', 'link'];
    }

    /**
     * Requests waiting for a decision.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('tool_dataprivacy_request')) {
            return [];
        }
        $count = $DB->count_records_select(
            'tool_dataprivacy_request',
            'status IN (0, 2) AND timecreated < :before',
            ['before' => $now - self::DAYS * DAYSECS]
        );
        if (!$count) {
            return [];
        }
        return [new item(
            'dr',
            self::contacts(),
            ['count' => $count],
            new \moodle_url('/admin/tool/dataprivacy/datarequests.php'),
            $count
        )];
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item('sample', [(int) $user->id], ['count' => 2], new \moodle_url('/admin/tool/dataprivacy/datarequests.php'));
    }

    /**
     * Requests waiting.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $items = $this->find([], $now);
        $count = $items ? $items[0]->a['count'] : 0;
        return ['value' => $count, 'display' => (string) $count];
    }
}
