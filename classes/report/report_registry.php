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

namespace local_chronifycompliance\report;

/**
 * The ready reports, found in the report\reports namespace, in list order.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_registry {
    /** @var base_report[]|null Reports by id. */
    private static ?array $reports = null;

    /**
     * All reports that can be shown on this site, by id, in list order.
     *
     * @return base_report[]
     */
    public static function get_reports(): array {
        if (self::$reports === null) {
            $reports = [];
            $classes = \core_component::get_component_classes_in_namespace('local_chronifycompliance', 'report\\reports');
            foreach (array_keys($classes) as $classname) {
                $reflection = new \ReflectionClass($classname);
                if (!$reflection->isAbstract() && $reflection->isSubclassOf(base_report::class)) {
                    $report = new $classname();
                    $reports[$report->get_id()] = $report;
                }
            }
            uasort($reports, fn(base_report $a, base_report $b) => $a->get_order() <=> $b->get_order());
            self::$reports = $reports;
        }
        // A report that needs another plugin shows once it is installed, and only while its feature is on.
        return array_filter(
            self::$reports,
            fn(base_report $report) => $report->is_available() && \local_chronifycompliance\local\features::report_on($report)
        );
    }

    /**
     * The reports a person may open: every report for leaders, the reports made for their view for others.
     *
     * @param \local_chronifycompliance\local\scope|null $scope Current user when null.
     * @return base_report[]
     */
    public static function get_allowed_reports(?\local_chronifycompliance\local\scope $scope = null): array {
        $scope ??= \local_chronifycompliance\local\scope::for_user();
        return array_filter(self::get_reports(), fn(base_report $report) => $report->allowed($scope));
    }

    /**
     * One report.
     *
     * @param string $id
     * @return base_report|null
     */
    public static function get_report(string $id): ?base_report {
        return self::get_reports()[$id] ?? null;
    }
}
