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

namespace local_chronifycompliance\output;

use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;
use renderer_base;

/**
 * Notifications: the sent log. Counts and dates only: what went out, to which receivers, how, and why some were
 * skipped.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifications_log implements \core\output\named_templatable, \renderable {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var int[] Periods in days. */
    public const PERIODS = [7, 30, 90, 365];
    /** @var int Rows shown. */
    public const ROWS = 200;

    /**
     * Constructor.
     *
     * @param int $days Period.
     */
    public function __construct(
        /** @var int Period in days. */
        private int $days = 30
    ) {
        if (!in_array($this->days, self::PERIODS, true)) {
            $this->days = 30;
        }
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/notifications_log';
    }

    /**
     * Log rows of the period, newest first.
     *
     * @param int $limit 0 for all.
     * @return \stdClass[]
     */
    public function rows(int $limit = self::ROWS): array {
        global $DB;
        return $DB->get_records_select(
            sender::TABLE_LOG,
            'timecreated >= :since',
            ['since' => time() - $this->days * DAYSECS],
            'timecreated DESC, id DESC',
            '*',
            0,
            $limit
        );
    }

    /**
     * Why some were skipped, in words.
     *
     * @param \stdClass $row
     * @return string
     */
    public static function reasons(\stdClass $row): string {
        $reasons = (array) json_decode((string) $row->reasons, true);
        $parts = [];
        foreach ([sender::OFF, sender::SUSPENDED, sender::LIMIT, sender::WEEKEND, sender::PAUSED] as $reason) {
            if (!empty($reasons[$reason])) {
                $parts[] = get_string('notify:log:why:' . $reason, self::C, (int) $reasons[$reason]);
            }
        }
        return implode(', ', $parts);
    }

    /**
     * When, the way the log shows it: today and yesterday with the time, the weekday within a week, else the date.
     *
     * @param int $time
     * @return string
     */
    public static function when(int $time): string {
        $today = usergetmidnight(time());
        $hour = userdate($time, get_string('strftimetime', 'langconfig'));
        if ($time >= $today) {
            return get_string('notify:log:today', self::C, $hour);
        }
        if ($time >= $today - DAYSECS) {
            return get_string('notify:log:yesterday', self::C, $hour);
        }
        if ($time >= $today - 6 * DAYSECS) {
            return userdate($time, '%a') . ' ' . $hour;
        }
        return userdate($time, get_string('strftimedatefullshort', 'langconfig')) . ' ' . $hour;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $totals = $DB->get_record_sql('SELECT COALESCE(SUM(sent), 0) AS sent, COALESCE(SUM(skipped), 0) AS skipped
            FROM {' . sender::TABLE_LOG . '} WHERE timecreated >= :since', ['since' => time() - $this->days * DAYSECS]);
        $rows = [];
        foreach ($this->rows() as $row) {
            $n = registry::get($row->notification);
            $rows[] = [
                'when' => self::when((int) $row->timecreated),
                'name' => $n ? $n->get_name() : $row->notification,
                'audience' => $row->audience,
                'tag' => get_string('notify:tag:' . $row->audience, self::C),
                'sent' => \local_chronifycompliance\report\base_report::number((int) $row->sent),
                'skipped' => \local_chronifycompliance\report\base_report::number((int) $row->skipped),
                'hasskipped' => (int) $row->skipped > 0 && empty(json_decode((string) $row->reasons, true)[sender::WEEKEND]),
                'channels' => (int) $row->sent ? implode(' / ', array_map([\local_chronifycompliance\report\base_report::class,
                    'number'], [(int) $row->web, (int) $row->email, (int) $row->app])) : '',
                'why' => self::reasons($row),
            ];
        }
        $periods = [];
        foreach (self::PERIODS as $days) {
            $periods[] = ['label' => get_string('notify:period:' . $days, self::C), 'active' => $days === $this->days,
                'url' => notifications_view::url(['tab' => 'log', 'days' => $days])->out(false)];
        }
        return [
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . get_string('notify:tab:log', self::C),
            'heading' => get_string('notify:log:heading', self::C, (object) [
                'sent' => \local_chronifycompliance\report\base_report::number((int) $totals->sent),
                'skipped' => \local_chronifycompliance\report\base_report::number((int) $totals->skipped),
                'period' => get_string('notify:period:in' . $this->days, self::C),
            ]),
            'tabs' => notifications_view::tabs('log'),
            'periods' => $periods,
            'exporturl' => notifications_view::url(['tab' => 'log', 'days' => $this->days, 'export' => 1])->out(false),
            'rows' => $rows,
            'hasrows' => (bool) $rows,
        ];
    }

    /**
     * Send the period's log as a CSV file.
     */
    public function download(): void {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');
        $lines = [[get_string('notify:col:when', self::C), get_string('notify:col:notification', self::C),
            get_string('notify:log:to', self::C), get_string('notify:log:sent', self::C), get_string('notify:log:skipped', self::C),
            get_string('notify:channel:popup', self::C), get_string('notify:channel:email', self::C),
            get_string('notify:channel:airnotifier', self::C), get_string('notify:log:why', self::C)]];
        foreach ($this->rows(0) as $row) {
            $n = registry::get($row->notification);
            $lines[] = [userdate((int) $row->timecreated, '%Y-%m-%d %H:%M'), $n ? $n->get_name() : $row->notification,
                get_string('notify:audience:' . $row->audience, self::C), (int) $row->sent, (int) $row->skipped, (int) $row->web,
                (int) $row->email, (int) $row->app, self::reasons($row)];
        }
        \csv_export_writer::download_array('notifications-sent-log-' . userdate(time(), '%Y-%m-%d'), $lines);
    }
}
