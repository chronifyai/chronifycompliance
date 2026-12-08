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

namespace local_chronifycompliance\tests\notify;

use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;

/**
 * A notification for tests: it tells the people set in $items, through the provider of prepared messages.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fixture_notification extends notification {
    /** @var item[] What find() returns. */
    public array $items = [];
    /** @var string */
    public string $schedule = self::NOW;
    /** @var bool */
    public bool $critical = false;
    /** @var bool */
    public bool $change = false;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'fixture';
    }

    /**
     * Audience.
     *
     * @return string
     */
    public function get_audience(): string {
        return self::TEACHER;
    }

    /**
     * Schedule.
     *
     * @return string
     */
    public function get_schedule(): string {
        return $this->schedule;
    }

    /**
     * Critical.
     *
     * @return bool
     */
    public function is_critical(): bool {
        return $this->critical;
    }

    /**
     * Change.
     *
     * @return bool
     */
    public function is_change(): bool {
        return $this->change;
    }

    /**
     * An existing provider, so no message provider has to be installed for the test.
     *
     * @return string
     */
    public function get_provider(): string {
        return 'coursemessage';
    }

    /**
     * Items.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        return $this->items;
    }

    /**
     * Sample.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item('sample', [(int) $user->id], [], new \moodle_url('/'));
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return 'Fixture';
    }

    /**
     * Who.
     *
     * @return string
     */
    public function get_who(): string {
        return 'Teachers of the course';
    }

    /**
     * Standard text.
     *
     * @return string
     */
    public function get_standard_text(): string {
        return 'Hello {firstname}';
    }

    /**
     * Words, without language strings.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @return array
     */
    public function compose(item $item, \stdClass $user, array $settings): array {
        return ['subject' => 'About ' . $item->key, 'text' => 'Hello ' . $user->firstname, 'url' => $item->url];
    }
}
