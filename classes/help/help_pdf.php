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

namespace local_chronifycompliance\help;

/**
 * The Help as a PDF: a cover with the version, the date, the site and its Moodle™ version, the contents with page
 * numbers, then every section with its screenshots, numbered markers and legends. Each page ends with the
 * trademark line and the page number.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class help_pdf {
    /** @var float Page margin, mm. */
    private const MARGIN = 18;
    /** @var string Font that has every character of the Help, the trademark sign too. */
    private const FONT = 'freesans';
    /** @var int[] Ink. */
    private const INK = [13, 17, 23];
    /** @var int[] Grey text. */
    private const MUTED = [74, 79, 87];
    /** @var int[] Marker fill. */
    private const LIME = [198, 244, 50];

    /** @var \pdf */
    private $pdf;

    /**
     * File name of the download.
     *
     * @return string
     */
    public static function filename(): string {
        $release = \core_plugin_manager::instance()->get_plugin_info('local_chronifycompliance')->release ?? '';
        return 'chronify-compliance-help' . ($release !== '' ? '-' . $release : '') . '.pdf';
    }

    /**
     * The PDF.
     *
     * @return string PDF bytes.
     */
    public function get_pdf(): string {
        global $CFG, $SITE;
        require_once($CFG->libdir . '/pdflib.php');
        $component = 'local_chronifycompliance';
        $trademark = get_string('help:trademark', $component);
        $pagelabel = get_string('help:pdf:page', $component, '{n}');
        $pdf = new class ('P', 'mm', 'A4') extends \pdf {
            /** @var string Trademark line at the foot of each page. */
            public string $footline = '';
            /** @var string Page label with {n} for the number. */
            public string $pagelabel = '';

            /**
             * Trademark line and page number.
             */
            public function Footer() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
                $this->SetY(-14);
                $this->SetFont('freesans', '', 7);
                $this->SetTextColor(74, 79, 87);
                $this->SetDrawColor(213, 216, 221);
                $this->Line(18, $this->GetY() - 1, $this->getPageWidth() - 18, $this->GetY() - 1);
                $this->Cell(150, 5, $this->footline, 0, 0, 'L');
                $this->Cell(0, 5, str_replace('{n}', (string) $this->getAliasNumPage(), $this->pagelabel), 0, 0, 'R');
            }
        };
        $pdf->footline = $trademark;
        $pdf->pagelabel = $pagelabel;
        $this->pdf = $pdf;
        $pdf->SetTitle(get_string('help:title', $component));
        $pdf->SetCreator('Chronify.Compliance');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(self::MARGIN, self::MARGIN, self::MARGIN);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->SetTextColorArray(self::INK);

        $this->cover($SITE);
        $sections = help_content::get_sections();
        $titles = [];
        foreach ($sections as $section) {
            $titles[$section['id']] = $section['title'];
        }
        foreach ($sections as $section) {
            $pdf->AddPage();
            $pdf->Bookmark($section['number'] . '  ' . $section['title'], 0, 0);
            $this->heading($section['number'] . '  ' . $section['title'], 18);
            foreach ($section['blocks'] as $block) {
                $this->block($block, $titles);
            }
        }
        // Contents with page numbers, on page 2, after the cover.
        $pdf->addTOCPage();
        $pdf->SetFont(self::FONT, 'B', 18);
        $pdf->Cell(0, 12, get_string('help:pdf:contents', $component), 0, 1);
        $pdf->SetFont(self::FONT, '', 11);
        $pdf->addTOC(2, self::FONT, '.', get_string('help:pdf:contents', $component));
        $pdf->endTOCPage();
        return $pdf->Output('', 'S');
    }

    /**
     * Cover page.
     *
     * @param \stdClass $site
     */
    private function cover(\stdClass $site): void {
        global $CFG;
        $component = 'local_chronifycompliance';
        $pdf = $this->pdf;
        $pdf->AddPage();
        $pdf->SetFont(self::FONT, 'B', 13);
        $pdf->Cell(0, 8, 'Chronify.Compliance', 0, 1);
        $pdf->Ln(60);
        $pdf->SetFont(self::FONT, 'B', 40);
        $pdf->Cell(0, 18, get_string('nav:help', $component), 0, 1);
        $pdf->SetFont(self::FONT, '', 13);
        $pdf->SetTextColorArray(self::MUTED);
        $pdf->MultiCell(0, 7, get_string('help:pdf:subtitle', $component), 0, 'L');
        $pdf->Ln(4);
        $pdf->SetFont(self::FONT, '', 9);
        $release = \core_plugin_manager::instance()->get_plugin_info($component)->release ?? '';
        $pdf->MultiCell(0, 5, get_string('help:pdf:meta', $component, [
            'version' => $release,
            'date' => userdate(time(), get_string('strftimedate', 'langconfig')),
            'site' => parse_url($CFG->wwwroot, PHP_URL_HOST) ?: format_string($site->fullname),
            'moodle' => preg_replace('/\s*\(.*\)$/', '', (string) $CFG->release),
        ]), 0, 'L');
        $pdf->SetTextColorArray(self::INK);
    }

    /**
     * A heading.
     *
     * @param string $text
     * @param int $size Points.
     */
    private function heading(string $text, int $size): void {
        $pdf = $this->pdf;
        if ($pdf->GetY() > $pdf->getPageHeight() - 50) {
            $pdf->AddPage();
        }
        $pdf->SetFont(self::FONT, 'B', $size);
        $pdf->MultiCell(0, $size * 0.5, $text, 0, 'L');
        $pdf->Ln(2);
    }

    /**
     * Text in the body font.
     *
     * @param string $text
     * @param int $size Points.
     * @param string $style
     */
    private function text(string $text, int $size = 10, string $style = ''): void {
        $this->pdf->SetFont(self::FONT, $style, $size);
        $this->pdf->MultiCell(0, 5, $text, 0, 'L');
        $this->pdf->Ln(2);
    }

    /**
     * One block of a section.
     *
     * @param array $block
     * @param string[] $titles Section titles by id, for related links.
     */
    private function block(array $block, array $titles): void {
        $pdf = $this->pdf;
        $e = fn(string $t): string => s($t);
        if (isset($block['p'])) {
            $this->text($block['p']);
        } else if (isset($block['h3'])) {
            $pdf->Ln(2);
            $this->heading($block['h3'], 13);
        } else if (isset($block['tip'])) {
            $y = $pdf->GetY();
            $pdf->SetX(self::MARGIN + 4);
            $pdf->SetFont(self::FONT, 'B', 10);
            $pdf->MultiCell(0, 5, $block['tip'][0], 0, 'L', false, 1, self::MARGIN + 4);
            $pdf->SetFont(self::FONT, '', 10);
            $pdf->MultiCell(0, 5, $block['tip'][1], 0, 'L', false, 1, self::MARGIN + 4);
            $pdf->SetDrawColor(121, 148, 30);
            $pdf->SetLineWidth(1);
            $pdf->Line(self::MARGIN + 1, $y, self::MARGIN + 1, $pdf->GetY());
            $pdf->SetLineWidth(0.2);
            $pdf->Ln(3);
        } else if (isset($block['dl'])) {
            $html = '<table cellpadding="3">';
            foreach ($block['dl'] as [$term, $text]) {
                $html .= '<tr nobr="true"><td width="32%"><b>' . $e($term) . '</b></td><td width="68%">' . $e($text) . '</td></tr>';
            }
            $pdf->SetFont(self::FONT, '', 10);
            $pdf->writeHTML($html . '</table>');
            $pdf->Ln(2);
        } else if (isset($block['ul'])) {
            $html = '<ul>' . implode('', array_map(fn($t) => '<li>' . $e($t) . '</li>', $block['ul'])) . '</ul>';
            $pdf->SetFont(self::FONT, '', 10);
            $pdf->writeHTML($html);
            $pdf->Ln(2);
        } else if (isset($block['related'])) {
            $names = array_map(fn($r) => $r[1] ?? ($titles[$r[0]] ?? $r[0]), $block['related']);
            $pdf->SetTextColorArray(self::MUTED);
            $this->text(get_string('help:related', 'local_chronifycompliance') . ': ' . implode(', ', $names), 9);
            $pdf->SetTextColorArray(self::INK);
        } else if (!empty($block['checks'])) {
            $this->checks();
        } else if (isset($block['figure'])) {
            $this->figure($block);
        }
    }

    /**
     * A screenshot with its markers, caption and numbered legend.
     *
     * @param array $block
     */
    private function figure(array $block): void {
        $image = help_content::image($block['figure']);
        if (!$image) {
            return;
        }
        $pdf = $this->pdf;
        $width = $pdf->getPageWidth() - 2 * self::MARGIN;
        $scale = $width / $image['width'];
        $height = $image['height'] * $scale;
        if ($image['width'] < 700) {
            // Narrow panels (Fix it for me) at half the width.
            $width = $width * 0.6;
            $scale = $width / $image['width'];
            $height = $image['height'] * $scale;
        }
        if ($pdf->GetY() + $height > $pdf->getPageHeight() - 30) {
            $pdf->AddPage();
        }
        $x = self::MARGIN;
        $y = $pdf->GetY();
        $pdf->Image($image['path'], $x, $y, $width, $height, 'PNG');
        $pdf->SetDrawColor(213, 216, 221);
        $pdf->Rect($x, $y, $width, $height);
        $pdf->SetFont(self::FONT, 'B', 8);
        foreach ($block['marks'] ?? [] as $i => [$mx, $my]) {
            $cx = $x + $mx * $scale;
            $cy = $y + $my * $scale;
            $pdf->SetDrawColorArray(self::INK);
            $pdf->SetFillColorArray(self::LIME);
            $pdf->SetLineWidth(0.4);
            $pdf->Circle($cx, $cy, 2.6, 0, 360, 'DF');
            $pdf->SetTextColorArray(self::INK);
            $pdf->SetXY($cx - 2.6, $cy - 2.2);
            $pdf->Cell(5.2, 4.4, (string) ($i + 1), 0, 0, 'C');
        }
        $pdf->SetLineWidth(0.2);
        $pdf->SetXY(self::MARGIN, $y + $height + 2);
        $pdf->SetTextColorArray(self::MUTED);
        $this->text($block['caption'] ?? '', 8);
        $pdf->SetTextColorArray(self::INK);
        $html = '<table cellpadding="2">';
        foreach ($block['legend'] ?? [] as $i => [$term, $text]) {
            $html .= '<tr nobr="true"><td width="6%"><b>' . ($i + 1) . '</b></td><td width="94%"><b>' . s($term) . '</b> '
                . s($text) . '</td></tr>';
        }
        $pdf->SetFont(self::FONT, '', 9);
        $pdf->writeHTML($html . '</table>');
        $pdf->Ln(3);
    }

    /**
     * The check catalogue as a table.
     */
    private function checks(): void {
        $component = 'local_chronifycompliance';
        $html = '<table cellpadding="3" border="0.2"><thead><tr style="background-color:#eeeeee">'
            . '<th width="40%"><b>' . s(get_string('help:checks:check', $component)) . '</b></th>'
            . '<th width="22%"><b>' . s(get_string('help:checks:pack', $component)) . '</b></th>'
            . '<th width="14%"><b>' . s(get_string('help:checks:level', $component)) . '</b></th>'
            . '<th width="24%"><b>' . s(get_string('help:checks:fix', $component)) . '</b></th></tr></thead>';
        foreach (help_content::get_checks() as $check) {
            $html .= '<tr nobr="true"><td width="40%"><b>' . s($check['name']) . '</b><br><span style="color:#4a4f57">'
                . s($check['description']) . '</span></td><td width="22%">' . s($check['packname']) . '</td><td width="14%">'
                . s($check['levelname']) . '</td><td width="24%">' . s($check['fix']) . '<br>' . s($check['expert'])
                . ($check['enabled'] ? '' : '<br>' . s(get_string('help:checks:off', $component))) . '</td></tr>';
        }
        $this->pdf->SetFont(self::FONT, '', 8);
        $this->pdf->writeHTML($html . '</table>');
    }
}
