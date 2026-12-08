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

use local_chronifycompliance\framework\loader;
use local_chronifycompliance\framework\review_store;
use local_chronifycompliance\notify\item;

/**
 * A framework mapping was updated since the site's review: daily, to site administrators, once per revision, until
 * someone marks it as reviewed.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mappingupdated extends admin_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'mappingupdated';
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
        return ['firstname', 'framework', 'changed', 'link'];
    }

    /**
     * Frameworks updated since their review.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $admins = self::admins();
        $items = [];
        foreach (loader::get_all() as $framework) {
            $state = review_store::state($framework);
            if ($state['state'] === review_store::UPDATED) {
                $items[] = new item(
                    'm' . $framework->id . ':' . $framework->revision,
                    $admins,
                    ['framework' => $framework->name,
                    'changed' => count($state['changed'])],
                    new \moodle_url('/local/chronifycompliance/frameworks.php', ['fw' => $framework->id])
                );
            }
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
            ['framework' => 'GDPR', 'changed' => 3],
            new \moodle_url('/local/chronifycompliance/frameworks.php')
        );
    }
}
