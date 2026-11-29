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
use local_chronifycompliance\framework\evaluator;
use local_chronifycompliance\framework\framework;
use local_chronifycompliance\framework\loader;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\local\setup;
use moodle_url;
use renderer_base;

/**
 * Security and Compliance workspace, Frameworks view: each control of a chosen framework, its Moodle status and
 * the checks behind it. Reads the stored framework results (evaluates once if there are none yet).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class frameworks_view implements \core\output\named_templatable, \renderable {
    /** @var string[] Pill class of each status. */
    public const PILLS = [
        evaluator::MET => 'lcd-pill-ok', evaluator::PARTLY => 'lcd-pill-warning', evaluator::NOT_MET => 'lcd-pill-critical',
        evaluator::NOT_CHECKED => 'lcd-pill-zero', evaluator::OUTSIDE => 'lcd-pill-zero',
    ];
    /** @var string[] Sort orders. */
    public const SORTS = ['status', 'control'];

    /** @var string Framework id asked for. */
    protected string $frameworkid;
    /** @var string Sort order. */
    protected string $sort;

    /**
     * Constructor.
     *
     * @param string $frameworkid Framework to show; the first chosen one when empty or not chosen.
     * @param string $sort status (Not met first) or control (framework order).
     */
    public function __construct(string $frameworkid = '', string $sort = 'status') {
        $this->frameworkid = $frameworkid;
        $this->sort = in_array($sort, self::SORTS, true) ? $sort : 'status';
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/frameworks_view';
    }

    /**
     * Frameworks the administrator chose that ship with the plugin, in wizard order.
     *
     * @return framework[]
     */
    public static function get_chosen(): array {
        $chosen = [];
        foreach (setup::get_frameworks() as $id) {
            if ($framework = loader::get($id)) {
                $chosen[$id] = $framework;
            }
        }
        return $chosen;
    }

    /**
     * Where to see a check's findings: the Security view group, or the workspace of its pack.
     *
     * @param base_check $check
     * @return moodle_url
     */
    public static function check_url(base_check $check): moodle_url {
        if ($check->get_pack() === base_check::PACK_SECURITY) {
            return new moodle_url(
                '/local/chronifycompliance/security.php',
                ['group' => security_view::group_of($check->get_id())]
            );
        }
        if ($check->get_pack() === base_check::PACK_SITE) {
            return new moodle_url('/local/chronifycompliance/index.php');
        }
        return new moodle_url('/local/chronifycompliance/completion.php', ['checkid' => $check->get_id()]);
    }

    /**
     * Results of a framework, evaluated now if none are stored yet.
     *
     * @param framework $framework
     * @return array Control id => result.
     */
    public static function get_results(framework $framework): array {
        $results = result_store::get($framework->id);
        if (!$results) {
            evaluator::evaluate_chosen([$framework->id]);
            $results = result_store::get($framework->id);
        }
        return $results;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_chronifycompliance';
        $url = new moodle_url('/local/chronifycompliance/frameworks.php');
        $chooseurl = (new moodle_url('/local/chronifycompliance/setup.php', ['step' => 2, 'return' => 'frameworks']))->out(false);
        $chosen = self::get_chosen();
        $data = [
            'securityurl' => (new moodle_url('/local/chronifycompliance/security.php'))->out(false),
            'chooseurl' => $chooseurl,
            'hasframeworks' => (bool) $chosen,
            'tabs' => [],
        ];
        if (!$chosen) {
            return $data;
        }
        $framework = $chosen[$this->frameworkid] ?? reset($chosen);
        foreach ($chosen as $id => $f) {
            $data['tabs'][] = ['name' => $f->name, 'active' => $id === $framework->id,
                'url' => (new moodle_url($url, ['fw' => $id]))->out(false)];
        }

        $results = self::get_results($framework);
        $checks = check_registry::get_checks();
        $order = array_flip(evaluator::STATUSES);
        $counts = array_fill_keys(evaluator::STATUSES, 0);
        $rows = [];
        $outside = [];
        $time = 0;
        $position = 0;
        foreach ($framework->controls as $control) {
            $result = $results[$control->id] ?? ['status' => evaluator::NOT_CHECKED, 'checks' => []];
            $time = max($time, (int) ($result['timeevaluated'] ?? 0));
            $status = $result['status'];
            $counts[$status]++;
            $row = [
                'id' => $control->id,
                'title' => $control->title,
                'text' => $control->text,
                'group' => $framework->groups[$control->group] ?? '',
                'status' => $status,
                'statuslabel' => get_string('framework:status:' . $status, $component),
                'pillclass' => 'lcd-pill ' . self::PILLS[$status],
                'note' => $control->note,
                'outside' => $control->outside,
                'evidence' => [],
                'position' => $position++,
            ];
            foreach ($result['checks'] ?? [] as $checkid => $state) {
                if (!isset($checks[$checkid])) {
                    continue;
                }
                $row['evidence'][] = [
                    'name' => $checks[$checkid]->get_name(),
                    'url' => self::check_url($checks[$checkid])->out(false),
                    'state' => $state['state'],
                    'statelabel' => get_string('framework:check:' . $state['state'], $component),
                    'problem' => in_array($state['state'], ['fail', 'ignored'], true),
                ];
            }
            if ($status === evaluator::OUTSIDE) {
                $outside[] = $row;
            } else {
                $rows[] = $row;
            }
        }
        if ($this->sort === 'status') {
            usort($rows, fn($a, $b) => [$order[$a['status']], $a['position']] <=> [$order[$b['status']], $b['position']]);
        }

        $checked = $counts[evaluator::MET] + $counts[evaluator::PARTLY] + $counts[evaluator::NOT_MET];
        $summary = get_string('frameworks:summary', $component, (object) [
            'met' => $counts[evaluator::MET],
            'partly' => $counts[evaluator::PARTLY],
            'notmet' => $counts[evaluator::NOT_MET],
            'outside' => $counts[evaluator::OUTSIDE],
        ]);
        if ($counts[evaluator::NOT_CHECKED]) {
            $summary .= ' ' . get_string('frameworks:summarynotchecked', $component, $counts[evaluator::NOT_CHECKED]);
        }
        $review = $framework->is_reviewed()
            ? get_string('frameworks:reviewed', $component, (object) $framework->review)
            : get_string('frameworks:notreviewed', $component);
        $invite = invitation::for_page('security', new moodle_url('https://kanonik.ai'));
        $sorts = [];
        foreach (self::SORTS as $sort) {
            $sorts[] = ['label' => get_string('frameworks:sort:' . $sort, $component), 'active' => $sort === $this->sort,
                'url' => (new moodle_url($url, ['fw' => $framework->id, 'sort' => $sort]))->out(false)];
        }

        $total = array_sum($counts);
        $bar = [];
        foreach (
            [evaluator::MET => 'ink', evaluator::PARTLY => 'warn', evaluator::NOT_MET => 'crit',
                evaluator::NOT_CHECKED => 'grey', evaluator::OUTSIDE => 'light'] as $key => $fill
        ) {
            $bar[] = ['fill' => $fill, 'value' => $counts[$key], 'key' => $key,
                'label' => get_string('frameworks:legend:' . $key, $component, $counts[$key])];
        }

        return $data + [
            'headline' => get_string('frameworks:headline', $component, ['name' => $framework->name,
                'met' => $counts[evaluator::MET], 'total' => $total]),
            'bar' => $bar,
            'barlabel' => $summary,
            'frameworkid' => $framework->id,
            'name' => $framework->name,
            'version' => $framework->version,
            'summary' => $summary,
            'checkedcount' => $checked,
            'scope' => $framework->scope,
            'review' => $review,
            'source' => $framework->source,
            'evaluated' => $time ? get_string('frameworks:evaluated', $component, data_age::format_time($time)) : '',
            'sorts' => $sorts,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'outside' => $outside,
            'outsidecount' => count($outside),
            'hasoutside' => (bool) $outside,
            'exportpdfurl' => (new moodle_url(
                '/local/chronifycompliance/frameworkexport.php',
                ['fw' => $framework->id, 'format' => 'pdf']
            ))->out(false),
            'exportcsvurl' => (new moodle_url(
                '/local/chronifycompliance/frameworkexport.php',
                ['fw' => $framework->id, 'format' => 'csv']
            ))->out(false),
            'invitation' => $invite ? $output->render($invite) : null,
        ];
    }
}
