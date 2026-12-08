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
 * Notifications for site administrators.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class admin_base extends notification {
    /**
     * Receiver.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::ADMIN;
    }

    /**
     * Site administrators.
     *
     * @return int[]
     */
    protected static function admins(): array {
        return array_map('intval', array_keys(get_admins()));
    }

    /**
     * Open findings of some checks on the site.
     *
     * @param string[] $checkids
     * @param int $minseverity
     * @return \stdClass[]
     */
    protected static function site_findings(array $checkids, int $minseverity): array {
        global $DB;
        if (!$checkids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($checkids, SQL_PARAMS_NAMED);
        return $DB->get_records_select(
            \local_chronifycompliance\local\finding_store::TABLE,
            "courseid = :site AND status = :open AND severity >= :severity AND checkid {$insql}",
            $params + ['site' => SITEID, 'open' => 'open', 'severity' => $minseverity],
            'severity DESC, id',
            'id, checkid, severity, fingerprint'
        );
    }

    /**
     * Name of a check.
     *
     * @param string $checkid
     * @return string
     */
    protected static function check_name(string $checkid): string {
        $check = \local_chronifycompliance\check\check_registry::get_check($checkid);
        return $check ? $check->get_name() : $checkid;
    }
}
