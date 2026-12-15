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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\check\guided_fix;
use moodle_url;

/**
 * Where a problem links to, in one place: its guided setup when its check has one and the problem is open and fixable on
 * the site, otherwise its own card (on Security and Compliance for the site, on the course report's problems for a
 * course), where Fix it for me, Explain and Ask an expert are.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finding_link {
    /**
     * The guided setup of a problem, or null when it has none (or the person may not apply fixes).
     *
     * @param finding $finding
     * @return moodle_url|null
     */
    public static function guided(finding $finding): ?moodle_url {
        $check = check_registry::get_check($finding->checkid);
        if (
            !$check instanceof guided_fix || !$finding->is_open() || !$finding->fixable || empty($finding->id)
            || (int) $finding->courseid !== (int) SITEID
            || !has_capability('local/chronifycompliance:applyfix', \context_system::instance())
        ) {
            return null;
        }
        return new moodle_url('/local/chronifycompliance/guided.php', ['id' => $finding->id]);
    }

    /**
     * The problem's own card.
     *
     * @param finding $finding
     * @return moodle_url
     */
    public static function card(finding $finding): moodle_url {
        $anchor = 'finding-' . (int) ($finding->id ?? 0);
        if ((int) $finding->courseid === (int) SITEID) {
            return new moodle_url('/local/chronifycompliance/security.php', ['tab' => 'checks'], $anchor);
        }
        return new moodle_url(
            '/local/chronifycompliance/course.php',
            ['id' => $finding->courseid, 'tab' => 'problems'],
            $anchor
        );
    }

    /**
     * Where a problem opens: its guided setup when it has one, else its card.
     *
     * @param finding $finding
     * @return moodle_url
     */
    public static function url(finding $finding): moodle_url {
        return self::guided($finding) ?? self::card($finding);
    }

    /**
     * Where a problem opens, by its id; null when it is gone.
     *
     * @param int $findingid
     * @return moodle_url|null
     */
    public static function url_of(int $findingid): ?moodle_url {
        $finding = $findingid ? finding_store::get($findingid, IGNORE_MISSING) : null;
        return $finding ? self::url($finding) : null;
    }
}
