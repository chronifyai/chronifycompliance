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
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\notify\item;

/**
 * A framework control is now Not met: daily after the framework check, to site administrators. The first run only
 * notes the controls already not met.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fwnotmet extends admin_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'fwnotmet';
    }

    /**
     * Daily, after the framework check at 4:00.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Told when a control becomes Not met.
     *
     * @return bool
     */
    public function is_change(): bool {
        return true;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'framework', 'control', 'link'];
    }

    /**
     * Controls not met.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $admins = self::admins();
        $items = [];
        foreach (loader::get_all() as $framework) {
            $url = new \moodle_url('/local/chronifycompliance/frameworks.php', ['fw' => $framework->id]);
            foreach (result_store::get($framework->id) as $controlid => $result) {
                if ($result['status'] === 'notmet') {
                    $control = $framework->controls[$controlid] ?? null;
                    $items[] = new item('c' . $framework->id . ':' . $controlid, $admins, ['framework' => $framework->name,
                        'control' => $control ? $control->id . ' ' . $control->title : $controlid], $url);
                }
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
        $a = ['framework' => 'NIST CSF 2.0', 'control' => get_string('notify:fwnotmet:example', self::C)];
        return new item('sample', [(int) $user->id], $a, new \moodle_url('/local/chronifycompliance/frameworks.php'));
    }

    /**
     * Controls not met.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $count = count($this->find([], $now));
        return ['value' => $count, 'display' => (string) $count];
    }
}
