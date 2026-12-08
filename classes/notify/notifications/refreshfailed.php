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

use local_chronifycompliance\data\refresher;
use local_chronifycompliance\notify\item;

/**
 * Data refresh failed: right away to site administrators when a dataset of the data layer fails, so reports stop
 * being current. Told once until it works again.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class refreshfailed extends admin_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'refreshfailed';
    }

    /**
     * Right away.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::NOW;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'dataset', 'error', 'link'];
    }

    /**
     * Failed datasets.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $admins = self::admins();
        $url = new \moodle_url('/local/chronifycompliance/data.php');
        $items = [];
        $rows = $DB->get_records(refresher::TABLE, ['status' => refresher::STATUS_FAILED], 'dataset', 'id, dataset, lasterror');
        foreach ($rows as $row) {
            $items[] = new item('r' . $row->dataset, $admins, ['dataset' => $row->dataset,
                'error' => shorten_text((string) $row->lasterror, 200)], $url);
        }
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        $a = ['dataset' => 'activity', 'error' => get_string('notify:refreshfailed:example', self::C)];
        return new item('sample', [(int) $user->id], $a, new \moodle_url('/local/chronifycompliance/data.php'));
    }
}
