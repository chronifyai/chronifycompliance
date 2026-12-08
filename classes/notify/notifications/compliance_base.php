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

use local_chronifycompliance\notify\notification;

/**
 * Notifications for the compliance contact: the people chosen on Coverage, or else the site's privacy officers, or
 * else the site administrators.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class compliance_base extends notification {
    /** @var string Setting: user ids of the compliance contact, comma separated. */
    public const SETTING = 'compliancecontacts';

    /**
     * Receiver.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::COMPLIANCE;
    }

    /**
     * Who gets it.
     *
     * @return string
     */
    public function get_who(): string {
        return get_string('notify:who:compliance', self::C);
    }

    /**
     * The compliance contact.
     *
     * @return int[]
     */
    public static function contacts(): array {
        global $DB;
        $chosen = array_filter(array_map('intval', explode(',', (string) get_config(self::C, self::SETTING))));
        if ($chosen) {
            return array_map('intval', array_keys($DB->get_records_list('user', 'id', $chosen, '', 'id')));
        }
        if (class_exists('\\tool_dataprivacy\\api')) {
            $dpos = array_filter(\tool_dataprivacy\api::get_site_dpos(), fn($u) => empty($u->deleted) && empty($u->suspended));
            if ($dpos) {
                return array_map('intval', array_keys($dpos));
            }
        }
        return array_map('intval', array_keys(get_admins()));
    }
}
