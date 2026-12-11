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

namespace local_chronifycompliance\dash;

use local_chronifycompliance\ask\answerer;
use local_chronifycompliance\ask\pool;
use local_chronifycompliance\warn\explainer;
use local_chronifycompliance\warn\measures;
use local_chronifycompliance\warn\population;

/**
 * The meeting briefing of a dashboard (Briefing board): one page with the headline numbers, what changed, five actions
 * and the chart, as a printable page, a PDF and the Monday email.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class briefing {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Actions listed. */
    public const ACTIONS = 5;

    /**
     * Constructor.
     *
     * @param string $name Dashboard name.
     * @param array[] $items Questions: q, d.
     * @param string[] $measures Early warning measures, the main one first.
     * @param int|null $now
     */
    public function __construct(
        /** @var string Name. */
        private string $name,
        /** @var array[] Questions. */
        private array $items,
        /** @var string[] Measures. */
        private array $measures,
        /** @var int|null Now. */
        private ?int $now = null
    ) {
        $this->now ??= time();
    }

    /**
     * The briefing: header, headline, tiles, what changed, actions, chart and footer.
     *
     * @return array
     */
    public function export(): array {
        $out = [
            'site' => format_string(get_site()->fullname),
            'date' => userdate($this->now, get_string('strftimedaydate', 'langconfig')),
            'headline' => $this->name,
            'tiles' => [],
            'changed' => [],
            'actions' => [],
            'chart' => null,
            'foot' => get_string('brief:foot', self::C, userdate($this->now, get_string('strftimedatetime', 'langconfig'))),
        ];
        if ($this->measures) {
            $this->explained($out);
        } else {
            foreach ($this->items as $item) {
                if (isset($item['t'])) {
                    $answer = \local_chronifycompliance\ai\saved::answer($item, $this->now);
                    if (!$answer) {
                        continue;
                    }
                } else if (!pool::allowed($item['q'])) {
                    continue;
                } else {
                    $answer = answerer::answer($item['q'], $item['d'], $this->now);
                }
                $out['changed'][] = $answer['question'] . ' ' . $answer['sentence'];
                foreach ($answer['links'] as $link) {
                    if (count($out['actions']) < self::ACTIONS) {
                        $out['actions'][] = $link['text'];
                    }
                }
            }
        }
        $out['tilecount'] = count($out['tiles']);
        $out['hastiles'] = (bool) $out['tiles'];
        $out['haschanged'] = (bool) $out['changed'];
        $out['hasactions'] = (bool) $out['actions'];
        $out['changed'] = array_map(fn($t) => ['text' => $t], $out['changed']);
        $out['actions'] = array_map(fn($t) => ['text' => $t], $out['actions']);
        return $out;
    }

    /**
     * The briefing of a dashboard that explains early warnings.
     *
     * @param array $out
     */
    private function explained(array &$out): void {
        global $DB;
        $pop = new population(measures::details_of($this->items));
        $explainer = new explainer($this->measures, $pop, $this->now);
        $main = $this->measures[0];
        $counts = $explainer->counts($main);
        $total = array_sum($counts);
        $cause = $explainer->cause();
        $out['headline'] = get_string($cause ? 'brief:headline:one' : 'brief:headline', self::C, (object) [
            'name' => $this->name, 'phrase' => get_string('warn:phrase:' . $main, self::C, number_format($total))]);
        $out['tiles'] = array_values(array_filter($explainer->tiles(), fn($t) => $t['label']
            !== get_string('warn:measure:learners', self::C)));
        $weekago = \local_chronifycompliance\data\dataset::day_of($this->now - 7 * DAYSECS);
        foreach ($this->measures as $measure) {
            $now = array_sum($explainer->counts($measure));
            $before = measures::on_day($measure, $pop, $weekago);
            if ($before !== null && $before !== $now) {
                $out['changed'][] = get_string($now > $before ? 'brief:rose' : 'brief:dropped', self::C, (object) [
                    'measure' => get_string('warn:measure:' . $measure, self::C), 'by' => number_format(abs($now - $before))]);
            }
        }
        $course = '';
        if ($cause) {
            $course = format_string(
                (string) $DB->get_field('course', 'fullname', ['id' => $cause['courseid']]),
                true,
                ['context' => \context_system::instance()]
            );
            $out['changed'][] = get_string($cause['times'] ? 'brief:holds:times' : 'brief:holds', self::C, (object) [
                'course' => $course, 'count' => number_format($cause['count']), 'total' => number_format($total),
                'times' => $cause['times']]);
        }
        if (!$out['changed']) {
            $out['changed'][] = get_string('warn:changed', self::C, get_string(
                'warn:phrase:' . $main,
                self::C,
                number_format($total)
            ));
        }
        if ($cause) {
            $findings = \local_chronifycompliance\local\finding_store::get_course_findings($cause['courseid']);
            $finding = reset($findings) ?: null;
            if ($finding && ($check = \local_chronifycompliance\check\check_registry::get_check($finding->checkid))) {
                $out['actions'][] = get_string('brief:action:fix', self::C, (object) ['check' => $check->get_name(),
                    'course' => $course]);
            }
            if (in_array($main, measures::PEOPLE, true)) {
                $out['actions'][] = get_string('brief:action:message', self::C, (object) [
                    'count' => number_format($cause['count']), 'course' => $course]);
                if ($total > $cause['count']) {
                    $out['actions'][] = get_string('brief:action:advisors', self::C, number_format($total - $cause['count']));
                }
            }
        } else if ($total && in_array($main, measures::PEOPLE, true)) {
            $out['actions'][] = get_string('brief:action:messageall', self::C, number_format($total));
        }
        if (in_array(measures::WITHDREW, $this->measures, true)) {
            $withdrew = $explainer->counts(measures::WITHDREW);
            $names = $withdrew ? $DB->get_records_list(
                'course',
                'id',
                array_slice(array_keys($withdrew), 0, 2),
                '',
                'id, fullname'
            ) : [];
            if ($names) {
                $out['actions'][] = get_string('brief:action:withdrew', self::C, (object) [
                    'count' => number_format(array_sum($withdrew)),
                    'courses' => implode(get_string('brief:and', self::C), array_map(fn($c) => format_string(
                        $c->fullname,
                        true,
                        ['context' => \context_system::instance()]
                    ), $names))]);
            }
        }
        $monday = strtotime('next monday', $this->now);
        $out['actions'][] = get_string('brief:action:review', self::C, userdate($monday, get_string(
            'strftimedaydate',
            'langconfig'
        )));
        $out['actions'] = array_slice($out['actions'], 0, self::ACTIONS);
        $chart = $explainer->chart();
        $max = $chart['bars'] ? max(array_column($chart['bars'], 'value')) : 0;
        foreach ($chart['bars'] as &$bar) {
            $bar['height'] = $max ? max(2, (int) round($bar['value'] / $max * explainer::BAR_HEIGHT)) : 0;
        }
        $out['chart'] = $chart['bars'] ? $chart : null;
    }

    /**
     * The briefing as HTML the PDF library can lay out (tables, no flex).
     *
     * @param array $b From export().
     * @return string
     */
    public static function pdf_html(array $b): string {
        $mono = 'font-family:freemono;font-size:8pt;color:#4a4f57;';
        $html = '<table cellpadding="0" style="border-bottom:1.5px solid #0d1117"><tr><td style="' . $mono . '">'
            . s(\core_text::strtoupper(get_string('brief:kicker', self::C, $b['site']))) . '</td><td align="right" style="'
            . $mono . '">' . s(\core_text::strtoupper($b['date'])) . '</td></tr></table>';
        $html .= '<h1 style="font-size:20pt;font-weight:bold">' . s($b['headline']) . '</h1>';
        if ($b['tiles']) {
            $html .= '<table cellpadding="8" style="border:1px solid #d5d8dd"><tr>';
            foreach ($b['tiles'] as $t) {
                $color = ['red' => '#c2300f', 'green' => '#2f6b00', 'amber' => '#8a5a00'][$t['kind']] ?? '#4a4f57';
                $html .= '<td><span style="font-size:9pt;color:#4a4f57">' . s($t['label']) . '</span><br><b style="font-size:20pt">'
                    . s($t['value']) . '</b><br><span style="font-family:freemono;font-size:7pt;color:' . $color . '">'
                    . s(\core_text::strtoupper($t['sub'])) . '</span></td>';
            }
            $html .= '</tr></table>';
        }
        foreach ([['brief:changed', 'changed', 'ul'], ['brief:actions', 'actions', 'ol']] as [$title, $key, $tag]) {
            if ($b[$key]) {
                $html .= '<h2 style="font-size:12pt">' . s(get_string($title, self::C)) . '</h2><' . $tag
                    . ' style="font-size:10pt;line-height:1.6">';
                foreach ($b[$key] as $line) {
                    $html .= '<li>' . s($line['text']) . '</li>';
                }
                $html .= '</' . $tag . '>';
            }
        }
        if ($b['chart']) {
            $html .= '<h2 style="font-size:12pt">' . s($b['chart']['title']) . '</h2><table cellpadding="4"><tr>';
            foreach ($b['chart']['bars'] as $bar) {
                $html .= '<td align="center" valign="bottom"><span style="font-family:freemono;font-size:8pt">'
                    . (int) $bar['value'] . '</span><br><table cellpadding="0"><tr><td style="background-color:'
                    . ($bar['dark'] ? '#0d1117' : '#9aa0a8')
                    . ';height:' . max(1, (int) round($bar['height'] * 0.5)) . 'pt">&nbsp;</td></tr></table>'
                    . '<span style="font-family:freemono;font-size:6pt;color:#5f646c">' . s(\core_text::strtoupper($bar['label']))
                    . '</span></td>';
            }
            $html .= '</tr></table>';
        }
        return $html . '<p style="font-size:8pt;color:#5f646c;border-top:1px solid #d5d8dd">' . s($b['foot']) . '</p>';
    }

    /**
     * The briefing as a PDF, US letter.
     *
     * @return string PDF bytes.
     */
    public function pdf(): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $b = $this->export();
        $pdf = new \pdf('P', 'pt', 'LETTER');
        $pdf->SetTitle($b['headline']);
        $pdf->SetCreator('Chronify.Compliance');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(48, 42, 48);
        $pdf->SetAutoPageBreak(true, 42);
        $pdf->SetFont('freesans', '', 10);
        $pdf->SetTextColor(13, 17, 23);
        $pdf->AddPage();
        $pdf->writeHTML(self::pdf_html($b), true, false, true, false, '');
        return $pdf->Output('', 'S');
    }
}
