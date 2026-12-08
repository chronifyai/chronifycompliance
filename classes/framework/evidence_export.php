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

use local_chronifycompliance\check\check_registry;

/**
 * Evidence export of a framework: PDF to hand to an auditor, CSV for spreadsheets or to import into Kanonik by hand.
 * Both come from the stored results, with site, date, framework version and mapping revision.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evidence_export {
    /** @var string[] CSV columns. */
    public const COLUMNS = ['framework', 'version', 'revision', 'group', 'control', 'title', 'status', 'evidence', 'covers',
        'evaluated'];

    /** @var framework Framework. */
    private framework $framework;
    /** @var array Stored results by control id. */
    private array $results;
    /** @var int Export time. */
    private int $now;

    /**
     * Constructor.
     *
     * @param framework $framework
     * @param int|null $now
     */
    public function __construct(framework $framework, ?int $now = null) {
        $this->framework = $framework;
        $this->results = \local_chronifycompliance\output\frameworks_view::get_results($framework);
        $this->now = $now ?? time();
    }

    /**
     * File name without extension.
     *
     * @return string
     */
    public function get_filename(): string {
        return clean_filename('evidence-' . $this->framework->id . '-' . date('Y-m-d', $this->now));
    }

    /**
     * One row per control, in framework order.
     *
     * @return array[] Keyed by COLUMNS.
     */
    public function get_rows(): array {
        $component = 'local_chronifycompliance';
        $checks = check_registry::get_checks();
        $rows = [];
        foreach ($this->framework->controls as $control) {
            if ($control->is_outside()) {
                // The export covers what Moodle can show; controls outside Moodle are left out.
                continue;
            }
            $result = $this->results[$control->id] ?? ['status' => evaluator::NOT_CHECKED, 'checks' => []];
            $evidence = [];
            foreach ($result['checks'] ?? [] as $checkid => $state) {
                $name = isset($checks[$checkid]) ? $checks[$checkid]->get_name() : $checkid;
                $text = $name . ': ' . get_string('framework:check:' . $state['state'], $component);
                if (!empty($state['open']) && empty($state['site'])) {
                    $text .= ' ' . get_string('export:courses', $component, (int) $state['courses']);
                }
                $evidence[] = $text;
            }
            $rows[] = [
                'framework' => $this->framework->name,
                'version' => $this->framework->version,
                'revision' => $this->framework->revision,
                'group' => $this->framework->groups[$control->group] ?? '',
                'control' => $control->id,
                'title' => $control->title,
                'status' => get_string('framework:status:' . $result['status'], $component),
                'evidence' => implode('; ', $evidence),
                'covers' => $control->note,
                'evaluated' => !empty($result['timeevaluated']) ? userdate(
                    (int) $result['timeevaluated'],
                    get_string('strftimedatetimeshort', 'langconfig')
                ) : '',
            ];
        }
        return $rows;
    }

    /**
     * Header facts shared by both formats.
     *
     * @return array Label => value.
     */
    public function get_facts(): array {
        global $CFG, $SITE;
        $component = 'local_chronifycompliance';
        $context = \context_system::instance();
        $summary = result_store::get_summary($this->framework->id);
        $counts = [];
        foreach (evaluator::STATUSES as $status) {
            if ($status !== evaluator::OUTSIDE) {
                $counts[] = get_string('framework:status:' . $status, $component) . ': ' . $summary['counts'][$status];
            }
        }
        return [
            get_string('export:site', $component) => format_string($SITE->fullname, true, ['context' => $context])
                . ' (' . $CFG->wwwroot . ')',
            get_string('export:date', $component) => userdate($this->now, get_string('strftimedatetime', 'langconfig')),
            get_string('export:framework', $component) => $this->framework->name . ' ' . $this->framework->version,
            get_string('export:revision', $component) => $this->framework->revision,
            get_string('export:prepared', $component) => get_string('frameworks:mapping', $component, (object) [
                'revision' => $this->framework->revision, 'date' => $this->framework->prepared_month()]),
            get_string('export:review', $component) => self::review_line($this->framework),
            get_string('export:moodle', $component) => $CFG->release,
            get_string('export:summary', $component) => implode(', ', $counts),
            get_string('export:scope', $component) => $this->framework->scope . ' '
                . get_string('frameworks:notastatement', $component),
        ];
    }

    /**
     * CSV content: the facts as comment lines are left out so the file loads as one table; every row repeats the
     * framework, version and revision instead.
     *
     * @return string
     */
    public function get_csv(): string {
        $handle = fopen('php://temp', 'w+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::COLUMNS, ',', '"', '');
        foreach ($this->get_rows() as $row) {
            fputcsv($handle, array_values($row), ',', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }

    /**
     * PDF content.
     *
     * @return string
     */
    public function get_pdf(): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $component = 'local_chronifycompliance';
        $pdf = new \pdf('P', 'mm', 'A4');
        $pdf->SetTitle(get_string('export:title', $component, $this->framework->name));
        $pdf->SetCreator('Chronify.Compliance');
        $pdf->setPrintHeader(false);
        $pdf->setFooterData([0, 0, 0], [200, 200, 200]);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->AddPage();

        $e = fn(string $text): string => s($text);
        $html = '<h1 style="font-size:16pt">' . $e(get_string('export:title', $component, $this->framework->name)) . '</h1>';
        $html .= '<table cellpadding="3">';
        foreach ($this->get_facts() as $label => $value) {
            $html .= '<tr><td width="28%"><b>' . $e($label) . '</b></td><td width="72%">' . $e($value) . '</td></tr>';
        }
        $html .= '</table>';
        $pdf->writeHTML($html);

        $rows = $this->get_rows();
        $checked = $rows;
        $head = '<tr style="background-color:#eeeeee"><th width="14%"><b>' . $e(get_string('frameworks:col:control', $component))
            . '</b></th><th width="38%"><b>' . $e(get_string('frameworks:col:asks', $component))
            . '</b></th><th width="13%"><b>' . $e(get_string('frameworks:col:status', $component))
            . '</b></th><th width="35%"><b>' . $e(get_string('frameworks:col:evidence', $component)) . '</b></th></tr>';
        if ($checked) {
            $html = '<h2 style="font-size:12pt">' . $e(get_string('export:checked', $component, count($checked))) . '</h2>';
            $html .= '<table border="0.3" cellpadding="3"><thead>' . $head . '</thead>';
            foreach ($checked as $row) {
                $html .= '<tr nobr="true"><td width="14%">' . $e($row['control']) . '</td><td width="38%">' . $e($row['title'])
                    . ($row['covers'] !== '' ? '<br><i>' . $e($row['covers']) . '</i>' : '') . '</td><td width="13%">'
                    . $e($row['status']) . '</td><td width="35%">' . str_replace('; ', '<br>', $e($row['evidence']))
                    . '</td></tr>';
            }
            $pdf->writeHTML($html . '</table>');
        }
        return $pdf->Output('', 'S');
    }

    /**
     * The review of the mapping for this site, in one line.
     *
     * @param framework $framework
     * @return string
     */
    public static function review_line(framework $framework): string {
        $component = 'local_chronifycompliance';
        $state = review_store::state($framework);
        if ($state['state'] === review_store::NONE) {
            return get_string('export:notreviewed', $component);
        }
        $review = $state['review'];
        $a = (object) [
            'name' => $review->name . ($review->role ? ', ' . $review->role : ''),
            'date' => userdate($review->timecreated, get_string('strftimedate', 'langconfig')),
            'revision' => $review->revision,
        ];
        $line = get_string('export:reviewed', $component, $a);
        if ($review->note) {
            $line .= ' ' . get_string('frameworks:review:notelabel', $component, $review->note);
        }
        if ($state['state'] === review_store::UPDATED) {
            $line .= ' ' . get_string('export:reviewupdated', $component, $framework->revision);
        }
        return $line;
    }
}
