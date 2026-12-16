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
use local_chronifycompliance\framework\evaluator;
use local_chronifycompliance\framework\framework;
use local_chronifycompliance\framework\loader;
use local_chronifycompliance\framework\result_store;
use local_chronifycompliance\framework\review_store;
use local_chronifycompliance\local\setup;
use moodle_url;
use renderer_base;

/**
 * Security and Compliance workspace, Frameworks view: each control of a chosen framework, its Moodle status and
 * the checks behind it. Reads the stored framework results (evaluates once if there are none yet).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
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
    /** @var array Values and errors of the review form after a failed submit. */
    protected array $reviewform = [];
    /** @var bool Whether Contact Kanonik shows in the page (no JavaScript). */
    protected bool $contact = false;

    /**
     * Constructor.
     *
     * @param string $frameworkid Framework to show; the first chosen one when empty or not chosen.
     * @param string $sort status (Not met first) or control (framework order).
     * @param array $reviewform Values and errors of the review form after a failed submit, or open => true.
     * @param bool $contact Show Contact Kanonik in the page.
     */
    public function __construct(string $frameworkid = '', string $sort = 'status', array $reviewform = [], bool $contact = false) {
        $this->frameworkid = $frameworkid;
        $this->sort = in_array($sort, self::SORTS, true) ? $sort : 'status';
        $this->reviewform = $reviewform;
        $this->contact = $contact;
    }

    /**
     * About this framework: what it is, the official text, who prepared the mapping and the review for this site.
     *
     * @param framework $framework
     * @param array $form Values and errors of the review form after a failed submit.
     * @return array
     */
    public static function export_about(framework $framework, array $form = []): array {
        global $USER;
        $component = 'local_chronifycompliance';
        $manager = get_string_manager();
        $state = review_store::state($framework);
        $review = $state['review'];
        $data = [
            'desc' => $manager->string_exists('framework:' . $framework->id . ':desc', $component)
                ? get_string('framework:' . $framework->id . ':desc', $component) : '',
            'heading' => str_contains($framework->name, $framework->version) || $framework->version === ''
                ? $framework->name : $framework->name . ', ' . $framework->version,
            'scope' => $framework->scope,
            'officialurl' => $framework->source,
            'kanonikurl' => 'https://kanonik.ai',
            'mapping' => get_string('frameworks:mapping', $component, (object) [
                'revision' => $framework->revision, 'date' => $framework->prepared_month()]),
            'state' => $state['state'],
            'none' => $state['state'] === review_store::NONE,
            'done' => $state['state'] === review_store::DONE,
            'updated' => $state['state'] === review_store::UPDATED,
            'tag' => get_string('frameworks:review:' . $state['state'] . ':tag', $component),
        ];
        if ($review) {
            $a = (object) [
                'name' => s($review->name) . ($review->role ? ', ' . s($review->role) : ''),
                'date' => userdate($review->timecreated, get_string('strftimedate', 'langconfig')),
                'revision' => s($review->revision),
                'old' => s($review->revision),
            ];
            if ($state['state'] === review_store::DONE) {
                $data['text'] = get_string('frameworks:review:done', $component, $a);
                $data['note'] = $review->note ? get_string('frameworks:review:notelabel', $component, s($review->note)) : '';
            } else {
                $a->revision = s($framework->revision);
                $data['text'] = get_string('frameworks:review:updated', $component, $a);
                $data['changed'] = $state['changed']
                    ? get_string('frameworks:review:changedlist', $component, implode(', ', $state['changed'])) : '';
            }
        } else {
            $data['text'] = get_string('frameworks:review:none', $component);
        }
        $data['form'] = [
            'actionurl' => (new moodle_url('/local/chronifycompliance/frameworks.php', ['fw' => $framework->id]))->out(false),
            'reviewurl' => (new moodle_url(
                '/local/chronifycompliance/frameworks.php',
                ['fw' => $framework->id, 'review' => 1],
                'lcc-fw-review-form'
            ))->out(false),
            'sesskey' => sesskey(),
            'frameworkid' => $framework->id,
            'title' => get_string('frameworks:review:title', $component, $framework->name),
            'kicker' => get_string('frameworks:review:kicker', $component, $framework->name),
            'name' => $form['name'] ?? fullname($USER),
            'role' => $form['role'] ?? '',
            'note' => $form['note'] ?? '',
            'checked' => !empty($form['checked']),
            'nameerror' => $form['nameerror'] ?? '',
            'checkerror' => $form['checkerror'] ?? '',
            'open' => !empty($form),
            'mapping' => $data['mapping'],
            'exportreview' => get_string('export:reviewed', $component, (object) [
                'name' => s($form['name'] ?? fullname($USER)), 'revision' => s($framework->revision),
                'date' => userdate(time(), get_string('strftimedate', 'langconfig'))]),
        ];
        return $data;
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
     * Open problems of the framework's checks, worst first, by check id.
     *
     * @param framework $framework
     * @return array Check id => finding[].
     */
    public static function get_open_findings(framework $framework): array {
        global $DB;
        $ids = $framework->get_check_ids();
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $params['open'] = finding::STATUS_OPEN;
        $records = $DB->get_records_select(
            'local_chronifycompliance_finding',
            "status = :open AND checkid {$insql}",
            $params,
            'severity DESC, id'
        );
        $byid = [];
        foreach ($records as $record) {
            $byid[$record->checkid][] = finding::from_record($record);
        }
        return $byid;
    }

    /**
     * Open problems behind a control that is not met or partly met: those of its checks with a problem found.
     *
     * @param array $result Stored result of the control.
     * @param array $open See get_open_findings().
     * @param int $limit
     * @return finding[]
     */
    public static function get_gap_findings(array $result, array $open, int $limit = 20): array {
        if (!in_array($result['status'] ?? '', [evaluator::NOT_MET, evaluator::PARTLY], true)) {
            return [];
        }
        $findings = [];
        foreach ($result['checks'] ?? [] as $checkid => $state) {
            if (($state['state'] ?? '') === 'fail') {
                array_push($findings, ...($open[$checkid] ?? []));
            }
        }
        return array_slice($findings, 0, $limit);
    }

    /**
     * Everything the email about a control needs: the framework, the control, its status, how many controls are met
     * and the open problems behind it. Null when the control has no open problem to ask about.
     *
     * @param string $frameworkid
     * @param string $controlid
     * @return array|null Keys framework, control, status, met, total, findings.
     */
    public static function get_gap(string $frameworkid, string $controlid): ?array {
        $framework = loader::get($frameworkid);
        if (!$framework) {
            return null;
        }
        $results = result_store::get($framework->id);
        $met = 0;
        $total = 0;
        $found = null;
        foreach ($framework->controls as $control) {
            if ($control->is_outside()) {
                continue;
            }
            $total++;
            $status = $results[$control->id]['status'] ?? evaluator::NOT_CHECKED;
            $met += $status === evaluator::MET ? 1 : 0;
            if ($control->id === $controlid) {
                $found = $control;
            }
        }
        if (!$found) {
            return null;
        }
        $result = $results[$found->id] ?? [];
        $findings = self::get_gap_findings($result, self::get_open_findings($framework));
        if (!$findings) {
            return null;
        }
        return ['framework' => $framework, 'control' => $found, 'status' => $result['status'], 'met' => $met,
            'total' => $total, 'findings' => $findings];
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
            'sectiontabs' => $output->render(new section_tabs(\local_chronifycompliance\local\sections::SECURITY, 'frameworks')),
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
        $open = self::get_open_findings($framework);
        $checks = check_registry::get_checks();
        $order = array_flip(evaluator::STATUSES);
        $counts = array_fill_keys(evaluator::STATUSES, 0);
        $rows = [];
        $time = 0;
        $position = 0;
        foreach ($framework->controls as $control) {
            if ($control->is_outside()) {
                // The page shows what Moodle can show; Kanonik covers the controls outside Moodle.
                continue;
            }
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
                'anchor' => \local_chronifycompliance\framework\counts_toward::anchor($control->id),
                'clause' => $control->clause,
                'clauselabel' => $control->clause
                    ? get_string('frameworks:clause', $component, $framework->clauseprefix . $control->id) : '',
                'evidence' => [],
                'position' => $position++,
                'expert' => null,
            ];
            // Ask Kanonik Experts to help close a control that is not met, starting from its worst open problem.
            if ($gap = self::get_gap_findings($result, $open, 1)) {
                $row['expert'] = finding_exporter::fix_for_me(
                    get_string('fixhelp:option:expert', $component),
                    (int) $gap[0]->id
                ) + ['view' => 'expert', 'scope' => 'control', 'team' => null,
                    'framework' => $framework->id, 'control' => $control->id];
            }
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
            $rows[] = $row;
        }
        if ($this->sort === 'status') {
            usort($rows, fn($a, $b) => [$order[$a['status']], $a['position']] <=> [$order[$b['status']], $b['position']]);
        }

        $checked = $counts[evaluator::MET] + $counts[evaluator::PARTLY] + $counts[evaluator::NOT_MET];
        $summary = get_string('frameworks:summary', $component, (object) [
            'met' => $counts[evaluator::MET],
            'partly' => $counts[evaluator::PARTLY],
            'notmet' => $counts[evaluator::NOT_MET],
        ]);
        if ($counts[evaluator::NOT_CHECKED]) {
            $summary .= ' ' . get_string('frameworks:summarynotchecked', $component, $counts[evaluator::NOT_CHECKED]);
        }
        $invite = invitation::for_page('security', new moodle_url('https://kanonik.ai'));
        // With controls not met, one line offers a free review with Kanonik.
        $offerline = $counts[evaluator::NOT_MET] ? \local_chronifycompliance\review\offer::line('frameworks') : null;
        $sorts = [];
        foreach (self::SORTS as $sort) {
            $sorts[] = ['label' => get_string('frameworks:sort:' . $sort, $component), 'active' => $sort === $this->sort,
                'url' => (new moodle_url($url, ['fw' => $framework->id, 'sort' => $sort]))->out(false)];
        }

        $total = array_sum($counts);
        $bar = [];
        foreach (
            [evaluator::MET => 'ink', evaluator::PARTLY => 'warn', evaluator::NOT_MET => 'crit',
                evaluator::NOT_CHECKED => 'grey'] as $key => $fill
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
            'about' => self::export_about($framework, $this->reviewform),
            'kanonik' => $output->render(new kanonik_contact(
                'frameworks',
                new moodle_url('/local/chronifycompliance/frameworks.php', ['fw' => $framework->id]),
                $this->contact
            )),
            'source' => $framework->source,
            'evaluated' => $time ? get_string('frameworks:evaluated', $component, data_age::format_time($time)) : '',
            'sorts' => $sorts,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'exportpdfurl' => (new moodle_url(
                '/local/chronifycompliance/frameworkexport.php',
                ['fw' => $framework->id, 'format' => 'pdf']
            ))->out(false),
            'exportcsvurl' => (new moodle_url(
                '/local/chronifycompliance/frameworkexport.php',
                ['fw' => $framework->id, 'format' => 'csv']
            ))->out(false),
            'invitation' => $offerline ? $output->render_from_template('local_chronifycompliance/offer_line', $offerline)
                : ($invite ? $output->render($invite) : null),
        ];
    }
}
