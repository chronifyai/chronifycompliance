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
use local_chronifycompliance\local\scan_manager;
use local_chronifycompliance\local\sections;
use local_chronifycompliance\score\health_score;
use moodle_url;
use renderer_base;

/**
 * Main dashboard: overall score, pack tiles, 12 week trend and the top 3 actions, with the Not set up,
 * Scanning and Paused states. Reads only the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class main_dashboard implements \core\output\named_templatable, \renderable {
    /** @var int Actions shown. */
    public const ACTIONS = 5;
    /** @var int Actions shown on the Overview, across the site. */
    public const OVERVIEW_ACTIONS = 3;
    /** @var string[] Severity number => name. */
    private const SEVERITIES = [
        base_check::SEVERITY_CRITICAL => 'critical',
        base_check::SEVERITY_WARNING => 'warning',
        base_check::SEVERITY_INFO => 'info',
    ];

    /** @var string[] Section => invitation shown at the bottom of its dashboard. */
    private const INVITATIONS = [
        sections::COMPLETION => ['completion', 'https://chronifyai.com'],
        sections::SECURITY => ['compliance', 'https://chronifyai.com'],
    ];

    /**
     * Constructor.
     *
     * @param string|null $section A section's dashboard ({@see sections}), or null for the whole site.
     */
    public function __construct(
        /** @var string|null Section, or null for the whole site. */
        protected ?string $section = null
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/main_dashboard';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $context = \context_system::instance();
        $canscan = has_capability('local/chronifycompliance:runscan', $context);
        $active = scan_manager::get_active_scan();
        $lastaudit = (int) $DB->get_field_sql('SELECT MAX(timeaudited) FROM {local_chronifycompliance_audit}');
        $setup = !$lastaudit && !$active;

        $data = [
            'dataage' => $output->render(new data_age(null, $lastaudit ?: null)),
            'notsetup' => $setup,
            'scanning' => $active !== null,
            'paused' => scan_manager::is_paused(),
            'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'local_chronifycompliance']))->out(false),
            'canscan' => $canscan,
            'cancancel' => $canscan && $active !== null,
            'scanurl' => (new moodle_url('/local/chronifycompliance/index.php'))->out(false),
            'issection' => $this->section !== null,
            'frameworksurl' => (new moodle_url('/local/chronifycompliance/frameworks.php'))->out(false),
            'kanonikcontacturl' => (new moodle_url(
                '/local/chronifycompliance/frameworks.php',
                ['contact' => 1],
                'lcc-kanonik-form'
            ))->out(false),
            'sesskey' => sesskey(),
            'invitation' => null,
            'setupdone' => \local_chronifycompliance\local\setup::is_done(),
            'setupurl' => (new moodle_url('/local/chronifycompliance/setup.php'))->out(false),
        ];
        if ($setup) {
            return $data;
        }

        if ($this->section !== null) {
            $section = health_score::section(sections::PACKS[$this->section]);
            $score = (object) ['overall' => $section->score, 'status' => $section->status, 'packs' => $section->packs];
            $points = $section->points;
            $history = health_score::section_history(sections::PACKS[$this->section]);
        } else {
            $score = health_score::site();
            $points = health_score::site_breakdown();
            $history = health_score::history(health_score::OVERALL, 12);
        }
        $data['score'] = $this->export_score($score, $history);
        // The Overview leads to the sections: their packs, buttons and cards are on their own dashboards.
        $overview = $this->section === null;
        $data['packs'] = $overview ? [] : $this->export_packs($score);
        $trend = $this->export_trend($history);
        // The Overview shows the trend in its Health score panel.
        $data['trend'] = $this->section === sections::COMPLETION || $overview ? null : $trend;
        $data['actions'] = $this->export_actions($points);
        $data['hasactions'] = (bool) $data['actions'];
        $data['frameworks'] = $this->section === sections::SECURITY ? $this->export_frameworks() : [];
        $data['hasframeworks'] = (bool) $data['frameworks'];
        // Fix all criticals on a section's dashboard: an email to ChronifyAI Experts about that section's critical problems.
        // The button shows only when the section has critical problems.
        $criticals = array_sum(array_map(fn($pack) => (int) $pack->critical, (array) ($score->packs ?? [])));
        $data['fixallcriticals'] = [];
        if (!$overview) {
            $packs = sections::PACKS[$this->section];
            $count = fix_help::count_criticals($packs);
            $first = $count ? fix_help::get_criticals(1, $packs) : [];
            if ($first) {
                $data['fixallcriticals'][] = finding_exporter::fix_for_me(
                    get_string(
                        'dashboard:fixcriticals:' . $this->section . ($count === 1 ? ':one' : ''),
                        'local_chronifycompliance',
                        $count
                    ),
                    (int) reset($first)->id,
                    'lcc-btn-lime'
                ) + ['view' => 'expert', 'scope' => 'criticals', 'team' => sections::TEAMS[$this->section],
                    'section' => $this->section];
            }
        }
        $data['hasfixallcriticals'] = (bool) $data['fixallcriticals'];
        // Explain all criticals: one plan for the section's critical problems, from Ask Chronify.
        $data['explaincriticalsurl'] = $data['fixallcriticals'] ? chat_view::explain_url(0, $this->section) : null;
        $data['score'] += $this->export_ruler($score, $points, $criticals);
        if ($overview) {
            $plugins = plugins_overview::export($output);
            $data['overview'] = section_dashboard::export_overview($score, $output, [
                'notifications' => has_capability(notifications_view::CAPABILITY, $context)
                    ? notifications_dashboard::overview_panel() : null,
                'upgrade' => $plugins['upgrade'],
                'plugins' => $plugins['plugins'],
                'health' => $this->health_panel($trend),
                'scan' => $active !== null ? ['cancancel' => $data['cancancel'], 'scanurl' => $data['scanurl'],
                    'sesskey' => $data['sesskey']] : null,
            ]);
            $data['week'] = section_dashboard::export_week();
            $data['offer'] = self::offer_card($score, $criticals);
            // The card already makes the offer; the line under Do these first is for when it is put away.
            $data['offerline'] = $data['offer'] ? null : \local_chronifycompliance\review\offer::line('criticals');
        } else {
            [$invitekey, $inviteurl] = self::INVITATIONS[$this->section];
            $invite = invitation::for_page($invitekey, new moodle_url($inviteurl));
            $data['invitation'] = $invite ? $output->render($invite) : null;
            $data += section_dashboard::export($this->section, $output);
        }
        return $data;
    }

    /**
     * The free review card on the Overview, or null when it does not show.
     *
     * @param \stdClass $score See health_score::site().
     * @param int $criticals Critical problems open.
     * @return array|null
     */
    private static function offer_card(\stdClass $score, int $criticals): ?array {
        $offer = '\local_chronifycompliance\review\offer';
        if (!$offer::card($score->overall)) {
            return null;
        }
        $c = 'local_chronifycompliance';
        return [
            'kicker' => get_string('offer:kicker', $c),
            'title' => get_string('offer:title', $c, $score->overall),
            'text' => $criticals ? get_string('offer:text', $c, $criticals) : get_string('offer:text:nocriticals', $c),
            'geturl' => $offer::page()->out(false),
            'notnowurl' => $offer::page(['action' => 'notnow', 'sesskey' => sesskey()])->out(false),
            'neverurl' => $offer::page(['action' => 'never', 'sesskey' => sesskey()])->out(false),
        ];
    }

    /**
     * Overall score card.
     *
     * @param \stdClass $score See health_score::site().
     * @param \stdClass[] $history Stored scores, oldest first.
     * @return array
     */
    private function export_score(\stdClass $score, array $history): array {
        $component = 'local_chronifycompliance';
        $change = null;
        $lastweek = null;
        foreach ($history as $row) {
            if ((int) $row->timecreated <= time() - 6 * DAYSECS) {
                $lastweek = (int) $row->score;
            }
        }
        if ($score->overall !== null && $lastweek !== null) {
            $diff = $score->overall - $lastweek;
            $change = $diff > 0 ? get_string('dashboard:score:up', $component, $diff)
                : ($diff < 0 ? get_string('dashboard:score:down', $component, -$diff)
                : get_string('dashboard:score:same', $component));
        }
        return [
            'label' => $this->section !== null ? get_string('section:' . $this->section . ':score', $component)
                : get_string('dashboard:score', $component),
            'value' => $score->overall,
            'hasvalue' => $score->overall !== null,
            'status' => $score->status,
            'statuslabel' => $score->status ? get_string('score:' . $score->status, $component) : null,
            'change' => $change,
        ];
    }

    /**
     * One tile per pack, in display order. Packs without enabled checks show that they have none yet.
     *
     * @param \stdClass $score
     * @return array
     */
    private function export_packs(\stdClass $score): array {
        $component = 'local_chronifycompliance';
        // Each pack opens the page of its section that lists its problems.
        $tabs = [
            base_check::PACK_SECURITY => 'checks',
            base_check::PACK_COMPLETION => 'courses',
            base_check::PACK_SITE => 'checks',
            base_check::PACK_SCORM => 'scorm',
        ];
        $tiles = [];
        foreach (base_check::get_packs() as $pack) {
            $section = sections::section_of_pack($pack);
            if ($this->section !== null && $section !== $this->section) {
                continue;
            }
            $url = sections::get_tabs($section)[$tabs[$pack]] ?? null;
            $result = $score->packs[$pack] ?? null;
            $tile = [
                'pack' => $pack,
                'name' => base_check::get_pack_name($pack),
                'hasscore' => $result !== null,
                'score' => $result->score ?? null,
                'url' => $url ? $url->out(false) : null,
                'severity' => 'none',
                'meter' => self::meter($result->score ?? null),
            ];
            if ($result === null) {
                $tile['note'] = get_string('dashboard:pack:nochecks', $component);
            } else if ($result->critical) {
                $tile['note'] = get_string('dashboard:pack:critical', $component, $result->critical);
                $tile['severity'] = 'critical';
            } else if ($result->warning) {
                $tile['note'] = get_string(
                    $result->warning === 1 ? 'dashboard:pack:warning' : 'dashboard:pack:warnings',
                    $component,
                    $result->warning
                );
                $tile['severity'] = 'warning';
            } else {
                $tile['note'] = get_string('dashboard:pack:nocritical', $component);
                $tile['severity'] = 'good';
            }
            $tiles[] = $tile;
        }
        return $tiles;
    }

    /**
     * The last 12 weekly scores as a line chart, or a note when there are fewer than two.
     *
     * @param \stdClass[] $history Stored scores, oldest first.
     * @return array
     */
    private function export_trend(array $history): array {
        $history = array_values($history);
        if (count($history) < 2) {
            return ['haschart' => false, 'title' => $this->section !== null
                ? get_string('section:' . $this->section . ':trend', 'local_chronifycompliance')
                : get_string('dashboard:trend', 'local_chronifycompliance')];
        }
        $format = get_string('strftimedateshort', 'langconfig');
        $count = count($history);
        $points = [];
        foreach ($history as $i => $row) {
            $points[] = round($i * 240 / ($count - 1), 1) . ',' . round(60 - ((int) $row->score) * 56 / 100, 1);
        }
        $first = reset($history);
        $last = end($history);
        [$lastx, $lasty] = explode(',', end($points));
        return [
            'title' => $this->section !== null ? get_string('section:' . $this->section . ':trend', 'local_chronifycompliance')
                : get_string('dashboard:trend', 'local_chronifycompliance'),
            'haschart' => true,
            'points' => implode(' ', $points),
            'lastx' => (float) $lastx - 4,
            'lasty' => (float) $lasty - 4,
            'first' => userdate($first->timecreated, $format) . ' · ' . (int) $first->score,
            'last' => userdate($last->timecreated, $format) . ' · ' . (int) $last->score,
            'label' => get_string('dashboard:trend:label', 'local_chronifycompliance', [
                'from' => (int) $first->score, 'to' => (int) $last->score, 'weeks' => $count]),
            'from' => (int) $first->score,
            'to' => (int) $last->score,
            'weeks' => $count,
        ];
    }

    /**
     * Points as shown: whole points, or "less than 1".
     *
     * @param float $points
     * @return string
     */
    public static function format_points(float $points): string {
        return $points < 0.5 ? get_string('dashboard:points:less', 'local_chronifycompliance')
            : get_string('dashboard:points', 'local_chronifycompliance', (int) round($points));
    }

    /**
     * The open problems that would raise the score most, each with one main action.
     *
     * @param array $points Check id => points, largest first.
     * @return array
     */
    private function export_actions(array $points): array {
        global $DB;
        $component = 'local_chronifycompliance';
        if (!$points) {
            return [];
        }
        $stats = $DB->get_records_sql(
            "SELECT checkid, MAX(severity) AS severity, COUNT(1) AS total, COUNT(DISTINCT courseid) AS courses,
                    SUM(fixable) AS fixable, MIN(id) AS firstid, MIN(courseid) AS courseid
               FROM {local_chronifycompliance_finding}
              WHERE status = :open
           GROUP BY checkid",
            ['open' => finding::STATUS_OPEN]
        );
        $pages = workspace_nav::get_pages();
        $actions = [];
        foreach ($points as $checkid => $lost) {
            $check = check_registry::get_check($checkid);
            $stat = $stats[$checkid] ?? null;
            if (!$check || !$stat) {
                continue;
            }
            $severity = self::SEVERITIES[(int) $stat->severity] ?? 'info';
            $action = [
                'checkid' => $checkid,
                'severity' => $severity,
                'severitylabel' => get_string('severity:' . $severity, $component),
                'points' => self::format_points($lost),
                'gain' => $lost < 0.5 ? '<1' : '+' . (int) round($lost),
                'description' => $check->get_description(),
                // Each problem shows where it belongs: its pack on a section, its section on the Overview.
                'tag' => $this->section !== null ? base_check::get_pack_name($check->get_pack())
                    : get_string('nav:' . sections::section_of_pack($check->get_pack()), $component),
                'fixid' => null,
                'url' => null,
                'linktext' => null,
            ];
            $single = (int) $stat->total === 1;
            if ($check->get_scope() === base_check::SCOPE_SITE || $single) {
                $record = $DB->get_record('local_chronifycompliance_finding', ['id' => $stat->firstid]);
                $action['text'] = finding::from_record($record)->get_message();
            } else {
                $action['text'] = get_string('dashboard:action:courses', $component, [
                    'name' => $check->get_name(), 'courses' => (int) $stat->courses]);
            }
            if ($single && (int) $stat->fixable && $check instanceof \local_chronifycompliance\check\guided_fix) {
                // A fix that needs decisions opens its wizard.
                $action['url'] = (new moodle_url('/local/chronifycompliance/guided.php', ['id' => $stat->firstid]))->out(false);
                $action['linktext'] = get_string('guided:start', $component);
            } else if ($single && (int) $stat->fixable) {
                $action['fixid'] = (int) $stat->firstid;
            } else if ($check->get_scope() !== base_check::SCOPE_SITE && (int) $stat->courses === 1) {
                $action['url'] = (new moodle_url('/local/chronifycompliance/course.php', ['id' => $stat->courseid,
                    'tab' => 'problems']))->out(false);
                $action['linktext'] = get_string('dashboard:action:opencourse', $component);
            } else if ($check->get_scope() !== base_check::SCOPE_SITE && isset($pages['completion'])) {
                $action['url'] = (new moodle_url($pages['completion'], ['checkid' => $checkid]))->out(false);
                $action['linktext'] = get_string('dashboard:action:review', $component);
            }
            $action['hasmain'] = $action['fixid'] || $action['url'];
            $action['explainurl'] = chat_view::explain_url((int) $stat->firstid);
            $action['fixforme'] = $action['hasmain'] ? null
                : finding_exporter::fix_for_me(get_string('dashboard:fixforme', $component), (int) $stat->firstid);
            $actions[] = $action;
            if (count($actions) === ($this->section === null ? self::OVERVIEW_ACTIONS : self::ACTIONS)) {
                break;
            }
        }
        return $actions;
    }

    /**
     * The score as a ruler: where the site is, where healthy starts, and where it lands once the criticals are fixed.
     *
     * @param \stdClass $score
     * @param array $points Check id => points.
     * @param int $criticals Open critical findings.
     * @return array
     */
    private function export_ruler(\stdClass $score, array $points, int $criticals): array {
        global $DB;
        $component = 'local_chronifycompliance';
        if ($score->overall === null) {
            return ['ruler' => null, 'headline' => null];
        }
        $severity = $DB->get_records_sql_menu(
            "SELECT checkid, MAX(severity) FROM {local_chronifycompliance_finding} WHERE status = :open GROUP BY checkid",
            ['open' => finding::STATUS_OPEN]
        );
        $gain = 0.0;
        foreach ($points as $checkid => $lost) {
            if ((int) ($severity[$checkid] ?? 0) === base_check::SEVERITY_CRITICAL) {
                $gain += $lost;
            }
        }
        $now = (int) $score->overall;
        $projected = min(100, (int) round($now + $gain));
        $healthy = health_score::HEALTHY;
        $prefix = $this->section !== null ? 'section:' . $this->section . ':headline' : 'dashboard:headline';
        if ($criticals && $projected > $now) {
            $headline = get_string($prefix . ':criticals', $component, ['count' => $criticals, 'projected' => $projected]);
        } else if ($now >= $healthy) {
            $headline = get_string($prefix . ':healthy', $component);
        } else {
            $headline = get_string($prefix . ':queue', $component);
        }
        return [
            'headline' => $headline,
            'ruler' => [
                'now' => $now,
                'healthy' => $healthy,
                'projected' => $projected > $now ? $projected : null,
                'gainwidth' => max(0, $projected - $now),
                'nowalign' => $now >= 90 ? 'end' : ($now <= 10 ? 'start' : 'middle'),
                'gainalign' => $projected >= 95 ? 'end' : 'middle',
                // The projected score sits on the end of the scale: it replaces the 100 label.
                'hidemax' => $projected >= 95 && $projected > $now,
                'label' => get_string('dashboard:ruler:label', $component, [
                    'now' => $now, 'healthy' => $healthy, 'projected' => $projected]),
            ],
        ];
    }

    /**
     * Met, partly met and not met controls of each chosen framework.
     *
     * @return array
     */
    private function export_frameworks(): array {
        $component = 'local_chronifycompliance';
        $rows = [];
        foreach (frameworks_view::get_chosen() as $id => $framework) {
            $counts = \local_chronifycompliance\framework\result_store::get_summary($id)['counts'];
            // Controls outside Moodle are left out: the plugin can neither check nor fix them.
            unset($counts[\local_chronifycompliance\framework\evaluator::OUTSIDE]);
            $total = array_sum($counts);
            if (!$total) {
                continue;
            }
            $met = $counts[\local_chronifycompliance\framework\evaluator::MET];
            $partly = $counts[\local_chronifycompliance\framework\evaluator::PARTLY];
            $rows[] = [
                'name' => $framework->name,
                'met' => $met,
                'total' => $total,
                'partly' => $partly,
                'rest' => $total - $met - $partly,
                'label' => get_string('dashboard:framework:label', $component, [
                    'name' => $framework->name, 'met' => $met, 'partly' => $partly, 'total' => $total]),
                'url' => (new moodle_url('/local/chronifycompliance/frameworks.php', ['fw' => $id]))->out(false),
            ];
        }
        return $rows;
    }

    /**
     * Ten segments for a pack meter, filled up to the score.
     *
     * @param int|null $score
     * @return array
     */
    public static function meter(?int $score): array {
        $on = $score === null ? 0 : (int) round($score / 10);
        return array_map(fn($i) => ['on' => $i < $on], range(0, 9));
    }

    /**
     * The Health score panel of the Overview: the change over the stored weeks and the chart.
     *
     * @param array $trend From export_trend().
     * @return array
     */
    private function health_panel(array $trend): array {
        $component = 'local_chronifycompliance';
        if (empty($trend['haschart'])) {
            $panel = section_dashboard::panel(
                'health',
                get_string('overview:health:title:wait', $component),
                get_string('dashboard:trend:wait', $component),
                [],
                get_string('overview:health', $component),
                ''
            );
            return $panel;
        }
        $change = $trend['to'] - $trend['from'];
        $a = (object) ['points' => abs($change), 'weeks' => $trend['weeks']];
        $title = get_string('overview:health:' . ($change > 0 ? 'up' : ($change < 0 ? 'down' : 'same'))
            . (abs($change) === 1 ? ':one' : ''), $component, $a);
        $panel = section_dashboard::panel('health', $title, $trend['title'], [], get_string('overview:health', $component), '');
        $panel['chart'] = $trend;
        return $panel;
    }
}
