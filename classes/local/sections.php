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
use local_chronifycompliance\fixhelp\expert;
use moodle_url;

/**
 * The sections of the side menu that have their own dashboard and pages inside: Completion, and Security and Compliance.
 *
 * Each section has a dashboard (its first tab), the packs its score counts and the expert team that helps with it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sections {
    /** @var string Completion section. */
    public const COMPLETION = 'completion';
    /** @var string Security and Compliance section. */
    public const SECURITY = 'security';

    /** @var array Section => the packs its score counts. */
    public const PACKS = [
        self::COMPLETION => [base_check::PACK_COMPLETION, base_check::PACK_SCORM],
        self::SECURITY => [base_check::PACK_SECURITY, base_check::PACK_SITE],
    ];

    /** @var string[] Section => the expert team that helps with it. */
    public const TEAMS = [
        self::COMPLETION => expert::TEAM_CHRONIFY,
        self::SECURITY => expert::TEAM_CHRONIFY,
    ];

    /**
     * Whether a menu item is a section with pages inside.
     *
     * @param string $key Menu key.
     * @return bool
     */
    public static function is_section(string $key): bool {
        return isset(self::PACKS[$key]);
    }

    /**
     * The pages of a section, in tab order.
     *
     * @param string $section One of the section constants.
     * @return moodle_url[] Tab key => address.
     */
    public static function get_tabs(string $section): array {
        $base = '/local/chronifycompliance/';
        $on = fn(string $feature) => features::on($feature);
        if ($section === self::COMPLETION) {
            // Tabs of features that are off are left out.
            return array_filter([
                'dashboard' => new moodle_url($base . 'completion.php'),
                'courses' => $on('completionchecks') || $on('scormchecks')
                    ? new moodle_url($base . 'completion.php', ['tab' => 'courses']) : null,
                'scorm' => $on('scormchecks')
                    ? new moodle_url($base . 'completion.php', ['tab' => 'courses', 'view' => 'scorm']) : null,
            ]);
        }
        if ($section === self::SECURITY) {
            return array_filter([
                'dashboard' => new moodle_url($base . 'security.php'),
                'checks' => $on('securitychecks') || $on('sitehealth')
                    ? new moodle_url($base . 'security.php', ['tab' => 'checks']) : null,
                'upgrade' => $on('upgrades') ? new moodle_url($base . 'security.php', ['tab' => 'upgrade']) : null,
                'plugins' => $on('upgrades') ? new moodle_url($base . 'security.php', ['tab' => 'plugins']) : null,
                'frameworks' => $on('frameworks') ? new moodle_url($base . 'frameworks.php') : null,
            ]);
        }
        return [];
    }

    /**
     * Name of a tab.
     *
     * @param string $tab Tab key.
     * @return string
     */
    public static function get_tab_name(string $tab): string {
        return get_string('section:tab:' . $tab, 'local_chronifycompliance');
    }

    /**
     * The section a pack belongs to.
     *
     * @param string $pack
     * @return string|null
     */
    public static function section_of_pack(string $pack): ?string {
        foreach (self::PACKS as $section => $packs) {
            if (in_array($pack, $packs, true)) {
                return $section;
            }
        }
        return null;
    }
}
