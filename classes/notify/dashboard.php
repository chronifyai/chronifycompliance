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

use local_chronifycompliance\output\notifications_coverage;
use local_chronifycompliance\output\notifications_view;

/**
 * Figures for the Notifications dashboard and the Overview panel: what is on, what was sent, who could not be
 * reached, what needs a look, what is coming up, what is worth turning on and whether it helped.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dashboard {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var string Setting: how many things need a look, for the menu, kept by the send task and the dashboard. */
    public const LOOK_SETTING = 'notifylook';
    /** @var int Hours without cron before it is critical. */
    public const CRON_HOURS = 1;
    /** @var int Weeks a notification runs before Did it help? shows it. */
    public const HELP_WEEKS = 4;
    /** @var int Days ahead in Coming up. */
    public const COMING_DAYS = 7;

    /**
     * Log totals of a period.
     *
     * @param int $since
     * @return array sent, people, unreached (turned off or suspended), and per notification sent, people, resolved.
     */
    public static function totals(int $since): array {
        global $DB;
        $out = ['sent' => 0, 'people' => 0, 'unreached' => 0, 'by' => []];
        foreach ($DB->get_recordset_select(sender::TABLE_LOG, 'timecreated >= :since', ['since' => $since]) as $row) {
            $out['sent'] += (int) $row->sent;
            $out['people'] += (int) $row->people;
            $reasons = (array) json_decode((string) $row->reasons, true);
            $out['unreached'] += (int) ($reasons[sender::OFF] ?? 0) + (int) ($reasons[sender::SUSPENDED] ?? 0);
            $by = &$out['by'][$row->notification];
            $by['sent'] = ($by['sent'] ?? 0) + (int) $row->sent;
            $by['people'] = ($by['people'] ?? 0) + (int) $row->people;
            $by['resolved'] = ($by['resolved'] ?? 0) + (int) $row->resolved;
            $by['last'] = max($by['last'] ?? 0, (int) $row->timecreated);
            unset($by);
        }
        return $out;
    }

    /**
     * Share of people told by a notification whose reason went away within 7 days, in percent.
     *
     * @param array $totals From totals().
     * @param string $id
     * @return int|null
     */
    public static function resolved_share(array $totals, string $id): ?int {
        $by = $totals['by'][$id] ?? null;
        return $by && $by['people'] ? (int) round(100 * min($by['resolved'], $by['people']) / $by['people']) : null;
    }

    /**
     * Things that stop some notifications from arriving, most urgent first.
     *
     * @return array Each with level (critical, warning, info), title, detail, action and url.
     */
    public static function needs_look(): array {
        global $DB;
        $items = [];
        if (registry::paused()) {
            $items[] = ['level' => 'critical', 'title' => get_string('notify:look:paused', self::C),
                'detail' => get_string('notify:look:pauseddetail', self::C), 'action' => null, 'url' => null];
        }
        $lastcron = (int) get_config('tool_task', 'lastcronstart');
        if ($lastcron && time() - $lastcron > self::CRON_HOURS * HOURSECS) {
            $items[] = ['level' => 'critical', 'title' => get_string(
                'notify:look:cron',
                self::C,
                (int) floor((time() - $lastcron) / HOURSECS)
            ), 'detail' => get_string('notify:look:crondetail', self::C),
                'action' => get_string('notify:look:showme', self::C), 'url' => 'https://docs.moodle.org/en/Cron'];
        }
        $managersused = array_filter(registry::all(), fn($n) => $n->get_audience() === notification::MANAGER
            && registry::rule($n)->enabled);
        if ($managersused) {
            [$categories, $system] = notifications_coverage::categories();
            $none = $system ? [] : array_values(array_filter($categories, fn($c) => !$c['managers']));
            $role = array_key_first(get_archetype_roles('manager'));
            foreach (array_slice($none, 0, 2) as $c) {
                $items[] = ['level' => 'warning', 'title' => get_string('notify:look:nomanager', self::C, $c['name']),
                    'detail' => get_string('notify:look:nomanagerdetail', self::C, $c['learners']),
                    'action' => get_string('notify:cov:assign', self::C),
                    'url' => $role ? (new \moodle_url('/admin/roles/assign.php', ['roleid' => $role,
                        'contextid' => \context_coursecat::instance($c['id'])->id]))->out(false) : null];
            }
        }
        $critical = registry::get('critsecurity');
        if ($critical && registry::rule($critical)->enabled) {
            $admins = get_admins();
            $webonly = array_filter($admins, fn($a) => sender::channels($a, $critical->get_provider()) === ['popup']);
            if ($webonly) {
                $first = reset($webonly);
                $items[] = ['level' => 'info', 'title' => get_string('notify:look:emailoff', self::C, (object) [
                    'count' => count($webonly), 'total' => count($admins)]),
                    'detail' => get_string('notify:look:emailoffdetail', self::C, fullname($first)),
                    'action' => get_string('notify:look:openprefs', self::C),
                    'url' => (new \moodle_url('/message/notificationpreferences.php', ['userid' => $first->id]))->out(false)];
            }
        }
        set_config(self::LOOK_SETTING, count($items), self::C);
        return $items;
    }

    /**
     * Scheduled notifications that are on and run within 7 days, soonest first.
     *
     * @param int $now
     * @return array Each with notification, time and the rule.
     */
    public static function coming_up(int $now): array {
        $out = [];
        foreach (registry::all() as $n) {
            $rule = registry::rule($n);
            if (!$rule->enabled || $n->get_schedule() === notification::NOW) {
                continue;
            }
            $next = schedule::next_slot($n->get_schedule(), $rule->settings, $now);
            if (schedule::due($n->get_schedule(), $rule->settings, max($rule->lastrun, $rule->enabledtime), $now)) {
                $next = $now;
            }
            if ($next <= $now + self::COMING_DAYS * DAYSECS) {
                $out[] = ['n' => $n, 'time' => $next, 'rule' => $rule,
                    'skipped' => (int) ($rule->settings['skip'] ?? 0) >= $next];
            }
        }
        usort($out, fn($a, $b) => $a['time'] <=> $b['time']);
        return $out;
    }

    /**
     * Notifications that are off but would have something to say now, most first.
     *
     * @param int $now
     * @param int $limit
     * @return array Each with notification and value.
     */
    public static function worth(int $now, int $limit = 3): array {
        $out = [];
        foreach (registry::all() as $n) {
            $key = 'notify:' . $n->get_id() . ':worth';
            if (registry::rule($n)->enabled || !get_string_manager()->string_exists($key, self::C)) {
                continue;
            }
            $measure = $n->measure($now);
            if ($measure && $measure['value'] > 0) {
                $out[] = ['n' => $n, 'value' => (int) $measure['value']];
            }
        }
        usort($out, fn($a, $b) => $b['value'] <=> $a['value']);
        return array_slice($out, 0, $limit);
    }

    /**
     * Notifications on for 4 weeks or more, with what they measure now and before.
     *
     * @param int $now
     * @return array Each with notification, before and now (value and display).
     */
    public static function did_it_help(int $now): array {
        $out = [];
        foreach (registry::all() as $n) {
            $rule = registry::rule($n);
            if (!$rule->enabled || !$rule->baseline || $rule->enabledtime > $now - self::HELP_WEEKS * WEEKSECS) {
                continue;
            }
            $current = $n->measure($now);
            if ($current) {
                $out[] = ['n' => $n, 'before' => $rule->baseline, 'now' => $current];
            }
        }
        return $out;
    }

    /**
     * Sent per week by receiver, newest first.
     *
     * @param int $weeks
     * @param int $now
     * @return array Each with start (Monday) and receiver => sent.
     */
    public static function per_week(int $weeks, int $now): array {
        global $DB;
        $tz = \core_date::get_server_timezone_object();
        $monday = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->modify('monday this week')->setTime(0, 0);
        $out = [];
        for ($i = 0; $i < $weeks; $i++) {
            $start = $monday->modify('-' . $i . ' weeks');
            $rows = $DB->get_records_sql_menu(
                'SELECT audience, SUM(sent) FROM {' . sender::TABLE_LOG . '} WHERE timecreated >= :s AND timecreated < :e
              GROUP BY audience',
                ['s' => $start->getTimestamp(), 'e' => $start->modify('+1 week')->getTimestamp()]
            );
            $out[] = ['start' => $start->getTimestamp(), 'sent' => array_map('intval', $rows)];
        }
        return $out;
    }

    /**
     * How many things need a look, for the menu, without working it out on every page.
     *
     * @return int
     */
    public static function look_count(): int {
        return (int) get_config(self::C, self::LOOK_SETTING);
    }

    /**
     * The edit panel of a notification.
     *
     * @param notification $n
     * @return \moodle_url
     */
    public static function edit_url(notification $n): \moodle_url {
        return notifications_view::url(['edit' => $n->get_id()]);
    }
}
