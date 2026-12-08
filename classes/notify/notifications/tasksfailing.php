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
 * Cron, backups or scheduled tasks failing: right away to site administrators, on by default, weekends too. Told
 * again when a warning becomes critical.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tasksfailing extends admin_base {
    /** @var string[] Checks about cron, backups and scheduled tasks. */
    public const CHECKS = ['cronstale', 'failingtasks', 'backupstatus', 'completiontasks'];

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'tasksfailing';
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
     * On by default.
     *
     * @return bool
     */
    public function is_default_on(): bool {
        return true;
    }

    /**
     * A critical alert.
     *
     * @return bool
     */
    public function is_critical(): bool {
        return true;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'problem', 'link'];
    }

    /**
     * Open warnings and criticals of the task checks.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $admins = self::admins();
        $url = new \moodle_url('/local/chronifycompliance/security.php');
        $items = [];
        foreach (self::site_findings(self::CHECKS, 2) as $f) {
            $items[] = new item(
                'f' . $f->fingerprint,
                $admins,
                ['problem' => self::check_name($f->checkid)],
                $url,
                (int) $f->severity
            );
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
        return new item(
            'sample',
            [(int) $user->id],
            ['problem' => get_string('notify:tasksfailing:example', self::C)],
            new \moodle_url('/local/chronifycompliance/security.php')
        );
    }
}
