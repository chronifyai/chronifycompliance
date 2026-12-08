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
 * A framework control changed: daily after the framework check, to the compliance contact, when a control moves
 * between Met, Partly met and Not met. The first run only notes where each stands.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class controlchanged extends compliance_base {
    /** @var string[] Statuses that count. */
    public const STATUSES = ['met', 'partly', 'notmet'];

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'controlchanged';
    }

    /**
     * Daily, after the framework check.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Told when it changes.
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
        return ['firstname', 'framework', 'control', 'status', 'link'];
    }

    /**
     * Each control with its status; a new key is a change.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $contacts = self::contacts();
        $items = [];
        foreach (loader::get_all() as $framework) {
            $url = new \moodle_url('/local/chronifycompliance/frameworks.php', ['fw' => $framework->id]);
            foreach (result_store::get($framework->id) as $controlid => $result) {
                if (!in_array($result['status'], self::STATUSES, true)) {
                    continue;
                }
                $control = $framework->controls[$controlid] ?? null;
                $items[] = new item(
                    'x' . $framework->id . ':' . $controlid . ':' . $result['status'],
                    $contacts,
                    ['framework' => $framework->name, 'control' => $control ? $control->id . ' ' . $control->title : $controlid,
                    'status' => get_string(
                        'notify:status:' . $result['status'],
                        self::C
                    )],
                    $url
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
        return new item('sample', [(int) $user->id], ['framework' => 'GDPR',
            'control' => get_string('notify:controlchanged:example', self::C),
            'status' => get_string('notify:status:met', self::C)], new \moodle_url('/local/chronifycompliance/frameworks.php'));
    }
}
