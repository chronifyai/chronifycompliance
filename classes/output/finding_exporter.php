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
use local_chronifycompliance\fix\fix_log;
use local_chronifycompliance\local\page;
use moodle_url;

/**
 * Exports findings, for templates and for web services.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finding_exporter {
    /** @var string[] Severity names by value. */
    public const SEVERITIES = [
        base_check::SEVERITY_CRITICAL => 'critical',
        base_check::SEVERITY_WARNING => 'warning',
        base_check::SEVERITY_INFO => 'info',
    ];
    /** @var string[] Pill classes by severity (styles.css). */
    public const BADGES = [
        'critical' => 'lcd-pill lcd-pill-critical',
        'warning' => 'lcd-pill lcd-pill-warning',
        'info' => 'lcd-pill lcd-pill-info',
    ];

    /**
     * A finding prepared for templates.
     *
     * @param finding $finding
     * @param \course_modinfo|null $modinfo
     * @param array $caps Keys canfix and canignore.
     * @return array
     */
    public static function export(finding $finding, ?\course_modinfo $modinfo, array $caps): array {
        $check = check_registry::get_check($finding->checkid);
        $severity = self::SEVERITIES[$finding->severity] ?? 'info';
        $item = [
            'id' => (int) $finding->id,
            'checkid' => $finding->checkid,
            'checkname' => $check ? $check->get_name() : $finding->checkid,
            'checkdesc' => $check ? $check->get_description() : '',
            'message' => $finding->get_message(),
            'severitylabel' => get_string('severity:' . $severity, 'local_chronifycompliance'),
            'badgeclass' => self::BADGES[$severity],
            'canfix' => $caps['canfix'] && $finding->fixable && $finding->is_open(),
            'canignore' => $caps['canignore'] && $finding->is_open(),
            'canreopen' => $caps['canignore'] && $finding->status === finding::STATUS_IGNORED,
            'status' => $finding->status,
            'ignorereason' => $finding->ignorereason,
            'timeignored' => $finding->timeignored ? userdate($finding->timeignored) : null,
            'cmname' => null,
            'cmurl' => null,
            'editurl' => null,
            'editlabel' => null,
            'scormurl' => null,
            'fixlogid' => null,
            'guidedurl' => null,
            'asked' => null,
            'countstoward' => \local_chronifycompliance\framework\counts_toward::for_check($finding->checkid),
            'coreref' => $check instanceof \local_chronifycompliance\check\core_import_check
                ? (string) ($finding->details['ref'] ?? '') : null,
        ];
        if ($finding->cmid && $modinfo) {
            $cms = $modinfo->get_cms();
            if (isset($cms[$finding->cmid])) {
                $cm = $cms[$finding->cmid];
                $item['cmname'] = $cm->get_formatted_name();
                $item['cmurl'] = $cm->url ? $cm->url->out(false) : null;
                $item['editurl'] = (new moodle_url('/course/modedit.php', ['update' => $cm->id]))->out(false);
                if ($cm->modname === 'scorm') {
                    $item['scormurl'] = page::keep_origin(
                        new moodle_url('/local/chronifycompliance/scorm.php', ['cmid' => $cm->id])
                    )->out(false);
                }
            }
        }
        // Site findings can point at the Moodle setting that fixes them.
        if (!$item['editurl'] && !empty($finding->details['url'])) {
            $item['editurl'] = (string) $finding->details['url'];
            // A finding may name its own link, for example a report filtered to the people it is about.
            $urlstr = (string) ($finding->details['urlstr'] ?? '');
            if ($urlstr !== '' && get_string_manager()->string_exists($urlstr, $finding->component)) {
                $item['editlabel'] = get_string($urlstr, $finding->component);
            }
        }
        if ($item['canfix'] && $check instanceof \local_chronifycompliance\check\guided_fix) {
            $item['guidedurl'] = (new moodle_url('/local/chronifycompliance/guided.php', ['id' => $finding->id]))->out(false);
        }
        $item['explainurl'] = $finding->is_open() ? chat_view::explain_url((int) $finding->id) : null;
        $item['planadd'] = $finding->is_open() ? plan_view::add_button(
            'finding',
            (int) $finding->id,
            get_string('plan:addto', 'local_chronifycompliance'),
            'dropdown-item'
        ) : null;
        if ($finding->status === finding::STATUS_OPEN) {
            $item['asked'] = \local_chronifycompliance\fixhelp\expert::get_asked_label((int) $finding->id, $finding->courseid);
        }
        if ($finding->status === finding::STATUS_FIXED && $caps['canfix']) {
            $log = fix_log::get_latest_active((int) $finding->id);
            $item['fixlogid'] = $log ? (int) $log->id : null;
        }
        return self::add_main_action($item);
    }

    /**
     * One main action per card, by fix level: Preview fix (or Start setup for a guided fix), Undo, Reopen, Fix it for
     * me (SCORM package problems), Set up (activity settings), the SCORM analysis, or Fix it for me when there is
     * nothing else. The other actions go in the card's menu.
     *
     * @param array $item
     * @return array
     */
    public static function add_main_action(array $item): array {
        $main = null;
        $open = ($item['status'] ?? '') === finding::STATUS_OPEN && !empty($item['id']);
        if (!empty($item['guidedurl'])) {
            $main = 'guided';
        } else if ($item['canfix']) {
            $main = 'fix';
        } else if ($item['fixlogid']) {
            $main = 'undo';
        } else if ($item['canreopen']) {
            $main = 'reopen';
        } else if ($open && $item['scormurl']) {
            // A package problem the plugin cannot fix: a guided fix or an expert; the SCORM analysis goes in the menu.
            $main = 'fixforme';
        } else if ($item['scormurl']) {
            $main = 'scorm';
        } else if ($item['editurl']) {
            $main = 'setup';
        } else if ($open) {
            $main = 'fixforme';
        }
        foreach (['guided', 'fix', 'undo', 'reopen', 'scorm', 'setup'] as $action) {
            $item['main' . $action] = $main === $action;
        }
        $item['fixforme'] = $main === 'fixforme'
            ? self::fix_for_me(get_string('dashboard:fixforme', 'local_chronifycompliance'), (int) $item['id'], 'btn-primary')
            : null;
        // A problem whose main action opens a setting also offers the guided fix and an expert, in the menu.
        $item['menufixforme'] = $open && $main === 'setup' ? self::fix_for_me('', (int) $item['id']) : null;
        $item['menuedit'] = $item['editurl'] && $main !== 'setup';
        $item['menuscorm'] = $item['scormurl'] && $main !== 'scorm';
        return $item;
    }

    /**
     * Context of the Fix it for me button (template fix_for_me), which opens the guided fix and Ask an expert.
     *
     * @param string $label
     * @param int $findingid Finding the panel is about.
     * @param string $classes Button classes.
     * @return array
     */
    public static function fix_for_me(string $label, int $findingid, string $classes = 'btn-outline-secondary btn-sm'): array {
        return ['label' => $label, 'classes' => $classes, 'findingid' => $findingid,
            'contextid' => \context_system::instance()->id];
    }

    /**
     * A finding for web services.
     *
     * @param finding $finding
     * @return array
     */
    public static function export_for_api(finding $finding): array {
        $check = check_registry::get_check($finding->checkid);
        return [
            'id' => (int) $finding->id,
            'courseid' => $finding->courseid,
            'cmid' => $finding->cmid,
            'checkid' => $finding->checkid,
            'checkname' => $check ? $check->get_name() : $finding->checkid,
            'severity' => $finding->severity,
            'status' => $finding->status,
            'message' => $finding->get_message(),
            'fixable' => $finding->fixable,
            'details' => json_encode($finding->details),
            'timecreated' => $finding->timecreated,
            'lastseen' => $finding->lastseen,
        ];
    }
}
