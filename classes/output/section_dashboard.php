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
use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\framework\evaluator;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\local\dashboard_data;
use local_chronifycompliance\local\sections;
use local_chronifycompliance\report\risk_score;
use renderer_base;

/**
 * What a section's dashboard shows besides the score and the queue: its header with tabs, a third tile,
 * the link to every problem, and the section's own cards. Reads only the plugin's own tables.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_dashboard {
    /** @var int Courses in Where learners stall. */
    public const STALL_COURSES = 4;

    /**
     * Data for the main dashboard template of a section.
     *
     * @param string $section One of the sections constants.
     * @param renderer_base $output
     * @return array
     */
    public static function export(string $section, renderer_base $output): array {
        $tabs = $output->render(new section_tabs($section, 'dashboard'));
        if ($section === sections::COMPLETION) {
            return self::export_completion($tabs);
        }
        return self::export_security($tabs);
    }

    /**
     * Completion: courses that stop learners, healthy courses, where learners stall and SCORM packages.
     *
     * @param string $tabs Tabs HTML.
     * @return array
     */
    private static function export_completion(string $tabs): array {
        $component = 'local_chronifycompliance';
        $summary = dashboard_data::get_summary();
        $courses = sections::get_tabs(sections::COMPLETION)['courses'];
        $headline = $summary['critical'] ? get_string(
            $summary['critical'] === 1 ? 'completion:headline:one' : 'completion:headline:critical',
            $component,
            $summary['critical']
        ) : get_string('completion:headline:none', $component);
        $percent = $summary['audited'] ? (int) round($summary['healthy'] * 100 / $summary['audited']) : 0;
        return [
            'sectionhead' => [
                'kicker' => get_string('nav:completion', $component) . ' · ' . get_string('dashboard:status', $component, [
                    'audited' => $summary['audited'], 'courses' => $summary['courses']]),
                'headline' => $headline,
                'note' => get_string('section:completion:note', $component),
                'tabs' => $tabs,
            ],
            'sectiontile' => [
                'label' => get_string('section:completion:healthy', $component),
                'value' => $summary['healthy'],
                'note' => get_string('section:completion:checked', $component, $summary['audited']),
                'meter' => main_dashboard::meter($summary['audited'] ? $percent : null),
                'url' => (new \moodle_url($courses, ['view' => 'healthy']))->out(false),
            ],
            'seeall' => $summary['audited'] ? [
                'text' => get_string('section:completion:seeall', $component, $summary['audited']),
                'url' => $courses->out(false),
            ] : null,
            'stall' => self::export_stall(),
            'scormcard' => self::export_scorm(),
        ];
    }

    /**
     * Security and Compliance: critical problems, controls met and every security and site check.
     *
     * @param string $tabs Tabs HTML.
     * @return array
     */
    private static function export_security(string $tabs): array {
        $component = 'local_chronifycompliance';
        $critical = fix_help::count_criticals(sections::TEAMS[sections::SECURITY]);
        if ($critical) {
            $key = $critical === 1 ? 'section:security:title:one' : 'section:security:title';
            $headline = get_string($key, $component, $critical);
        } else {
            $headline = get_string('section:security:title:none', $component);
        }
        $checks = count(check_registry::get_checks(null, true, sections::PACKS[sections::SECURITY]));
        $met = 0;
        $total = 0;
        foreach (array_keys(frameworks_view::get_chosen()) as $id) {
            $counts = result_store::get_summary($id)['counts'];
            unset($counts[evaluator::OUTSIDE]);
            $met += $counts[evaluator::MET];
            $total += array_sum($counts);
        }
        return [
            'sectionhead' => [
                'kicker' => get_string('nav:security', $component),
                'headline' => $headline,
                'note' => get_string('section:security:note', $component),
                'tabs' => $tabs,
            ],
            'sectiontile' => $total ? [
                'label' => get_string('security:view:frameworks', $component),
                'value' => $met . '/' . $total,
                'note' => get_string('section:security:controlsmet', $component),
                'meter' => main_dashboard::meter((int) round($met * 100 / $total)),
                'url' => sections::get_tabs(sections::SECURITY)['frameworks']->out(false),
            ] : null,
            'seeall' => $checks ? [
                'text' => get_string('section:security:seeall', $component, $checks),
                'url' => sections::get_tabs(sections::SECURITY)['checks']->out(false),
            ] : null,
            'stall' => null,
            'scormcard' => null,
        ];
    }

    /**
     * Courses with the most learners at high risk, from the last Course progress refresh.
     *
     * @return array|null
     */
    private static function export_stall(): ?array {
        global $DB;
        $pass = dataset::get_complete_pass('progress');
        if (!$pass) {
            return null;
        }
        $high = (int) (new risk_score())->get('risk_band_high');
        $rows = $DB->get_records_sql(
            "SELECT courseid, COUNT(1) AS learners
               FROM {" . progress::TABLE . "}
              WHERE pass = :pass AND risk >= :high
           GROUP BY courseid
           ORDER BY COUNT(1) DESC, courseid",
            ['pass' => $pass, 'high' => $high],
            0,
            self::STALL_COURSES
        );
        if (!$rows) {
            return null;
        }
        $names = $DB->get_records_list('course', 'id', array_keys($rows), '', 'id, fullname');
        $most = (int) reset($rows)->learners;
        $items = [];
        foreach (array_values($rows) as $i => $row) {
            $items[] = [
                'name' => isset($names[$row->courseid]) ? format_string($names[$row->courseid]->fullname) : '',
                'learners' => (int) $row->learners,
                'width' => (int) round($row->learners * 100 / $most),
                'first' => $i === 0,
            ];
        }
        return [
            'rows' => $items,
            'url' => (new \moodle_url('/local/chronifycompliance/reports.php', ['report' => 'courseprogress']))->out(false),
        ];
    }

    /**
     * SCORM packages analyzed, activities that need attention and the first problem.
     *
     * @return array|null
     */
    private static function export_scorm(): ?array {
        global $DB;
        $scorm = dashboard_data::get_scorm_summary();
        if (!$scorm['analyzed'] && !$scorm['attention']) {
            return null;
        }
        $text = null;
        $checks = array_keys(check_registry::get_checks(null, true, [base_check::PACK_SCORM]));
        if ($scorm['attention'] && $checks) {
            [$insql, $params] = $DB->get_in_or_equal($checks, SQL_PARAMS_NAMED);
            $params['open'] = finding::STATUS_OPEN;
            $records = $DB->get_records_select(
                'local_chronifycompliance_finding',
                "status = :open AND cmid IS NOT NULL AND checkid {$insql}",
                $params,
                'severity DESC, id',
                '*',
                0,
                1
            );
            if ($records) {
                $text = finding::from_record(reset($records))->get_message();
            }
        }
        return [
            'analyzed' => $scorm['analyzed'],
            'attention' => $scorm['attention'],
            'text' => $text,
            'url' => sections::get_tabs(sections::COMPLETION)['scorm']->out(false),
        ];
    }
}
