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

namespace local_chronifycompliance\fixhelp;

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\scorm\inspector;
use local_chronifycompliance\scorm\package_analyzer;
use moodle_url;

/**
 * Builds the guided fix for a finding: steps written for that check and, for SCORM packages, for the
 * authoring tool detected in the package. Checks without their own steps get the setting to open and Check again.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class guide_builder {
    /** @var array SCORM checks fixed by republishing the package: check id => [topic, minutes]. */
    public const PACKAGE_TOPICS = [
        'scormnostatus' => ['report', 20],
        'scormgradenoscore' => ['report', 20],
        'scormstage' => ['stage', 15],
        'scormheavy' => ['heavy', 30],
        'scormsuspenddata' => ['suspend', 15],
        'scormmultibuild' => ['builds', 45],
    ];
    /** @var string[] Authoring tools with their own steps; others get the general steps. */
    public const TOOLS = ['storyline', 'rise', 'captivate', 'ispring'];

    /** @var string */
    private const COMPONENT = 'local_chronifycompliance';

    /**
     * The guided fix for a finding.
     *
     * @param finding $finding
     * @return guide
     */
    public static function build(finding $finding): guide {
        if (isset(self::PACKAGE_TOPICS[$finding->checkid]) && $finding->cmid) {
            $guide = self::package_guide($finding);
            if ($guide) {
                return $guide;
            }
        }
        if ($finding->checkid === 'cronstale') {
            return self::cron_guide();
        }
        return self::general_guide($finding);
    }

    /**
     * Steps for a SCORM package that must be published again.
     *
     * @param finding $finding
     * @return guide|null Null when the activity is gone.
     */
    private static function package_guide(finding $finding): ?guide {
        $modinfo = get_fast_modinfo($finding->courseid);
        $cms = $modinfo->get_cms();
        if (!isset($cms[$finding->cmid]) || $cms[$finding->cmid]->modname !== 'scorm') {
            return null;
        }
        $cm = $cms[$finding->cmid];
        [$topic, $minutes] = self::PACKAGE_TOPICS[$finding->checkid];
        $inspection = inspector::inspect($cm, inspector::MODE_READ);
        $tool = (array) ($inspection['package']['tool'] ?? []);
        $toolid = in_array($tool['tool'] ?? '', self::TOOLS, true) ? $tool['tool'] : 'generic';
        $toolname = self::tool_name((string) ($tool['label'] ?? ''), (string) ($tool['version'] ?? ''));
        $name = $cm->get_formatted_name();

        $note = $toolid !== 'generic' && $toolname !== ''
            ? get_string('fixhelp:note:tool', self::COMPONENT, $toolname) : null;
        $guide = new guide(get_string('fixhelp:title:' . $topic, self::COMPONENT, $name), $minutes, $note);

        $download = $guide->add(new step(
            'download',
            get_string('fixhelp:step:download', self::COMPONENT),
            get_string('fixhelp:step:download:text', self::COMPONENT)
        ));
        $file = package_analyzer::get_package_file(\context_module::instance($cm->id));
        if ($file) {
            $download->link(
                moodle_url::make_pluginfile_url(
                    $file->get_contextid(),
                    'mod_scorm',
                    'package',
                    $file->get_itemid(),
                    $file->get_filepath(),
                    $file->get_filename(),
                    true
                ),
                get_string('fixhelp:link:download', self::COMPONENT)
            );
        }

        $authortext = self::tool_string($toolid, $topic);
        $change = $guide->add(new step(
            'author',
            get_string('fixhelp:step:' . $topic, self::COMPONENT),
            $authortext,
            step::WHO_AUTHOR
        ));
        self::add_package_values($change, $finding, $topic, $tool);

        $guide->add(new step(
            'upload',
            get_string('fixhelp:step:upload', self::COMPONENT),
            get_string('fixhelp:step:upload:text', self::COMPONENT)
        ))
            ->link(
                new moodle_url('/course/modedit.php', ['update' => $cm->id]),
                get_string('fixhelp:link:scormsettings', self::COMPONENT)
            );
        self::add_check($guide);
        return $guide;
    }

    /**
     * Tool name for the note: the version alone when it already names the tool (Storyline 360 3.90),
     * otherwise the tool and the version.
     *
     * @param string $label Tool name, for example Articulate Storyline.
     * @param string $version Detected version.
     * @return string
     */
    public static function tool_name(string $label, string $version): string {
        $words = preg_split('/\s+/', trim($label)) ?: [];
        $last = (string) end($words);
        if ($version !== '' && $last !== '' && stripos($version, $last) !== false) {
            return $version;
        }
        return trim($label . ' ' . $version);
    }

    /**
     * Steps written for one authoring tool, or the general steps.
     *
     * @param string $toolid Tool id or generic.
     * @param string $topic
     * @return string
     */
    private static function tool_string(string $toolid, string $topic): string {
        $manager = get_string_manager();
        $key = 'fixhelp:tool:' . $toolid . ':' . $topic;
        if (!$manager->string_exists($key, self::COMPONENT)) {
            $key = 'fixhelp:tool:generic:' . $topic;
        }
        return get_string($key, self::COMPONENT);
    }

    /**
     * Values the course author sets, from the finding and the package.
     *
     * @param step $step
     * @param finding $finding
     * @param string $topic
     * @param array $tool Detected tool.
     */
    private static function add_package_values(step $step, finding $finding, string $topic, array $tool): void {
        $c = self::COMPONENT;
        if ($topic === 'report') {
            $mode = (string) ($tool['reportingmode'] ?? '');
            $now = $mode === '' ? get_string('fixhelp:value:notreported', $c) : self::format_mode($mode);
            $need = $finding->checkid === 'scormgradenoscore'
                ? get_string('fixhelp:value:passedfailed', $c) : get_string('fixhelp:value:anystatus', $c);
            $step->value(get_string('fixhelp:value:reportstatus', $c), $now, $need);
            if ($finding->checkid === 'scormgradenoscore') {
                $step->value(get_string('fixhelp:value:trackusing', $c), null, get_string('fixhelp:value:quizresult', $c));
            }
        } else if ($topic === 'suspend') {
            $step->value(get_string('fixhelp:value:scormversion', $c), 'SCORM 1.2', 'SCORM 2004');
        }
    }

    /**
     * A reporting mode as the tools show it: passed-incomplete becomes Passed / Incomplete.
     *
     * @param string $mode
     * @return string
     */
    public static function format_mode(string $mode): string {
        return implode(' / ', array_map(fn($part) => ucfirst($part), explode('-', $mode)));
    }

    /**
     * Steps to make cron run again.
     *
     * @return guide
     */
    private static function cron_guide(): guide {
        global $CFG;
        $c = self::COMPONENT;
        $guide = new guide(get_string('fixhelp:title:cron', $c), 15);
        $guide->add(new step(
            'server',
            get_string('fixhelp:step:cron', $c),
            get_string('fixhelp:step:cron:text', $c),
            step::WHO_IT
        ))->copy('* * * * * /usr/bin/php ' . $CFG->dirroot . '/admin/cli/cron.php >/dev/null');
        $guide->add(new step('tasks', get_string('fixhelp:step:crontasks', $c), get_string('fixhelp:step:crontasks:text', $c)))
            ->link(new moodle_url('/admin/tool/task/scheduledtasks.php'), get_string('fixhelp:link:tasks', $c));
        self::add_check($guide);
        return $guide;
    }

    /**
     * Steps for any check: what to change, the page to change it on, and Check again.
     *
     * @param finding $finding
     * @return guide
     */
    private static function general_guide(finding $finding): guide {
        $c = self::COMPONENT;
        $check = check_registry::get_check($finding->checkid);
        $guide = new guide($check ? $check->get_name() : $finding->checkid, 10);
        $step = $guide->add(new step(
            'change',
            get_string('fixhelp:step:change', $c),
            $check ? $check->get_description() : $finding->get_message()
        ));
        $url = self::settings_url($finding, $check ? $check->get_pack() : '');
        if ($url) {
            $step->link($url, get_string('fixhelp:link:settings', $c));
        }
        self::add_check($guide);
        return $guide;
    }

    /**
     * The Moodle page where the finding is fixed.
     *
     * @param finding $finding
     * @param string $pack Check pack.
     * @return moodle_url|null
     */
    public static function settings_url(finding $finding, string $pack): ?moodle_url {
        if ($finding->cmid) {
            $cms = get_fast_modinfo($finding->courseid)->get_cms();
            if (isset($cms[$finding->cmid])) {
                return new moodle_url('/course/modedit.php', ['update' => $finding->cmid]);
            }
        }
        if (!empty($finding->details['url'])) {
            return new moodle_url((string) $finding->details['url']);
        }
        if ($finding->courseid !== (int) SITEID) {
            return $pack === 'completion' ? new moodle_url('/course/completion.php', ['id' => $finding->courseid])
                : new moodle_url('/course/edit.php', ['id' => $finding->courseid]);
        }
        return null;
    }

    /**
     * The last step: Check again, done with the panel's button.
     *
     * @param guide $guide
     */
    private static function add_check(guide $guide): void {
        $guide->add(new step(
            'check',
            get_string('fixhelp:step:check', self::COMPONENT),
            get_string('fixhelp:step:check:text', self::COMPONENT)
        ))->no_tick();
    }
}
