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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\plugins\advisories;
use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\plugins\upgrade;

/**
 * Tool: add-on plugins at risk and readiness for the next Moodle version.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugins_upgrades extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'plugins_upgrades';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'The site\'s add-on plugins and the next Moodle versions: for each plugin its release, whether a newer  ' .
            'release exists, known security advisories, whether it looks abandoned (no release in 3 years) and  ' .
            'its verdict for the target version (ready, update, undeclared, norelease, waiting). Only from the  ' .
            'site\'s own plugin list and Moodle\'s update check.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_PROBLEMS;
    }

    /**
     * Site figures are for people who see the whole site.
     *
     * @return bool
     */
    public function site_only(): bool {
        return true;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        $targets = upgrade::targets();
        $target = $targets[0] ?? null;
        $rows = [];
        foreach (installed::addons() as $p) {
            $advisories = advisories::affecting($p);
            $rows[] = ['plugin' => $p->name, 'component' => $p->component, 'release' => $p->release ?: null,
                'newer_release' => $p->newer ? (string) $p->newer->release : null, 'advisories' => count($advisories),
                'abandoned' => installed::abandoned($p, $context->now),
                'verdict_for_target' => $target ? upgrade::verdict($p, $target) : null];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['addon_plugins' => count($rows), 'with_advisories' => count(array_filter(
            $rows,
            fn($x) => $x['advisories'] > 0
        )),
            'abandoned' => count(array_filter($rows, fn($x) => $x['abandoned'])), 'current_version' =>
            installed::branch_name(installed::current_branch()),
                'target_version' => $target ? installed::branch_name($target) : null];
        $r->data_of('plugins');
        $r->source(get_string('section:tab:plugins', 'local_chronifycompliance'), context::url(
            'security.php',
            ['tab' => 'plugins']
        ));
        $r->source(get_string('section:tab:upgrade', 'local_chronifycompliance'), context::url(
            'security.php',
            ['tab' => 'upgrade']
        ));
        return $r;
    }
}
