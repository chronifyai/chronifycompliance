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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\fixhelp\expert;
use local_chronifycompliance\fixhelp\guide_builder;
use local_chronifycompliance\fixhelp\progress;
use local_chronifycompliance\fixhelp\recheck;
use local_chronifycompliance\local\finding_store;
use local_chronifycompliance\local\sections;

/**
 * The Fix it for me panel: choose a guided fix or an expert, the steps, the Check again result, the email to the
 * experts, and the question after the mail app opens.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fix_help {
    /** @var string[] Views of the panel. */
    public const VIEWS = ['choose', 'guided', 'result', 'expert', 'sent'];
    /** @var int Other open problems of the same course offered in the email. */
    public const MORE = 10;
    /** @var int Critical problems in the Fix all criticals email. */
    public const CRITICALS = 20;

    /**
     * Context of the template local_chronifycompliance/fix_help.
     *
     * @param finding $finding
     * @param string $view One of VIEWS.
     * @param array $args For the result view: state and others. For the email: scope (criticals or control), team
     *     (criticals), framework and control (control).
     * @return array
     */
    public static function export(finding $finding, string $view, array $args = []): array {
        $view = in_array($view, self::VIEWS, true) ? $view : 'choose';
        $guide = guide_builder::build($finding);
        $summary = $guide->export(progress::get((int) $finding->id));
        $severity = finding_exporter::SEVERITIES[$finding->severity] ?? 'info';
        $scope = (string) ($args['scope'] ?? '');
        $section = sections::is_section((string) ($args['section'] ?? '')) ? (string) $args['section'] : null;
        $team = match ($scope) {
            'criticals' => expert::TEAM_CHRONIFY,
            'control' => expert::TEAM_KANONIK,
            default => expert::team_for_check($finding->checkid),
        };
        $data = [
            'findingid' => (int) $finding->id,
            'message' => $finding->get_message(),
            'severity' => $severity,
            'severitylabel' => get_string('severity:' . $severity, 'local_chronifycompliance'),
            'team' => $team,
            'expertname' => expert::name($team),
            'expertaddress' => expert::address($team),
            'replyhours' => expert::REPLY_HOURS,
            'helpurl' => (new \moodle_url('/local/chronifycompliance/help.php', null, 'fixhelp'))->out(false),
            'guide' => $summary,
            'view' . $view => true,
        ];
        if ($view === 'choose') {
            $check = check_registry::get_check($finding->checkid);
            $data['intro'] = $check ? $check->get_description() : '';
            $data['teamsnote'] = get_string('fixhelp:teams', 'local_chronifycompliance', [
                'kanonik' => expert::name(expert::TEAM_KANONIK), 'chronify' => expert::name(expert::TEAM_CHRONIFY)]);
        } else if ($view === 'result') {
            $state = (string) ($args['state'] ?? recheck::OPEN);
            $data['state' . $state] = true;
            $data['checkedat'] = userdate(time(), get_string('strftimetime', 'langconfig'));
            $data['others'] = (int) ($args['others'] ?? 0);
        } else if ($view === 'expert') {
            if ($scope === 'criticals') {
                $data += self::export_criticals($section);
            } else if (
                $scope === 'control' && ($gap = frameworks_view::get_gap(
                    (string) ($args['framework'] ?? ''),
                    (string) ($args['control'] ?? '')
                ))
            ) {
                $data += self::export_control($gap);
            } else {
                $data += self::export_expert($finding, $team);
            }
            $data['emailto'] = get_string('fixhelp:email:to', 'local_chronifycompliance', expert::name($team) . ' <'
                . expert::address($team) . '>');
            $data['hello'] = $data['hello'] ?? get_string('fixhelp:email:hello', 'local_chronifycompliance');
            $data['title'] = $data['title'] ?? get_string('fixhelp:expert:title', 'local_chronifycompliance', expert::name($team));
        }
        return $data;
    }

    /**
     * The email form: this problem and the other open problems of the same course that the same team helps with,
     * the sender and the site line.
     *
     * @param finding $finding
     * @param string $team
     * @return array
     */
    private static function export_expert(finding $finding, string $team): array {
        $others = array_filter(
            finding_store::get_course_findings($finding->courseid),
            fn(finding $f) => (int) $f->id !== (int) $finding->id && expert::team_for_check($f->checkid) === $team
        );
        $problems = [self::problem($finding, true)];
        foreach (array_slice($others, 0, self::MORE) as $other) {
            $problems[] = self::problem($other, false);
        }
        $context = $finding->courseid === (int) SITEID ? \context_system::instance()
            : \context_course::instance($finding->courseid);
        $place = $finding->courseid === (int) SITEID ? format_string(get_site()->fullname, true, ['context' => $context])
            : format_string(get_course($finding->courseid)->fullname, true, ['context' => $context]);
        return self::sender() + [
            'problems' => $problems,
            'onlyteam' => $team === expert::TEAM_KANONIK,
            'subject' => get_string(
                'fixhelp:email:subject',
                'local_chronifycompliance',
                check_registry::get_check($finding->checkid)?->get_name() . ' (' . $place . ')'
            ),
        ];
    }

    /**
     * The email to ChronifyAI Experts about every open critical problem of a section (or of the site), all ticked.
     *
     * @param string|null $section A section key, or null for every pack.
     * @return array
     */
    private static function export_criticals(?string $section): array {
        $packs = $section ? sections::PACKS[$section] : null;
        $findings = self::get_criticals(self::CRITICALS, $packs);
        $count = self::count_criticals($packs);
        $key = $section ?? sections::COMPLETION;
        $team = expert::TEAM_CHRONIFY;
        $subject = get_string(
            'fixhelp:email:subject',
            'local_chronifycompliance',
            get_string('fixhelp:email:criticals:' . $key, 'local_chronifycompliance', $count)
        );
        return self::sender() + [
            'problems' => array_map(fn(finding $f) => self::problem($f, true), $findings),
            'subject' => $subject,
            'title' => get_string(
                'fixhelp:expert:title:criticals',
                'local_chronifycompliance',
                ['name' => expert::name($team), 'count' => $count]
            ),
            'otherteam' => $section ? get_string('fixhelp:expert:othersection:' . $section, 'local_chronifycompliance') : null,
        ];
    }

    /**
     * The email about a framework control that is not met: the framework, the control and the open problems behind
     * it, all ticked, to Kanonik Experts.
     *
     * @param array $gap See frameworks_view::get_gap().
     * @return array
     */
    private static function export_control(array $gap): array {
        $component = 'local_chronifycompliance';
        $framework = $gap['framework'];
        $control = $gap['control'];
        $intro = [
            get_string('fixhelp:email:framework', $component, ['name' => $framework->name, 'met' => $gap['met'],
                'total' => $gap['total']]),
            get_string('fixhelp:email:control', $component, ['id' => $control->id, 'title' => $control->title,
                'status' => get_string('framework:status:' . $gap['status'], $component)]),
            get_string('fixhelp:email:failing', $component),
        ];
        return self::sender() + [
            'problems' => array_map(fn(finding $f) => self::problem($f, true), $gap['findings']),
            'subject' => get_string('fixhelp:email:control:subject', $component, ['framework' => $framework->name,
                'control' => $control->id]),
            'hello' => get_string('fixhelp:email:hello:control', $component),
            'emailintro' => implode("\n", $intro),
            'controlnote' => get_string('fixhelp:expert:control:text', $component),
            'title' => get_string('fixhelp:expert:title:control', $component, ['name' => expert::name(expert::TEAM_KANONIK),
                'control' => str_replace('-', "\u{2011}", $control->id)]),
            'kicker' => get_string('fixhelp:expert:kicker:control', $component),
        ];
    }

    /**
     * Sender and site line of the email.
     *
     * @return array
     */
    private static function sender(): array {
        global $USER;
        return [
            'username' => fullname($USER),
            'useremail' => $USER->email,
            'siteline' => expert::site_line(),
        ];
    }

    /**
     * Where clause of the open critical problems of some packs.
     *
     * @param string[]|null $packs Packs, or null for every pack.
     * @return array [sql, params], or null sql when no check is in those packs.
     */
    private static function criticals_where(?array $packs): array {
        global $DB;
        $ids = array_keys(check_registry::get_checks(null, false, $packs));
        if (!$ids) {
            return [null, []];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params += ['open' => finding::STATUS_OPEN,
            'critical' => \local_chronifycompliance\check\base_check::SEVERITY_CRITICAL];
        return ["status = :open AND severity = :critical AND checkid {$insql}", $params];
    }

    /**
     * Open critical problems of some packs, site problems first.
     *
     * @param int $limit
     * @param string[]|null $packs Packs, or null for every pack.
     * @return finding[]
     */
    public static function get_criticals(int $limit, ?array $packs = null): array {
        global $DB;
        [$where, $params] = self::criticals_where($packs);
        if ($where === null) {
            return [];
        }
        $records = $DB->get_records_select('local_chronifycompliance_finding', $where, $params, 'courseid, id', '*', 0, $limit);
        return array_values(array_map(fn($r) => finding::from_record($r), $records));
    }

    /**
     * How many open critical problems some packs have.
     *
     * @param string[]|null $packs Packs, or null for every pack.
     * @return int
     */
    public static function count_criticals(?array $packs = null): int {
        global $DB;
        [$where, $params] = self::criticals_where($packs);
        return $where === null ? 0 : $DB->count_records_select('local_chronifycompliance_finding', $where, $params);
    }

    /**
     * One problem in the email form.
     *
     * @param finding $finding
     * @param bool $checked
     * @return array
     */
    private static function problem(finding $finding, bool $checked): array {
        $where = '';
        if ($finding->cmid) {
            $cms = get_fast_modinfo($finding->courseid)->get_cms();
            $where = isset($cms[$finding->cmid]) ? $cms[$finding->cmid]->get_formatted_name() : '';
        }
        return expert::line($finding, $where) + ['checked' => $checked];
    }
}
