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

namespace local_chronifycompliance\dash;

/**
 * Saved dashboards: each person's own, private to them. A dashboard is a list of questions of the pool with their
 * details, answered from the plugin's tables whenever it is opened.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class store {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_dash';
    /** @var int Questions on one dashboard. */
    public const MAX_ITEMS = 12;
    /** @var int Longest name. */
    public const MAX_NAME = 100;
    /** @var string Sent every Monday at 7:00 AM. */
    public const SCHEDULE_MONDAY = 'monday';

    /**
     * Save a new dashboard.
     *
     * @param int $userid
     * @param string $name
     * @param array[] $items Each: q (question id), d (blank => [value, label])
     * @param string $source Ready made dashboard it copies, or ''.
     * @return int Id.
     */
    public static function create(int $userid, string $name, array $items, string $source = ''): int {
        global $DB;
        $now = time();
        return (int) $DB->insert_record(self::TABLE, [
            'userid' => $userid,
            'name' => self::name($name),
            'items' => json_encode(self::clean_items($items)),
            'source' => \core_text::substr($source, 0, 40),
            'schedule' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * One of the person's dashboards.
     *
     * @param int $id
     * @param int $userid
     * @return \stdClass|null With items decoded.
     */
    public static function get(int $id, int $userid): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $id, 'userid' => $userid]);
        if (!$record) {
            return null;
        }
        $record->items = self::clean_items((array) json_decode($record->items, true));
        return $record;
    }

    /**
     * The person's dashboards, newest first.
     *
     * @param int $userid
     * @return \stdClass[]
     */
    public static function for_user(int $userid): array {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['userid' => $userid], 'timecreated DESC, id DESC');
        foreach ($records as $record) {
            $record->items = self::clean_items((array) json_decode($record->items, true));
        }
        return $records;
    }

    /**
     * Add a question to a dashboard.
     *
     * @param int $id
     * @param int $userid
     * @param array $item q, d
     * @return bool False when the dashboard is full or not theirs.
     */
    public static function add_item(int $id, int $userid, array $item): bool {
        $record = self::get($id, $userid);
        if (!$record || count($record->items) >= self::MAX_ITEMS) {
            return false;
        }
        $record->items[] = $item;
        self::save_items($record);
        return true;
    }

    /**
     * Take a question off a dashboard.
     *
     * @param int $id
     * @param int $userid
     * @param int $index
     */
    public static function remove_item(int $id, int $userid, int $index): void {
        $record = self::get($id, $userid);
        if ($record && isset($record->items[$index])) {
            array_splice($record->items, $index, 1);
            self::save_items($record);
        }
    }

    /**
     * Rename a dashboard.
     *
     * @param int $id
     * @param int $userid
     * @param string $name
     */
    public static function rename(int $id, int $userid, string $name): void {
        global $DB;
        if (self::get($id, $userid) && trim($name) !== '') {
            $DB->update_record(self::TABLE, ['id' => $id, 'name' => self::name($name), 'timemodified' => time()]);
        }
    }

    /**
     * When a dashboard is sent: SCHEDULE_MONDAY or '' for never.
     *
     * @param int $id
     * @param int $userid
     * @param string $schedule
     */
    public static function set_schedule(int $id, int $userid, string $schedule): void {
        global $DB;
        if (self::get($id, $userid)) {
            $DB->update_record(self::TABLE, ['id' => $id, 'schedule' => $schedule === self::SCHEDULE_MONDAY
                ? self::SCHEDULE_MONDAY : '', 'timemodified' => time()]);
        }
    }

    /**
     * Dashboards sent on a schedule.
     *
     * @param string $schedule
     * @return \stdClass[] With items decoded.
     */
    public static function scheduled(string $schedule = self::SCHEDULE_MONDAY): array {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['schedule' => $schedule], 'userid, id');
        foreach ($records as $record) {
            $record->items = self::clean_items((array) json_decode($record->items, true));
        }
        return $records;
    }

    /**
     * Delete a dashboard.
     *
     * @param int $id
     * @param int $userid
     */
    public static function delete(int $id, int $userid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id, 'userid' => $userid]);
    }

    /**
     * Store a dashboard's questions.
     *
     * @param \stdClass $record
     */
    private static function save_items(\stdClass $record): void {
        global $DB;
        $DB->update_record(self::TABLE, ['id' => $record->id, 'items' => json_encode(self::clean_items($record->items)),
            'timemodified' => time()]);
    }

    /**
     * A name that fits.
     *
     * @param string $name
     * @return string
     */
    private static function name(string $name): string {
        $name = trim(clean_param($name, PARAM_TEXT));
        return \core_text::substr(
            $name === '' ? get_string('dash:untitled', 'local_chronifycompliance') : $name,
            0,
            self::MAX_NAME
        );
    }

    /**
     * Questions that still exist, with details as blank => [value, label] strings.
     *
     * @param array $items
     * @return array[]
     */
    public static function clean_items(array $items): array {
        $questions = \local_chronifycompliance\ask\pool::questions();
        $out = [];
        foreach ($items as $item) {
            if (isset($item['t'])) {
                // An answer of Chronify, read again each time from its tool.
                $saved = \local_chronifycompliance\ai\saved::clean($item);
                if ($saved) {
                    $out[] = $saved;
                }
                if (count($out) >= self::MAX_ITEMS) {
                    break;
                }
                continue;
            }
            $id = (string) ($item['q'] ?? '');
            if (!isset($questions[$id])) {
                continue;
            }
            $details = [];
            foreach ((array) ($item['d'] ?? []) as $blank => $d) {
                if (preg_match('/^[a-z]+$/', (string) $blank) && isset($d['value'])) {
                    $details[$blank] = ['value' => (string) $d['value'], 'label' => (string) ($d['label'] ?? '')];
                }
            }
            $out[] = ['q' => $id, 'd' => $details];
            if (count($out) >= self::MAX_ITEMS) {
                break;
            }
        }
        return $out;
    }
}
