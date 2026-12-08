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

namespace local_chronifycompliance\learner;

use local_chronifycompliance\output\learner_person;
use local_chronifycompliance\output\learner_tabs;

/**
 * Exports of the learner report: a PDF for an audit file with the chosen tabs and a signature block, and CSV files of
 * the person's courses and timeline. Everything is made on the site; nothing is sent anywhere.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_export {
    /** @var string Format: PDF. */
    public const PDF = 'pdf';
    /** @var string Format: CSV of courses. */
    public const CSV_COURSES = 'courses';
    /** @var string Format: CSV of the timeline. */
    public const CSV_TIMELINE = 'timeline';
    /** @var string[] Formats. */
    public const FORMATS = [self::PDF, self::CSV_COURSES, self::CSV_TIMELINE];
    /** @var string[] Tabs ticked by default for the PDF. */
    public const DEFAULT_TABS = [learner_person::TAB_SUMMARY, learner_person::TAB_TRAINING, learner_person::TAB_TIME,
        learner_person::TAB_ASSESSMENT, learner_person::TAB_TIMELINE];
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param person $person
     * @param \renderer_base $output
     */
    public function __construct(
        /** @var person The person. */
        private person $person,
        /** @var \renderer_base Renderer. */
        private \renderer_base $output
    ) {
    }

    /**
     * File name without the extension.
     *
     * @param string $what
     * @return string
     */
    public function filename(string $what): string {
        $name = clean_filename(fullname($this->person->user));
        return 'learner-report-' . preg_replace('/\s+/', '-', \core_text::strtolower($name)) . '-' . $what . '-' . date('Y-m-d');
    }

    /**
     * The HTML of the report for the PDF and its preview.
     *
     * @param string[] $tabs
     * @param bool $signature
     * @return string
     */
    public function html(array $tabs, bool $signature): string {
        global $SITE, $USER;
        $p = $this->person;
        $user = $p->user;
        $profile = $p->profile();
        $n = $p->numbers();
        $tabdata = new learner_tabs($p, $this->output);
        $esc = fn($v) => s(strip_tags((string) $v));
        $details = [s($user->email)];
        foreach ($profile->fields as $f) {
            $details[] = s($f['label'] . ': ' . $f['value']);
        }
        $html = '<table cellpadding="0" style="border-bottom:2px solid #0d1117"><tr><td width="70%">'
            . '<span style="font-size:7pt;color:#4a4f57">' . s(\core_text::strtoupper(get_string('learnerreport:title', self::C)
                . ' · ' . format_string($SITE->fullname))) . '</span><br>'
            . '<span style="font-size:18pt;font-weight:bold">' . s(fullname($user)) . '</span><br>'
            . '<span style="font-size:8pt;color:#4a4f57">' . implode(' · ', $details) . '</span></td>'
            . '<td width="30%" align="right" style="font-size:7pt;color:#4a4f57">' . s(\core_text::strtoupper(
                get_string('learnerreport:pdf:dataasof', self::C)
            )) . '<br>'
            . s(\core_text::strtoupper(userdate(time(), get_string('strftimedatetimeshort', 'langconfig')))) . '</td></tr></table>'
            . '<p style="font-size:11pt;font-weight:bold">' . s($p->headline()) . ' ' . s($p->standing()) . '</p>';
        $cells = [[get_string('learnerreport:num:enrolled', self::C), $n->learning + $n->teaching],
            [get_string('learnerreport:num:completed', self::C), $n->completed],
            [get_string('learnerreport:num:overdue', self::C), $n->overdue],
            [get_string('learnerreport:num:highestrisk', self::C), $n->highest ?? 0]];
        $html .= '<table border="1" cellpadding="4" style="border-color:#d5d8dd"><tr>';
        foreach ($cells as [$label, $value]) {
            $html .= '<td><span style="font-size:7pt;color:#4a4f57">' . s($label) . '</span><br><b style="font-size:13pt">'
                . s($value) . '</b></td>';
        }
        $html .= '</tr></table>';

        foreach ($tabs as $tab) {
            $data = $tabdata->export($tab);
            switch ($tab) {
                case learner_person::TAB_SUMMARY:
                    $rows = [];
                    foreach ($data['learning'] as $r) {
                        $rows[] = [$r['course'], get_string('learnerreport:role:learner', self::C), $r['status']['label'],
                            $r['progress'], $esc($r['time']), $r['finish']['date'] ?? ''];
                    }
                    foreach ($data['teaching'] as $r) {
                        $rows[] = [$r['course'], get_string('learnerreport:role:teacher', self::C), $r['status']['label'], '',
                            $esc($r['time']), ''];
                    }
                    $html .= self::table(get_string('learnerreport:pdf:courses', self::C), [
                        get_string('learnerreport:col:course', self::C), get_string('learnerreport:col:role', self::C),
                        get_string('learnerreport:col:status', self::C), get_string('learnerreport:col:progress', self::C),
                        get_string('learnerreport:col:time', self::C), get_string('coursereport:lr:col:finishby', self::C)], $rows);
                    $rows = array_map(fn($r) => [$r['name'], $r['course'], $r['severitylabel']], $data['problems']);
                    if ($rows) {
                        $html .= self::table(get_string('learnerreport:problems', self::C), [
                            get_string('learnerreport:col:problem', self::C), get_string('learnerreport:col:course', self::C),
                            get_string('learnerreport:col:severity', self::C)], $rows);
                    }
                    break;
                case learner_person::TAB_TRAINING:
                    $rows = array_map(fn($r) => [$r['course'], $r['status']['label'], $r['due'], $r['completed'], $r['renews'],
                        $r['cert']['label'] ?? ''], $data['required']);
                    $html .= self::table(get_string('learnerreport:tr:requiredtitle', self::C), [
                        get_string('learnerreport:tr:col:required', self::C), get_string('learnerreport:tr:col:status', self::C),
                        get_string('learnerreport:tr:col:due', self::C), get_string('learnerreport:tr:col:completed', self::C),
                        get_string('learnerreport:tr:col:renews', self::C),
                        get_string('learnerreport:tr:col:cert', self::C)], $rows);
                    $rows = array_map(
                        fn($r) => [$r['name'], $r['course'], $r['issued'], $r['expires'], $r['state']['label']],
                        $data['certificates']
                    );
                    if ($rows) {
                        $html .= self::table(get_string('learnerreport:tr:certificates', self::C), [
                            get_string('learnerreport:tr:col:certificate', self::C),
                            get_string('learnerreport:tr:col:course', self::C),
                            get_string('learnerreport:tr:col:issued', self::C), get_string('learnerreport:tr:col:expires', self::C),
                            get_string('learnerreport:tr:col:state', self::C)], $rows);
                    }
                    break;
                case learner_person::TAB_TIME:
                    if (!$data) {
                        break;
                    }
                    $line = [];
                    foreach ($data['numbers'] as $num) {
                        $line[] = $num['label'] . ': ' . $num['value'];
                    }
                    $rows = array_map(fn($r) => [$r['label'], $r['display']], $data['row1'][1]['chart']['hbars']['rows']);
                    $html .= '<h3 style="font-size:11pt">' . s(get_string('learnerreport:tab:time', self::C)) . '</h3>'
                        . '<p style="font-size:9pt;color:#3a3f47">' . s(implode('. ', $line)) . '.</p>'
                        . self::table('', [get_string('learnerreport:col:course', self::C),
                            get_string('learnerreport:time:last90', self::C)], $rows);
                    break;
                case learner_person::TAB_ASSESSMENT:
                    $html .= self::table(
                        get_string('learnerreport:as:grades', self::C),
                        [
                        get_string('learnerreport:as:col:course', self::C), get_string('learnerreport:as:col:grade', self::C),
                        get_string('learnerreport:as:col:pass', self::C), get_string('learnerreport:as:col:average', self::C),
                        get_string('learnerreport:as:col:state', self::C)],
                        array_map(
                            fn($r) => [$r['course'], $r['grade'], $r['pass'], $r['average'], $r['state']['label']],
                            $data['grades']
                        )
                    );
                    $html .= self::table(
                        get_string('learnerreport:as:quizzes', self::C),
                        [
                        get_string('learnerreport:as:col:quiz', self::C), get_string('learnerreport:as:col:course', self::C),
                        get_string('learnerreport:as:col:attempts', self::C), get_string('learnerreport:as:col:best', self::C),
                        get_string('learnerreport:as:col:state', self::C)],
                        array_map(
                            fn($r) => [$r['name'], $r['course'], $r['attempts'], $r['best'], $r['state']['label']],
                            $data['quizzes']
                        )
                    );
                    $html .= self::table(
                        get_string('learnerreport:as:assignments', self::C),
                        [
                        get_string('learnerreport:as:col:assignment', self::C), get_string('learnerreport:as:col:course', self::C),
                        get_string('learnerreport:as:col:due', self::C), get_string('learnerreport:as:col:mark', self::C),
                        get_string('learnerreport:as:col:state', self::C)],
                        array_map(
                            fn($r) => [$r['name'], $r['course'], $r['due'], $r['grade'], $r['state']['label']],
                            $data['assignments']
                        )
                    );
                    break;
                case learner_person::TAB_ENGAGEMENT:
                    $html .= self::table(
                        get_string('learnerreport:en:forums', self::C),
                        [
                        get_string('learnerreport:en:col:forum', self::C), get_string('learnerreport:en:col:course', self::C),
                        get_string('learnerreport:en:col:posts', self::C), get_string('learnerreport:en:col:last', self::C)],
                        array_map(fn($r) => [$r['name'], $r['course'], $r['posts'], $r['last']], $data['forums'])
                    );
                    $html .= self::table(
                        get_string('learnerreport:en:badges', self::C),
                        [
                        get_string('learnerreport:en:col:badge', self::C), get_string('learnerreport:en:col:issued', self::C),
                        get_string('learnerreport:en:col:expires', self::C)],
                        array_map(fn($r) => [$r['name'], $r['issued'], $r['expires']], $data['badges'])
                    );
                    $html .= self::table(
                        get_string('learnerreport:en:competencies', self::C),
                        [
                        get_string('learnerreport:en:col:competency', self::C), get_string('learnerreport:en:col:rating', self::C)],
                        array_map(fn($r) => [$r['name'], $r['state']['label']], $data['competencies'])
                    );
                    break;
                case learner_person::TAB_TIMELINE:
                    $events = timeline_data::events($p, time() - 90 * DAYSECS);
                    $html .= self::table(
                        get_string('learnerreport:pdf:timeline', self::C),
                        [
                        get_string('learnerreport:pdf:date', self::C), get_string('learnerreport:pdf:event', self::C),
                        get_string('learnerreport:col:course', self::C)],
                        array_map(
                            fn($e) => [userdate($e->time, get_string('strftimedateshort', 'langconfig')),
                            get_string('learnerreport:tl:' . $e->kind, self::C, $e->a), $e->a->course ?? ''],
                            array_slice($events, 0, 200)
                        )
                    );
                    break;
            }
        }
        if ($signature) {
            $html .= '<p></p><table cellpadding="4"><tr>'
                . '<td width="48%" style="border-bottom:1px solid #0d1117">' . s(fullname($USER)) . '</td><td width="4%"></td>'
                . '<td width="48%" style="border-bottom:1px solid #0d1117"></td></tr><tr>'
                . '<td style="font-size:7pt;color:#4a4f57">' . s(\core_text::strtoupper(get_string(
                    'learnerreport:pdf:preparedby',
                    self::C,
                    userdate(time(), get_string('strftimedate', 'langconfig'))
                ))) . '</td><td></td>'
                . '<td style="font-size:7pt;color:#4a4f57">' . s(\core_text::strtoupper(get_string(
                    'learnerreport:pdf:managersign',
                    self::C
                ))) . '</td></tr></table>';
        }
        return $html;
    }

    /**
     * A titled table for the PDF.
     *
     * @param string $title
     * @param string[] $head
     * @param array[] $rows
     * @return string
     */
    private static function table(string $title, array $head, array $rows): string {
        $html = $title !== '' ? '<h3 style="font-size:11pt">' . s($title) . '</h3>' : '';
        if (!$rows) {
            return $html . '<p style="font-size:9pt;color:#4a4f57">' . s(get_string('learnerreport:pdf:none', self::C)) . '</p>';
        }
        $html .= '<table cellpadding="3" style="font-size:8pt"><tr style="font-weight:bold;border-bottom:1px solid #0d1117">';
        foreach ($head as $h) {
            $html .= '<td style="border-bottom:1px solid #0d1117">' . s(\core_text::strtoupper($h)) . '</td>';
        }
        $html .= '</tr>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td style="border-bottom:1px solid #e3e5e9">' . s(strip_tags((string) $cell)) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</table>';
    }

    /**
     * The PDF.
     *
     * @param string[] $tabs
     * @param bool $signature
     * @return string PDF bytes.
     */
    public function pdf(array $tabs, bool $signature): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new class ('P', 'mm', 'A4') extends \pdf {
            /** @var string Line at the foot of each page. */
            public string $footline = '';
            /** @var string Page label with {n} and {t}. */
            public string $pagelabel = '';

            /**
             * Product line and page number.
             */
            public function Footer() { // phpcs:ignore moodle.NamingConventions.ValidFunctionName.LowercaseMethod
                $this->SetY(-14);
                $this->SetFont('freesans', '', 7);
                $this->SetTextColor(74, 79, 87);
                $this->SetDrawColor(227, 229, 233);
                $this->Line(16, $this->GetY() - 1, $this->getPageWidth() - 16, $this->GetY() - 1);
                $this->Cell(120, 5, $this->footline, 0, 0, 'L');
                $this->Cell(0, 5, str_replace(['{n}', '{t}'], [(string) $this->getAliasNumPage(),
                    (string) $this->getAliasNbPages()], $this->pagelabel), 0, 0, 'R');
            }
        };
        $pdf->footline = get_string('learnerreport:pdf:footer', self::C);
        $pdf->pagelabel = get_string('learnerreport:pdf:page', self::C, (object) ['n' => '{n}', 't' => '{t}']);
        $pdf->SetTitle(get_string('learnerreport:title', self::C) . ': ' . fullname($this->person->user));
        $pdf->SetCreator('Chronify.Compliance');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(16, 16, 16);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->SetFont('freesans', '', 9);
        $pdf->SetTextColor(13, 17, 23);
        $pdf->AddPage();
        $pdf->writeHTML($this->html($tabs, $signature), true, false, true, false, '');
        return $pdf->Output('', 'S');
    }

    /**
     * Rows of the courses CSV.
     *
     * @return array [columns, rows]
     */
    public function courses_rows(): array {
        $c = self::C;
        $columns = [get_string('learnerreport:col:course', $c), get_string('learnerreport:col:role', $c),
            get_string('learnerreport:col:status', $c), get_string('learnerreport:col:progress', $c),
            get_string('learnerreport:col:risk', $c), get_string('learnerreport:col:time', $c),
            get_string('learnerreport:col:due', $c), get_string('learnerreport:col:completed', $c),
            get_string('learnerreport:col:waiting', $c)];
        $times = $this->person->mine(time_data::courses((int) $this->person->user->id), true);
        $time = fn($id) => isset($times[$id]) && $times[$id]->seconds !== null
            ? \local_chronifycompliance\report\base_report::active_time($times[$id]->seconds, $times[$id]->est) : '';
        $date = fn($t) => $t ? userdate($t, get_string('strftimedatefullshort', 'langconfig')) : '';
        $rows = [];
        foreach ($this->person->learning() as $r) {
            $rows[] = [$r->fullname, get_string('learnerreport:role:learner', $c),
                get_string('learnerreport:status:' . $r->status, $c),
                $r->progress . '%', $r->risk ?? '', $time($r->courseid), $date($r->due), $date($r->timecompleted), ''];
        }
        foreach ($this->person->teaching() as $r) {
            $rows[] = [$r->fullname, get_string('learnerreport:role:teacher', $c),
                get_string('learnerreport:status:' . $r->status, $c),
                '', '', $time($r->courseid), '', '', $r->waiting];
        }
        return [$columns, $rows];
    }

    /**
     * Rows of the timeline CSV, the last year.
     *
     * @return array [columns, rows]
     */
    public function timeline_rows(): array {
        $c = self::C;
        $columns = [get_string('learnerreport:pdf:date', $c), get_string('learnerreport:pdf:kind', $c),
            get_string('learnerreport:pdf:event', $c), get_string('learnerreport:col:course', $c)];
        $rows = [];
        foreach (timeline_data::events($this->person, time() - 365 * DAYSECS) as $e) {
            $rows[] = [userdate($e->time, get_string('strftimedatetimeshort', 'langconfig')),
                get_string('learnerreport:tl:kind:' . $e->kind, $c), get_string('learnerreport:tl:' . $e->kind, $c, $e->a),
                $e->a->course ?? ''];
        }
        return [$columns, $rows];
    }
}
