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

/**
 * The Fix it for me panel: choose a guided fix or an expert, the steps, the Check again result, the email to the
 * experts, and the question after the mail app opens.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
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
     * @param array $args For the result view: state and others.
     * @return array
     */
    public static function export(finding $finding, string $view, array $args = []): array {
        $view = in_array($view, self::VIEWS, true) ? $view : 'choose';
        $guide = guide_builder::build($finding);
        $summary = $guide->export(progress::get((int) $finding->id));
        $severity = finding_exporter::SEVERITIES[$finding->severity] ?? 'info';
        $data = [
            'findingid' => (int) $finding->id,
            'message' => $finding->get_message(),
            'severity' => $severity,
            'severitylabel' => get_string('severity:' . $severity, 'local_chronifycompliance'),
            'expertname' => expert::NAME,
            'expertaddress' => expert::ADDRESS,
            'replyhours' => expert::REPLY_HOURS,
            'helpurl' => (new \moodle_url('/local/chronifycompliance/help.php', null, 'fixhelp'))->out(false),
            'guide' => $summary,
            'view' . $view => true,
        ];
        if ($view === 'choose') {
            $check = check_registry::get_check($finding->checkid);
            $data['intro'] = $check ? $check->get_description() : '';
        } else if ($view === 'result') {
            $state = (string) ($args['state'] ?? recheck::OPEN);
            $data['state' . $state] = true;
            $data['checkedat'] = userdate(time(), get_string('strftimetime', 'langconfig'));
            $data['others'] = (int) ($args['others'] ?? 0);
        } else if ($view === 'expert') {
            $data += self::export_expert($finding, ($args['scope'] ?? '') === 'criticals');
        }
        return $data;
    }

    /**
     * The email form: this problem and the other open problems of the same course (or every open critical problem
     * of the site, all ticked), the sender and the site line.
     *
     * @param finding $finding
     * @param bool $criticals Every open critical problem of the site.
     * @return array
     */
    private static function export_expert(finding $finding, bool $criticals = false): array {
        if ($criticals) {
            $problems = array_map(fn(finding $f) => self::problem($f, true), self::get_criticals(self::CRITICALS));
            $subject = get_string(
                'fixhelp:email:subject',
                'local_chronifycompliance',
                get_string('dashboard:fixallcriticals', 'local_chronifycompliance')
            );
            return self::sender() + ['problems' => $problems, 'subject' => $subject];
        }
        $others = array_filter(
            finding_store::get_course_findings($finding->courseid),
            fn(finding $f) => (int) $f->id !== (int) $finding->id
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
            'subject' => get_string(
                'fixhelp:email:subject',
                'local_chronifycompliance',
                check_registry::get_check($finding->checkid)?->get_name() . ' (' . $place . ')'
            ),
        ];
    }

    /**
     * Sender, recipient and site line of the email.
     *
     * @return array
     */
    private static function sender(): array {
        global $USER;
        return [
            'username' => fullname($USER),
            'useremail' => $USER->email,
            'siteline' => expert::site_line(),
            'emailto' => get_string('fixhelp:email:to', 'local_chronifycompliance', expert::NAME . ' <' . expert::ADDRESS . '>'),
        ];
    }

    /**
     * Open critical problems of the site, site problems first.
     *
     * @param int $limit
     * @return finding[]
     */
    public static function get_criticals(int $limit): array {
        global $DB;
        $records = $DB->get_records(
            'local_chronifycompliance_finding',
            ['status' => finding::STATUS_OPEN, 'severity' => \local_chronifycompliance\check\base_check::SEVERITY_CRITICAL],
            'courseid, id',
            '*',
            0,
            $limit
        );
        return array_values(array_map(fn($r) => finding::from_record($r), $records));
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
