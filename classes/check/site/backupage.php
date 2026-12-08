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

namespace local_chronifycompliance\check\site;

use local_chronifycompliance\check\audit_context;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\site_check;

/**
 * Automated backups are on, but the newest successful one is over 7 days old (or there is none yet).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backupage extends site_check {
    /** @var int Days the newest successful backup may be old. */
    public const MAX_DAYS = 7;
    /** @var string Status of a successful automated backup (backup_cron_automated_helper::BACKUP_STATUS_OK). */
    public const STATUS_OK = '1';

    /**
     * Check id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'backupage';
    }

    /**
     * Default severity.
     *
     * @return int
     */
    public function get_default_severity(): int {
        return self::SEVERITY_WARNING;
    }

    /**
     * Run the check.
     *
     * @param audit_context $context
     * @return finding[]
     */
    public function run(audit_context $context): array {
        global $DB;
        if (empty(get_config('backup', 'backup_auto_active'))) {
            return [];
        }
        // Backups turned on less than a week ago have had no time to run.
        if (!$DB->record_exists('backup_courses', [])) {
            return [];
        }
        $newest = (int) $DB->get_field_select(
            'backup_courses',
            'MAX(lastendtime)',
            'laststatus = :ok',
            ['ok' => self::STATUS_OK]
        );
        if ($newest > time() - self::MAX_DAYS * DAYSECS) {
            return [];
        }
        return [$this->security_finding(
            $newest ? 'check:backupage:message' : 'check:backupage:messagenever',
            ['date' => $newest ? userdate($newest, get_string('strftimedate', 'langconfig')) : ''],
            new \moodle_url('/report/backups/index.php')
        )];
    }
}
