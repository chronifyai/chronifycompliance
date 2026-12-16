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

namespace local_chronifycompliance\notify;

/**
 * Every notification the plugin can send, and the rule each one runs by: on or off, its settings and when it last ran.
 * A notification without a stored rule uses its defaults.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var string Rules table. */
    public const TABLE = 'local_chronifycompliance_nrule';
    /** @var string Setting: pause every notification, critical alerts too. */
    public const PAUSED = 'notifypaused';

    /** @var string[] Order in the list, most urgent first in each receiver. */
    public const ORDER = ['critsecurity', 'tasksfailing', 'weeklydigest', 'aibriefing', 'healthdrop', 'contentadmin', 'fwnotmet',
        'mappingupdated', 'refreshfailed', 'monthlysummary', 'gradingbacklog', 'unansweredforum', 'notready', 'stucklearners',
        'reachout', 'contentteacher', 'quizquestion', 'scormstopped', 'brokenlinks', 'duesoon', 'overdue', 'certlapse', 'stuck',
        'inactive', 'enrolledrequired', 'startsoon', 'welcomeback', 'yourweek', 'completionconfirmed', 'teamsummary', 'teamoverdue',
        'teamlapsing', 'teamcompletion', 'datarequests', 'controlchanged', 'quarterlyreview'];

    /** @var notification[]|null Notifications by id. */
    private static ?array $all = null;
    /** @var notification[] Notifications added by tests. */
    private static array $extra = [];

    /**
     * Every notification, in audience order and then by name.
     *
     * @return notification[] Keyed by id.
     */
    public static function all(): array {
        if (self::$all === null) {
            $list = [];
            $classes = \core_component::get_component_classes_in_namespace(
                'local_chronifycompliance',
                'notify\\notifications'
            );
            foreach (array_keys($classes) as $class) {
                $reflection = new \ReflectionClass($class);
                if (!$reflection->isAbstract() && $reflection->isSubclassOf(notification::class)) {
                    $n = new $class();
                    $list[$n->get_id()] = $n;
                }
            }
            foreach (self::$extra as $n) {
                $list[$n->get_id()] = $n;
            }
            $order = array_flip(notification::AUDIENCES);
            $position = array_flip(self::ORDER);
            uasort($list, fn($a, $b) => [$order[$a->get_audience()], $position[$a->get_id()] ?? 99, $a->get_id()]
                <=> [$order[$b->get_audience()], $position[$b->get_id()] ?? 99, $b->get_id()]);
            self::$all = $list;
        }
        return self::$all;
    }

    /**
     * One notification.
     *
     * @param string $id
     * @return notification|null
     */
    public static function get(string $id): ?notification {
        return self::all()[$id] ?? null;
    }

    /**
     * Add notifications, for tests.
     *
     * @param notification[] $notifications
     */
    public static function set_extra(array $notifications): void {
        self::$extra = $notifications;
        self::$all = null;
    }

    /**
     * Forget what was read, for tests.
     */
    public static function reset(): void {
        self::$extra = [];
        self::$all = null;
    }

    /**
     * The stored rule of a notification, or its defaults.
     *
     * @param notification $n
     * @return \stdClass enabled, settings (defaults merged in), lastrun, enabledtime, baseline (array|null), id (0 when not
     *     stored).
     */
    public static function rule(notification $n): \stdClass {
        global $DB;
        $row = $DB->get_record(self::TABLE, ['notification' => $n->get_id()]);
        $settings = $n->default_settings();
        if ($row) {
            $stored = (array) json_decode((string) $row->settings, true);
            $settings = array_intersect_key($stored, $settings) + $settings;
        }
        return (object) [
            'id' => $row ? (int) $row->id : 0,
            'enabled' => $row ? (bool) $row->enabled : $n->is_default_on(),
            'settings' => $settings,
            'lastrun' => $row ? (int) $row->lastrun : 0,
            'enabledtime' => $row ? (int) $row->enabledtime : 0,
            'baseline' => $row && $row->baseline ? (array) json_decode((string) $row->baseline, true) : null,
        ];
    }

    /**
     * Store a rule: on or off, settings, and when it last ran.
     *
     * @param notification $n
     * @param array $changes enabled, settings, lastrun.
     */
    public static function save(notification $n, array $changes): void {
        global $DB, $USER;
        $rule = self::rule($n);
        $now = time();
        $record = $rule->id ? $DB->get_record(self::TABLE, ['id' => $rule->id]) : (object) ['notification' => $n->get_id(),
            'enabled' => (int) $rule->enabled, 'settings' => json_encode($rule->settings), 'lastrun' => 0, 'enabledtime' => 0,
            'baseline' => null, 'timemodified' => $now, 'usermodified' => 0];
        if (array_key_exists('enabled', $changes)) {
            $enabled = (bool) $changes['enabled'];
            if ($enabled && !$rule->enabled) {
                // Turned on: note the time and what it is meant to change, for Did it help?
                $record->enabledtime = $now;
                $measure = $n->measure($now);
                $record->baseline = $measure ? json_encode($measure) : null;
            }
            $record->enabled = (int) $enabled;
        }
        if (array_key_exists('settings', $changes)) {
            $record->settings = json_encode(array_intersect_key($changes['settings'], $n->default_settings())
                + $rule->settings);
        }
        if (array_key_exists('lastrun', $changes)) {
            $record->lastrun = (int) $changes['lastrun'];
        }
        if (array_key_exists('enabled', $changes) || array_key_exists('settings', $changes)) {
            $record->timemodified = $now;
            $record->usermodified = (int) ($USER->id ?? 0);
        }
        if (!empty($record->id)) {
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
    }

    /**
     * Whether every notification is paused.
     *
     * @return bool
     */
    public static function paused(): bool {
        return (bool) get_config('local_chronifycompliance', self::PAUSED);
    }
}
