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

namespace local_chronifycompliance\framework;

use local_chronifycompliance\local\setup;
use moodle_url;

/**
 * Which framework controls a check counts toward, so a finding can say what fixing it moves.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class counts_toward {
    /** @var array|null Check id => controls, per set of frameworks, for this request. */
    private static ?array $cache = null;

    /**
     * Controls of the given frameworks that a check gives evidence for.
     *
     * @param string $checkid
     * @param string[]|null $frameworkids Frameworks to look in; null for the ones the administrator chose.
     * @return array[] Each with framework, control, label (for example FERPA 99.12) and url (the control on the
     *     Frameworks page).
     */
    public static function for_check(string $checkid, ?array $frameworkids = null): array {
        $frameworkids ??= setup::get_frameworks();
        $key = implode(',', $frameworkids);
        if (!isset(self::$cache[$key])) {
            $map = [];
            foreach ($frameworkids as $id) {
                if (!$framework = loader::get($id)) {
                    continue;
                }
                foreach ($framework->controls as $control) {
                    foreach ($control->checks as $linked) {
                        $map[$linked][] = [
                            'framework' => $framework->id,
                            'control' => $control->id,
                            'label' => $framework->name . ' ' . $control->id,
                            'url' => (new moodle_url(
                                '/local/chronifycompliance/frameworks.php',
                                ['fw' => $framework->id],
                                self::anchor($control->id)
                            ))->out(false),
                        ];
                    }
                }
            }
            self::$cache[$key] = $map;
        }
        return self::$cache[$key][$checkid] ?? [];
    }

    /**
     * The labels in one line, for emails and plain text.
     *
     * @param string $checkid
     * @param string[]|null $frameworkids
     * @return string Empty when the check counts toward nothing chosen.
     */
    public static function line(string $checkid, ?array $frameworkids = null): string {
        return implode(', ', array_column(self::for_check($checkid, $frameworkids), 'label'));
    }

    /**
     * Anchor of a control's row on the Frameworks page.
     *
     * @param string $controlid
     * @return string
     */
    public static function anchor(string $controlid): string {
        return 'control-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($controlid)), '-');
    }

    /**
     * Forget what was worked out (frameworks chosen or loaded again).
     */
    public static function reset(): void {
        self::$cache = null;
    }
}
