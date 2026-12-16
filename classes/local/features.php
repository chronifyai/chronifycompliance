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

namespace local_chronifycompliance\local;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\report\base_report;
use moodle_url;

/**
 * What this site uses: four sections (the menu items Completion, Security and Compliance, Reports and Notifications),
 * the features inside each, and two that show on every page. Everything starts on.
 *
 * A section that is off leaves the menu, its pages say it is off, its tasks and messages stop and its checks no longer
 * count. A feature inside a section is on only while its section is on and what it needs is on. Nothing is deleted.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class features {
    /** @var string Completion section. */
    public const COMPLETION = 'completion';
    /** @var string Security and Compliance section. */
    public const SECURITY = 'security';
    /** @var string Reports section. */
    public const REPORTS = 'reports';
    /** @var string Notifications section. */
    public const NOTIFICATIONS = 'notifications';
    /** @var string The features on every page, not a section. */
    public const EVERYWHERE = 'everywhere';

    /** @var string[] Sections, in menu order. */
    public const SECTIONS = [self::COMPLETION, self::SECURITY, self::REPORTS, self::NOTIFICATIONS];

    /** @var array Group => its features, in display order. */
    public const FEATURES = [
        self::COMPLETION => ['completionchecks', 'scormchecks', 'ranking', 'risk', 'reachout', 'recert', 'content'],
        self::SECURITY => ['securitychecks', 'sitehealth', 'upgrades', 'frameworks'],
        self::REPORTS => ['learningreports', 'assessmentreports', 'engagementreports', 'coursereports', 'dashboards'],
        self::NOTIFICATIONS => ['notify', 'sequences', 'messages'],
        self::EVERYWHERE => ['ask', 'teacherpanels', 'offer'],
    ];

    /** @var array Feature => the features it needs. */
    public const NEEDS = [
        'reachout' => ['risk'],
        'frameworks' => ['securitychecks'],
    ];

    /** @var array Check pack => the feature that runs it. */
    public const PACKS = [
        base_check::PACK_COMPLETION => 'completionchecks',
        base_check::PACK_SCORM => 'scormchecks',
        base_check::PACK_SECURITY => 'securitychecks',
        base_check::PACK_SITE => 'sitehealth',
    ];

    /** @var array Section => its page in the menu. */
    public const PAGES = [
        self::COMPLETION => '/local/chronifycompliance/completion.php',
        self::SECURITY => '/local/chronifycompliance/security.php',
        self::REPORTS => '/local/chronifycompliance/reports.php',
        self::NOTIFICATIONS => '/local/chronifycompliance/notifications.php',
    ];

    /** @var string Capability to turn features on and off: site administrators. */
    public const CAPABILITY = 'moodle/site:config';

    /** @var string Plugin component. */
    private const C = 'local_chronifycompliance';

    /**
     * Whether a name is a section.
     *
     * @param string $key
     * @return bool
     */
    public static function is_section(string $key): bool {
        return in_array($key, self::SECTIONS, true);
    }

    /**
     * The group a feature belongs to: a section, or EVERYWHERE.
     *
     * @param string $feature
     * @return string|null Null for an unknown feature.
     */
    public static function group_of(string $feature): ?string {
        foreach (self::FEATURES as $group => $features) {
            if (in_array($feature, $features, true)) {
                return $group;
            }
        }
        return null;
    }

    /**
     * Whether the switch of a section or feature is on, by itself (its section and needs aside).
     *
     * @param string $key
     * @return bool
     */
    public static function switched_on(string $key): bool {
        return get_config(self::C, 'feature_' . $key) !== '0';
    }

    /**
     * Whether a section, or a feature, is in use: its switch, its section's switch and the features it needs are on.
     *
     * @param string $key A section or a feature.
     * @return bool
     */
    public static function on(string $key): bool {
        if (self::is_section($key)) {
            return self::switched_on($key);
        }
        $group = self::group_of($key);
        if ($group === null) {
            return true;
        }
        if ($group !== self::EVERYWHERE && !self::switched_on($group)) {
            return false;
        }
        foreach (self::NEEDS[$key] ?? [] as $need) {
            if (!self::on($need)) {
                return false;
            }
        }
        return self::switched_on($key);
    }

    /**
     * Sections in use, in menu order.
     *
     * @return string[]
     */
    public static function sections_on(): array {
        return array_values(array_filter(self::SECTIONS, fn($s) => self::on($s)));
    }

    /**
     * Whether the Overview is shown: when two sections or more are on.
     *
     * @return bool
     */
    public static function overview_on(): bool {
        return count(self::sections_on()) >= 2;
    }

    /**
     * Where the plugin opens when the Overview is not shown: the first section in use, else the Help.
     *
     * @return moodle_url
     */
    public static function home(): moodle_url {
        $first = self::sections_on()[0] ?? null;
        return new moodle_url($first ? self::PAGES[$first] : '/local/chronifycompliance/help.php');
    }

    /**
     * Whether the checks of a pack run and count.
     *
     * @param string $pack
     * @return bool
     */
    public static function pack_on(string $pack): bool {
        return !isset(self::PACKS[$pack]) || self::on(self::PACKS[$pack]);
    }

    /**
     * Whether a report is shown: the Reports section and the group of its tag. What works goes with the content
     * findings (Completion).
     *
     * @param base_report $report
     * @return bool
     */
    public static function report_on(base_report $report): bool {
        if ($report->get_id() === 'whatworks') {
            return self::on('content') && self::on(self::REPORTS);
        }
        return self::on(match ($report->get_tag()) {
            base_report::TAG_ASSESSMENT => 'assessmentreports',
            base_report::TAG_ENGAGEMENT => 'engagementreports',
            default => 'learningreports',
        });
    }

    /**
     * Whether everything a question of Ask reads is in use.
     *
     * @param string[] $reads Its reads: report:<id>, check:<id> or page:<name>.
     * @return bool
     */
    public static function reads_on(array $reads): bool {
        foreach ($reads as $read) {
            [$type, $name] = array_pad(explode(':', $read, 2), 2, '');
            $ok = match ($type) {
                'page' => self::page_on($name),
                'report' => self::report_name_on($name),
                'check' => ($check = \local_chronifycompliance\check\check_registry::get_check($name)) === null
                    || $check->is_enabled(),
                default => true,
            };
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether the feature of a report is on, by the report's id, whether or not what it reads is installed.
     *
     * @param string $id
     * @return bool
     */
    private static function report_name_on(string $id): bool {
        $class = '\\local_chronifycompliance\\report\\reports\\' . clean_param($id, PARAM_ALPHANUMEXT);
        return !class_exists($class) || self::report_on(new $class());
    }

    /**
     * Whether a page named in the question pool (page:<name>) is in use.
     *
     * @param string $page
     * @return bool
     */
    public static function page_on(string $page): bool {
        $feature = match ($page) {
            'coursereport', 'person', 'export' => 'coursereports',
            'courseprogress', 'report', 'reports' => self::REPORTS,
            'notifications' => self::NOTIFICATIONS,
            'sequences' => 'sequences',
            'frameworks' => 'frameworks',
            'upgrade', 'plugins' => 'upgrades',
            'renewals', 'recert' => 'recert',
            'scorm' => 'scormchecks',
            'completion', 'readiness', 'required' => self::COMPLETION,
            'security' => self::SECURITY,
            'dashboards', 'briefing', 'terms', 'withdrawals' => 'dashboards',
            'reachout' => 'reachout',
            'riskscore' => 'risk',
            'ask', 'askwords', 'builder' => 'ask',
            'review' => 'offer',
            'overview' => null,
            default => null,
        };
        if ($page === 'overview') {
            return self::overview_on();
        }
        return $feature === null || self::on($feature);
    }

    /**
     * Whether a tool of Ask Chronify reads what is in use.
     *
     * @param string $tool
     * @return bool
     */
    public static function tool_on(string $tool): bool {
        $feature = match ($tool) {
            'course_activities', 'course_assessment', 'course_compare', 'course_engagement_time', 'course_learners',
            'course_summary', 'course_timeline', 'course_training', 'find_course', 'find_person', 'person_summary'
                => 'coursereports',
            'courses_need_look' => 'ranking',
            'frameworks' => 'frameworks',
            'plugins_upgrades' => 'upgrades',
            'renewals' => 'recert',
            'required_training' => self::COMPLETION,
            'run_report', 'list_reports' => self::REPORTS,
            'messages_sent' => 'messages',
            'ask_pool' => 'ask',
            default => null,
        };
        return $feature === null || self::on($feature);
    }

    /**
     * Name of a section or feature.
     *
     * @param string $key
     * @return string
     */
    public static function name(string $key): string {
        return get_string('feature:' . $key, self::C);
    }

    /**
     * Who last turned a section or feature off or on, and when.
     *
     * @param string $key
     * @return \stdClass|null userid, time, on
     */
    public static function last_change(string $key): ?\stdClass {
        $raw = get_config(self::C, 'featurechanged_' . $key);
        $data = $raw ? json_decode($raw) : null;
        return is_object($data) ? $data : null;
    }

    /**
     * Turn sections and features on or off, and log each change.
     *
     * @param bool[] $changes Key => on.
     * @return string[] Keys whose switch changed.
     */
    public static function set(array $changes): array {
        global $USER;
        $known = array_merge(self::SECTIONS, ...array_values(self::FEATURES));
        $changed = [];
        foreach ($changes as $key => $on) {
            if (!in_array($key, $known, true) || self::switched_on($key) === (bool) $on) {
                continue;
            }
            set_config('feature_' . $key, $on ? '1' : '0', self::C);
            set_config('featurechanged_' . $key, json_encode(['userid' => (int) $USER->id, 'time' => time(),
                'on' => (bool) $on]), self::C);
            \local_chronifycompliance\event\feature_changed::create([
                'context' => \context_system::instance(),
                'other' => ['feature' => $key, 'on' => (bool) $on],
            ])->trigger();
            $changed[] = $key;
        }
        if ($changed) {
            // What checks count changes with the sections: the registry and the score read it again.
            \local_chronifycompliance\check\check_registry::reset();
        }
        return $changed;
    }

    /**
     * Stop a page whose section or feature is off: say so, with a way back on for those who manage the plugin.
     *
     * @param string $key A section or a feature.
     */
    public static function require(string $key): void {
        global $OUTPUT;
        if (self::on($key)) {
            return;
        }
        // The section or feature that is off: the page's own, else its section, else what it needs.
        $off = $key;
        $group = self::group_of($key);
        if ($group && $group !== self::EVERYWHERE && !self::switched_on($group)) {
            $off = $group;
        } else if (self::switched_on($key)) {
            foreach (self::NEEDS[$key] ?? [] as $need) {
                if (!self::on($need)) {
                    $off = $need;
                    break;
                }
            }
        }
        echo $OUTPUT->header();
        // No menu item is current: the page asked for is not in the menu.
        echo page::open('', true, 'features');
        echo $OUTPUT->render(new \local_chronifycompliance\output\feature_off($off));
        echo page::close();
        echo $OUTPUT->footer();
        exit;
    }
}
