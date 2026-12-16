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

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\framework\evaluator;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\local\dashboard_data;
use local_chronifycompliance\local\sections;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\risk_score;
use renderer_base;

/**
 * What a section's dashboard shows besides the score and the queue: its header with tabs, a third tile,
 * the link to every problem, and the section's own cards. Reads only the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_dashboard {
    /** @var int Courses in Where learners stall. */
    public const STALL_COURSES = 4;

    /**
     * Data for the main dashboard template of a section.
     *
     * @param string $section One of the sections constants.
     * @param renderer_base $output
     * @return array
     */
    public static function export(string $section, renderer_base $output): array {
        $tabs = $output->render(new section_tabs($section, 'dashboard'));
        if ($section === sections::COMPLETION) {
            return self::export_completion($tabs);
        }
        return self::export_security($tabs);
    }

    /**
     * The Overview: three rows of panels (learning, site, this plugin), each with its main figures and a link.
     *
     * @param \stdClass $score Site score, see health_score::site().
     * @param renderer_base $output
     * @param array $more Panels from elsewhere: notifications, upgrade, plugins, health, and scan for the data panel.
     * @return array
     */
    public static function export_overview(\stdClass $score, renderer_base $output, array $more = []): array {
        $component = 'local_chronifycompliance';
        $data = self::panel_data();
        $data['scan'] = $more['scan'] ?? null;
        // Panels of sections and features that are turned off are left out.
        $on = fn(string $key) => \local_chronifycompliance\local\features::on($key);
        $groups = [
            'learning' => [$on('completion') ? self::panel_completion() : null, $on('reports') ? self::panel_reports() : null,
                $on('recert') ? self::panel_wave() : null],
            'site' => [$on('security') ? self::panel_security() : null, $on('upgrades') ? $more['upgrade'] ?? null : null,
                $on('upgrades') ? $more['plugins'] ?? null : null],
            'plugin' => [$on('notifications') ? $more['notifications'] ?? null : null, $data,
                $score->overall !== null ? $more['health'] ?? null : null],
        ];
        $export = [];
        foreach ($groups as $key => $panels) {
            $panels = array_values(array_filter($panels));
            if ($panels) {
                $export[] = ['key' => $key, 'title' => get_string('overview:group:' . $key, $component),
                    'note' => get_string('overview:group:' . $key . ':note', $component), 'panels' => $panels];
            }
        }
        return [
            'kicker' => get_string('nav:dashboard', $component),
            'headline' => get_string('overview:headline', $component),
            'note' => get_string('overview:note', $component),
            // Ask Chronify, once AI is connected and the person may ask.
            'askurl' => \local_chronifycompliance\ai\settings::can_ask()
                ? (new \moodle_url('/local/chronifycompliance/chat.php'))->out(false) : null,
            'groups' => $export,
        ];
    }

    /**
     * One panel of the Overview.
     *
     * @param string $key Menu key of the section, or the panel's own key with its kicker, link and page.
     * @param string $title
     * @param string $note
     * @param array $rows Each with label, value, and optional detail and critical.
     * @param string|null $kicker Name above the heading, the section's name when null.
     * @param string|null $url Page the link opens, the section's page when null and no link when empty.
     * @param string|null $link Text of the link, Open and the section's name when null.
     * @return array
     */
    public static function panel(
        string $key,
        string $title,
        string $note,
        array $rows,
        ?string $kicker = null,
        ?string $url = null,
        ?string $link = null
    ): array {
        $component = 'local_chronifycompliance';
        $name = $kicker ?? get_string('nav:' . $key, $component);
        $rows = array_map(fn($row) => $row + ['detail' => null, 'critical' => false], $rows);
        return [
            'key' => $key,
            'kicker' => $name,
            'title' => $title,
            'note' => $note,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'link' => $link ?? get_string('overview:open', $component, $name),
            'url' => $url ?? workspace_nav::get_pages()[$key]->out(false),
            'scan' => null,
            'chart' => null,
        ];
    }

    /**
     * Renewal wave panel: who comes due in the next 90 days and how many Reset when due opens again on its own.
     *
     * @return array
     */
    public static function panel_wave(): array {
        $component = 'local_chronifycompliance';
        $w = \local_chronifycompliance\recert\wave::for_user(time());
        $kicker = get_string('wave:title', $component);
        $wave = \local_chronifycompliance\recert\wave::export($w);
        if (!$wave) {
            return self::panel(
                'wave',
                get_string('overview:wave:title:none', $component),
                get_string('overview:wave:note:none', $component),
                [],
                $kicker,
                (new \moodle_url('/local/chronifycompliance/renewals.php'))->out(false),
                get_string('overview:wave:setup', $component)
            );
        }
        $off = $w['total'] - $w['on'];
        $rows = [
            ['label' => get_string('overview:wave:on', $component), 'value' => base_report::number($w['on'])],
            ['label' => get_string('overview:wave:off', $component), 'value' => base_report::number($off), 'critical' => $off > 0],
            ['label' => get_string('overview:wave:courses', $component), 'value' => base_report::number(count($w['courses']))],
        ];
        return self::panel(
            'wave',
            get_string($w['total'] === 1 ? 'overview:wave:title:one' : 'overview:wave:title', $component, $wave['total']),
            $wave['busy'],
            $rows,
            $kicker,
            $wave['reporturl'],
            get_string('wave:open', $component)
        );
    }

    /**
     * Completion panel: courses with critical problems, learners at high risk and recent completions.
     *
     * @return array
     */
    private static function panel_completion(): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $summary = dashboard_data::get_summary();
        $section = \local_chronifycompliance\score\health_score::section(sections::PACKS[sections::COMPLETION]);
        $rows = [['label' => get_string('overview:completion:critical', $component),
            'value' => base_report::number($summary['critical']), 'critical' => $summary['critical'] > 0]];
        $pass = dataset::get_complete_pass('progress');
        if ($pass) {
            $high = (int) (new risk_score())->get('risk_band_high');
            $risk = $DB->count_records_select(
                progress::TABLE,
                'pass = :pass AND risk >= :high',
                ['pass' => $pass, 'high' => $high]
            );
            $done = $DB->count_records_select(
                progress::TABLE,
                'pass = :pass AND timecompleted >= :since',
                ['pass' => $pass, 'since' => time() - 30 * DAYSECS]
            );
            $rows[] = ['label' => get_string('overview:completion:risk', $component), 'value' => base_report::number($risk)];
            $rows[] = ['label' => get_string('overview:completion:done', $component), 'value' => base_report::number($done)];
        }
        $headline = $summary['critical'] ? get_string(
            $summary['critical'] === 1 ? 'completion:headline:one' : 'completion:headline:critical',
            $component,
            $summary['critical']
        ) : get_string('completion:headline:none', $component);
        $note = $section->score === null ? get_string('section:completion:note', $component)
            : get_string('overview:completion:note', $component, $section->score);
        return self::panel('completion', $headline, $note, $rows);
    }

    /**
     * Security and Compliance panel: its score, critical problems and controls met.
     *
     * @return array
     */
    private static function panel_security(): array {
        $component = 'local_chronifycompliance';
        $section = \local_chronifycompliance\score\health_score::section(sections::PACKS[sections::SECURITY]);
        $critical = fix_help::count_criticals(sections::PACKS[sections::SECURITY]);
        $rows = [];
        if ($section->score !== null) {
            $rows[] = ['label' => get_string('overview:security:score', $component), 'value' => (string) $section->score];
        }
        $rows[] = ['label' => get_string('overview:security:critical', $component), 'value' => (string) $critical,
            'critical' => $critical > 0];
        [$met, $total] = self::controls_met();
        if ($total) {
            $rows[] = ['label' => get_string('overview:security:controls', $component),
                'value' => get_string('overview:security:controls:value', $component, ['met' => $met, 'total' => $total])];
        }
        $title = $critical ? get_string(
            $critical === 1 ? 'overview:security:title:one' : 'overview:security:title',
            $component,
            $critical
        ) : get_string('overview:security:title:none', $component);
        return self::panel('security', $title, get_string('overview:security:note', $component), $rows);
    }

    /**
     * Reports panel: the reports that changed the worrying way since last week, most first.
     *
     * @return array
     */
    private static function panel_reports(): array {
        $component = 'local_chronifycompliance';
        $data = \local_chronifycompliance\report\summary_store::get();
        $looks = [];
        foreach (\local_chronifycompliance\report\report_registry::get_reports() as $id => $report) {
            $look = \local_chronifycompliance\report\summary_store::look($report, $data);
            if ($look) {
                $looks[] = ['label' => $report->get_name(), 'value' => $data['reports'][$id]['value'],
                    'detail' => $look['text'], 'percent' => $look['percent'], 'order' => $report->get_order()];
            }
        }
        usort($looks, fn($a, $b) => [$b['percent'], $a['order']] <=> [$a['percent'], $b['order']]);
        $count = count($looks);
        $rows = array_map(fn($look) => array_diff_key($look, ['percent' => 0, 'order' => 0]), array_slice($looks, 0, 3));
        $title = $count ? get_string($count === 1 ? 'overview:reports:title:one' : 'overview:reports:title', $component, $count)
            : get_string('overview:reports:title:none', $component);
        return self::panel('reports', $title, get_string('overview:reports:note', $component), $rows);
    }

    /**
     * Data processing panel: how fresh the data is, refreshes that failed and the next refresh.
     *
     * @return array
     */
    private static function panel_data(): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $datasets = \local_chronifycompliance\data\dataset_registry::get_datasets();
        $failed = 0;
        foreach (array_keys($datasets) as $id) {
            $state = \local_chronifycompliance\data\refresher::get_state($id);
            if ($state && $state->status === \local_chronifycompliance\data\refresher::STATUS_FAILED) {
                $failed++;
            }
        }
        $last = (int) $DB->get_field_sql('SELECT MAX(timefinished) FROM {' . \local_chronifycompliance\data\refresher::TABLE . '}');
        $next = data_view::get_next_refresh();
        $timeformat = get_string('strftimetime', 'langconfig');
        $rows = [];
        if ($last) {
            $rows[] = ['label' => get_string('overview:data:asof', $component), 'value' => data_age::format_time($last)];
        }
        $rows[] = ['label' => get_string('overview:data:failed', $component), 'value' => (string) $failed,
            'critical' => $failed > 0];
        if ($next) {
            $rows[] = ['label' => get_string('overview:data:next', $component), 'value' => userdate($next, $timeformat)];
        }
        $title = $failed ? get_string($failed === 1 ? 'overview:data:title:one' : 'overview:data:title', $component, $failed)
            : get_string($last ? 'overview:data:title:fresh' : 'overview:data:title:never', $component);
        $hours = get_config($component, 'refreshhours');
        $hours = $hours === false ? \local_chronifycompliance\data\refresher::DEFAULT_HOURS : trim((string) $hours);
        if (preg_match('/^(\d{1,2})-(\d{1,2})$/', $hours, $m)) {
            $day = usergetmidnight(time(), \core_date::get_server_timezone());
            $note = get_string('overview:data:note', $component, ['count' => count($datasets),
                'from' => userdate($day + (int) $m[1] * HOURSECS, $timeformat, \core_date::get_server_timezone()),
                'to' => userdate($day + (int) $m[2] * HOURSECS, $timeformat, \core_date::get_server_timezone())]);
        } else {
            $note = get_string('overview:data:note:any', $component, count($datasets));
        }
        return self::panel('data', $title, $note, $rows);
    }

    /**
     * Controls met inside Moodle across the chosen frameworks.
     *
     * @return int[] Met and total.
     */
    private static function controls_met(): array {
        $met = 0;
        $total = 0;
        foreach (array_keys(frameworks_view::get_chosen()) as $id) {
            $counts = result_store::get_summary($id)['counts'];
            unset($counts[evaluator::OUTSIDE]);
            $met += $counts[evaluator::MET];
            $total += array_sum($counts);
        }
        return [$met, $total];
    }

    /**
     * Completion: courses that stop learners, healthy courses, where learners stall and SCORM packages.
     *
     * @param string $tabs Tabs HTML.
     * @return array
     */
    private static function export_completion(string $tabs): array {
        $component = 'local_chronifycompliance';
        $summary = dashboard_data::get_summary();
        $courses = sections::get_tabs(sections::COMPLETION)['courses'];
        $headline = $summary['critical'] ? get_string(
            $summary['critical'] === 1 ? 'completion:headline:one' : 'completion:headline:critical',
            $component,
            $summary['critical']
        ) : get_string('completion:headline:none', $component);
        $percent = $summary['audited'] ? (int) round($summary['healthy'] * 100 / $summary['audited']) : 0;
        return [
            'sectionhead' => [
                'kicker' => get_string('nav:completion', $component) . ' · ' . get_string('dashboard:status', $component, [
                    'audited' => $summary['audited'], 'courses' => $summary['courses']]),
                'headline' => $headline,
                'note' => get_string('section:completion:note', $component),
                'tabs' => $tabs,
            ],
            'sectiontile' => [
                'label' => get_string('section:completion:healthy', $component),
                'value' => $summary['healthy'],
                'note' => get_string('section:completion:checked', $component, $summary['audited']),
                'meter' => main_dashboard::meter($summary['audited'] ? $percent : null),
                'url' => (new \moodle_url($courses, ['view' => 'healthy']))->out(false),
            ],
            'seeall' => $summary['audited'] ? [
                'text' => get_string('section:completion:seeall', $component, $summary['audited']),
                'url' => $courses->out(false),
            ] : null,
            'stall' => self::export_stall(),
            'scormcard' => self::export_scorm(),
            'week' => self::export_week(optional_param('week', '', PARAM_ALPHA) === 'all'),
        ];
    }

    /**
     * Courses that need a look this week, from the nightly ranking: the first five, each opening the course report at
     * the right tab, null before the first ranking or when nothing needs a look.
     *
     * @param bool $all Every ranked course instead of the first five.
     * @return array|null
     */
    public static function export_week(bool $all = false): ?array {
        global $DB;
        $component = 'local_chronifycompliance';
        if (!\local_chronifycompliance\local\features::on('ranking')) {
            return null;
        }
        $week = \local_chronifycompliance\course\week::get($all ? 0 : \local_chronifycompliance\course\week::SHOWN);
        if (!$week['courses']) {
            return null;
        }
        $names = $DB->get_records_list('course', 'id', array_column($week['courses'], 'courseid'), '', 'id, fullname');
        $rows = [];
        foreach ($week['courses'] as $row) {
            $id = (int) $row->courseid;
            [$tab, $params, $action] = match ($row->reason) {
                'notready' => ['summary', [], 'getready'],
                'stuck' => ['learners', ['f' => 'stuck'], 'open'],
                'atrisk' => ['learners', [], 'open'],
                'behind' => ['teachers', ['message' => 'teacher'], 'note'],
                default => ['health', [], 'open'],
            };
            $rows[] = [
                'position' => (int) $row->position,
                'name' => isset($names[$id]) ? format_string($names[$id]->fullname) : '',
                'url' => course_view::url($id)->out(false),
                'reason' => $row->reason,
                'tag' => get_string('week:tag:' . $row->reason, $component),
                'detail' => get_string('week:detail:' . $row->reason, $component, (object) $row->details),
                'actionurl' => course_view::url($id, $tab, $params)->out(false),
                'action' => get_string('week:action:' . $action, $component),
            ];
        }
        return [
            'rows' => $rows,
            'count' => get_string('week:count', $component, (object) ['shown' => count($rows), 'total' => $week['total']]),
            'seeall' => !$all && $week['total'] > count($rows) ? [
                'text' => get_string('week:seeall', $component, $week['total']),
                'url' => (new \moodle_url('/local/chronifycompliance/completion.php', ['week' => 'all']))->out(false),
            ] : null,
            'note' => get_string('week:note', $component),
        ];
    }

    /**
     * Security and Compliance: critical problems, controls met and every security and site check.
     *
     * @param string $tabs Tabs HTML.
     * @return array
     */
    private static function export_security(string $tabs): array {
        $component = 'local_chronifycompliance';
        $critical = fix_help::count_criticals(sections::PACKS[sections::SECURITY]);
        if ($critical) {
            $key = $critical === 1 ? 'section:security:title:one' : 'section:security:title';
            $headline = get_string($key, $component, $critical);
        } else {
            $headline = get_string('section:security:title:none', $component);
        }
        $checks = count(check_registry::get_checks(null, true, sections::PACKS[sections::SECURITY]));
        [$met, $total] = self::controls_met();
        return [
            'sectionhead' => [
                'kicker' => get_string('nav:security', $component),
                'headline' => $headline,
                'note' => get_string('section:security:note', $component),
                'tabs' => $tabs,
            ],
            'sectiontile' => $total ? [
                'label' => get_string('security:view:frameworks', $component),
                'value' => $met . '/' . $total,
                'note' => get_string('section:security:controlsmet', $component),
                'meter' => main_dashboard::meter((int) round($met * 100 / $total)),
                'url' => sections::get_tabs(sections::SECURITY)['frameworks']->out(false),
            ] : null,
            'seeall' => $checks ? [
                'text' => get_string('section:security:seeall', $component, $checks),
                'url' => sections::get_tabs(sections::SECURITY)['checks']->out(false),
            ] : null,
            'stall' => null,
            'scormcard' => null,
        ];
    }

    /**
     * Courses with the most learners at high risk, from the last Course progress refresh.
     *
     * @return array|null
     */
    private static function export_stall(): ?array {
        global $DB;
        $pass = dataset::get_complete_pass('progress');
        if (!$pass) {
            return null;
        }
        $high = (int) (new risk_score())->get('risk_band_high');
        $rows = $DB->get_records_sql(
            "SELECT courseid, COUNT(1) AS learners
               FROM {" . progress::TABLE . "}
              WHERE pass = :pass AND risk >= :high
           GROUP BY courseid
           ORDER BY COUNT(1) DESC, courseid",
            ['pass' => $pass, 'high' => $high],
            0,
            self::STALL_COURSES
        );
        if (!$rows) {
            return null;
        }
        $names = $DB->get_records_list('course', 'id', array_keys($rows), '', 'id, fullname');
        $most = (int) reset($rows)->learners;
        $items = [];
        foreach (array_values($rows) as $i => $row) {
            $items[] = [
                'name' => isset($names[$row->courseid]) ? format_string($names[$row->courseid]->fullname) : '',
                'learners' => (int) $row->learners,
                'width' => (int) round($row->learners * 100 / $most),
                'first' => $i === 0,
            ];
        }
        return [
            'rows' => $items,
            'url' => (new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'courseprogress']))->out(false),
        ];
    }

    /**
     * SCORM packages analyzed, activities that need attention and the first problem.
     *
     * @return array|null
     */
    private static function export_scorm(): ?array {
        global $DB;
        $scorm = dashboard_data::get_scorm_summary();
        if (!$scorm['analyzed'] && !$scorm['attention']) {
            return null;
        }
        $text = null;
        $checks = array_keys(check_registry::get_checks(null, true, [base_check::PACK_SCORM]));
        if ($scorm['attention'] && $checks) {
            [$insql, $params] = $DB->get_in_or_equal($checks, SQL_PARAMS_NAMED);
            $params['open'] = finding::STATUS_OPEN;
            $records = $DB->get_records_select(
                'local_chronifycompliance_finding',
                "status = :open AND cmid IS NOT NULL AND checkid {$insql}",
                $params,
                'severity DESC, id',
                '*',
                0,
                1
            );
            if ($records) {
                $text = finding::from_record(reset($records))->get_message();
            }
        }
        return [
            'analyzed' => $scorm['analyzed'],
            'attention' => $scorm['attention'],
            'text' => $text,
            'url' => sections::get_tabs(sections::COMPLETION)['scorm']->out(false),
        ];
    }
}
