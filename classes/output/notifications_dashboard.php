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

use local_chronifycompliance\notify\dashboard;
use local_chronifycompliance\notify\notification;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\report\base_report;
use renderer_base;

/**
 * Notifications: the dashboard. Pause all, the figures, what needs a look, whether it helped, what is coming up,
 * what is worth turning on, each receiver and what was sent per week.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifications_dashboard implements \core\output\named_templatable, \renderable {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var int Weeks in Sent per week. */
    public const WEEKS = 13;
    /** @var string[] Receivers with a tile, in order. */
    public const TILES = [notification::ADMIN, notification::TEACHER, notification::LEARNER, notification::MANAGER];
    /** @var string[] Bar colours of each receiver in Sent per week. */
    public const COLOURS = [notification::LEARNER => '#8db600', notification::TEACHER => '#0d1117',
        notification::ADMIN => '#b9bec5', notification::MANAGER => '#8a5a00', notification::COMPLIANCE => '#5f646c'];

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/notifications_dashboard';
    }

    /**
     * When something runs, in the dashboard's words: tomorrow 8:00 AM, Mon 7:00 AM, daily 4:00 PM.
     *
     * @param notification $n
     * @param int $time
     * @return string
     */
    public static function when_label(notification $n, int $time): string {
        $hour = userdate($time, get_string('strftimetime', 'langconfig'));
        if ($n->get_schedule() === notification::DAILY) {
            return get_string('notify:dash:daily', self::C, $hour);
        }
        $today = usergetmidnight(time());
        if ($time < $today + DAYSECS) {
            return get_string('notify:log:today', self::C, $hour);
        }
        if ($time < $today + 2 * DAYSECS) {
            return get_string('notify:dash:tomorrow', self::C, $hour);
        }
        return userdate($time, '%a') . ' ' . $hour;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $now = time();
        $all = registry::all();
        $rules = array_map(fn($n) => registry::rule($n), $all);
        $on = count(array_filter($rules, fn($r) => $r->enabled));
        $totals = dashboard::totals($now - 30 * DAYSECS);
        $look = dashboard::needs_look();
        $overdue = dashboard::resolved_share($totals, 'overdue');

        $tiles = [
            ['label' => get_string('notify:dash:on', self::C), 'value' => $on, 'note' => get_string(
                'notify:dash:of',
                self::C,
                count($all)
            ), 'tone' => ''],
            ['label' => get_string('notify:col:sent', self::C), 'value' => base_report::number($totals['sent']),
                'note' => get_string('notify:dash:topeople', self::C, base_report::number($totals['people'])), 'tone' => ''],
            ['label' => get_string('notify:dash:unreached', self::C), 'value' => base_report::number($totals['unreached']),
                'note' => get_string('notify:dash:unreachednote', self::C), 'tone' => 'warn'],
            ['label' => get_string('notify:dash:overduefinished', self::C), 'value' => $overdue === null ? '-' : $overdue . '%',
                'note' => get_string('notify:dash:overduenote', self::C), 'tone' => 'good'],
            ['label' => get_string('notify:dash:look', self::C), 'value' => count($look), 'note' => '', 'tone' => ''],
        ];

        $help = [];
        foreach (dashboard::did_it_help($now) as $h) {
            $max = max(1, abs((float) $h['now']['value']), abs((float) $h['before']['value']));
            $help[] = ['bars' => [
                ['label' => $h['n']->get_name(), 'width' => round(100 * abs((float) $h['now']['value']) / $max, 1),
                    'value' => $h['now']['display'], 'now' => true],
                ['label' => get_string('notify:dash:before', self::C), 'width' => round(100 * abs((float) $h['before']['value'])
                    / $max, 1), 'value' => $h['before']['display'], 'now' => false],
            ]];
        }

        $coming = [];
        foreach (array_slice(dashboard::coming_up($now), 0, 5) as $c) {
            $n = $c['n'];
            $people = $totals['by'][$n->get_id()]['people'] ?? 0;
            $coming[] = [
                'when' => self::when_label($n, $c['time']),
                'title' => get_string('notify:dash:to', self::C, (object) ['name' => $n->get_name(), 'who' => $n->get_who()]),
                'detail' => $people ? get_string('notify:dash:lasttime', self::C, base_report::number($people))
                    : $n->get_when($c['rule']->settings),
                'audience' => $n->get_audience(),
                'tag' => get_string('notify:tag:' . $n->get_audience(), self::C),
                'previewurl' => dashboard::edit_url($n)->out(false),
                'canskip' => !$c['skipped'],
                'skipped' => $c['skipped'],
                'id' => $n->get_id(),
                'time' => $c['time'],
            ];
        }

        $worth = [];
        foreach (dashboard::worth($now) as $i => $w) {
            $n = $w['n'];
            $worth[] = ['value' => base_report::number($w['value']),
                'title' => get_string('notify:' . $n->get_id() . ':worth', self::C),
                'detail' => get_string('notify:dash:isoff', self::C, $n->get_name()),
                'audience' => $n->get_audience(), 'tag' => get_string('notify:tag:' . $n->get_audience(), self::C),
                'url' => dashboard::edit_url($n)->out(false), 'primary' => $i === 0];
        }

        $receivers = [];
        foreach (self::TILES as $audience) {
            $members = array_filter($all, fn($n) => $n->get_audience() === $audience);
            $sent = 0;
            $last = 0;
            foreach ($members as $id => $n) {
                $sent += $totals['by'][$id]['sent'] ?? 0;
                $last = max($last, $totals['by'][$id]['last'] ?? 0);
            }
            $receivers[] = ['audience' => $audience, 'tag' => get_string('notify:tag:' . $audience, self::C),
                'ontext' => get_string('notify:ofon', self::C, (object) ['on' => count(array_filter(
                    $members,
                    fn($n) => $rules[$n->get_id()]->enabled
                )), 'total' => count($members)]),
                'sent' => base_report::number($sent),
                'last' => get_string('notify:dash:sentlast', self::C, $last ? self::day_label($last)
                    : get_string('notify:dash:never', self::C))];
        }

        $weeks = [];
        $max = 1;
        $data = dashboard::per_week(self::WEEKS, $now);
        foreach ($data as $week) {
            $max = max($max, array_sum($week['sent']));
        }
        foreach ($data as $week) {
            $total = array_sum($week['sent']);
            $segments = [];
            foreach (self::COLOURS as $audience => $colour) {
                if (!empty($week['sent'][$audience])) {
                    $segments[] = ['title' => get_string('notify:audience:' . $audience, self::C), 'colour' => $colour,
                        'width' => round(100 * $week['sent'][$audience] / $max, 2)];
                }
            }
            $weeks[] = ['label' => get_string('notify:dash:weekof', self::C, userdate($week['start'], '%d %b')),
                'segments' => $segments, 'total' => base_report::number($total)];
        }
        $legend = [];
        foreach (self::COLOURS as $audience => $colour) {
            if ($audience !== notification::COMPLIANCE) {
                $legend[] = ['label' => get_string('notify:audience:' . $audience, self::C), 'colour' => $colour];
            }
        }

        return [
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . get_string('notify:dash:kicker', self::C),
            'heading' => $look ? get_string(
                count($look) === 1 ? 'notify:dash:headingone' : 'notify:dash:heading',
                self::C,
                (object) ['on' => $on, 'look' => count($look)]
            )
                : get_string('notify:dash:headingok', self::C, $on),
            'tabs' => notifications_view::tabs('dashboard'),
            'paused' => registry::paused(),
            'actionurl' => notifications_view::url(['tab' => 'dashboard'])->out(false),
            'sesskey' => sesskey(),
            'tiles' => $tiles,
            'look' => array_map(fn($l) => $l + ['label' => get_string('notify:level:' . $l['level'], self::C),
                'primary' => $l['level'] === 'critical'], $look),
            'lookcount' => get_string(
                count($look) === 1 ? 'notify:dash:lookcountone' : 'notify:dash:lookcount',
                self::C,
                count($look)
            ),
            'haslook' => (bool) $look,
            'help' => $help,
            'hashelp' => (bool) $help,
            'coming' => $coming,
            'hascoming' => (bool) $coming,
            'worth' => $worth,
            'hasworth' => (bool) $worth,
            'receivers' => $receivers,
            'weeks' => $weeks,
            'legend' => $legend,
        ];
    }

    /**
     * A day in words: today, yesterday, or the weekday.
     *
     * @param int $time
     * @return string
     */
    private static function day_label(int $time): string {
        $today = usergetmidnight(time());
        if ($time >= $today) {
            return get_string('notify:dash:today', self::C);
        }
        if ($time >= $today - DAYSECS) {
            return get_string('notify:dash:yesterday', self::C);
        }
        return userdate($time, '%a');
    }

    /**
     * The panel on the Overview.
     *
     * @return array
     */
    public static function overview(): array {
        $now = time();
        $all = registry::all();
        $on = count(array_filter($all, fn($n) => registry::rule($n)->enabled));
        $tz = \core_date::get_server_timezone_object();
        $monday = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->modify('monday this week')->setTime(0, 0);
        $week = dashboard::totals($monday->getTimestamp());
        $month = dashboard::totals($now - 30 * DAYSECS);
        $look = dashboard::needs_look();
        $overdue = dashboard::resolved_share($month, 'overdue');
        $coming = dashboard::coming_up($now);
        $next = null;
        if ($coming) {
            $n = $coming[0]['n'];
            $next = get_string('notify:ov:next', self::C, (object) ['when' => \core_text::strtolower(self::when_label(
                $n,
                $coming[0]['time']
            )), 'what' => \core_text::strtolower($n->get_name()), 'who' => \core_text::strtolower(
                $n->get_who()
            )]);
        }
        return [
            'ontext' => get_string('notify:ov:on', self::C, $on),
            'url' => notifications_view::url(['tab' => 'dashboard'])->out(false),
            'tiles' => [
                ['label' => get_string('notify:ov:week', self::C), 'value' => base_report::number($week['sent']), 'note' => ''],
                ['label' => get_string('notify:dash:look', self::C), 'value' => count($look), 'note' => ''],
                ['label' => get_string('notify:ov:overdue', self::C), 'value' => $overdue === null ? '-' : $overdue . '%',
                    'note' => get_string('notify:ov:overduenote', self::C)],
            ],
            'look' => $look ? [array_map(fn($v) => $v, $look[0]) + ['label' => get_string(
                'notify:level:' . $look[0]['level'],
                self::C
            )]] : [],
            'next' => $next,
        ];
    }

    /**
     * The Notifications panel of the Overview: how many are on, what was sent this week, what needs a look and what is next.
     *
     * @return array A panel, see section_dashboard::panel().
     */
    public static function overview_panel(): array {
        $data = self::overview();
        $all = registry::all();
        $on = count(array_filter($all, fn($n) => registry::rule($n)->enabled));
        $title = get_string('overview:notify:title', self::C, (object) ['on' => $on, 'all' => count($all)]);
        $note = $data['next'] ? get_string('notify:ov:nextlabel', self::C) . ' ' . $data['next']
            : get_string('overview:notify:note', self::C);
        $rows = [];
        foreach ($data['tiles'] as $i => $tile) {
            $rows[] = ['label' => $tile['label'], 'value' => (string) $tile['value'],
                'critical' => $i === 1 && (int) $tile['value'] > 0];
        }
        return section_dashboard::panel(
            'notifications',
            $title,
            $note,
            $rows,
            null,
            $data['url'],
            get_string('notify:ov:open', self::C)
        );
    }
}
