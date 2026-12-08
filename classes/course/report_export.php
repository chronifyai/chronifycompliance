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

namespace local_chronifycompliance\course;

use local_chronifycompliance\output\course_view;
use local_chronifycompliance\report\base_report;
use renderer_base;

/**
 * Export of the course report: a PDF for an audit file with the chosen tabs and a signature block, and CSV files of
 * the learners, the activities and the quiz questions. Made on the site; nothing is sent anywhere.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_export {
    /** @var string Format: the PDF. */
    public const PDF = 'pdf';
    /** @var string Format: CSV of the learners. */
    public const CSV_LEARNERS = 'learners';
    /** @var string Format: CSV of the activities. */
    public const CSV_ACTIVITIES = 'activities';
    /** @var string Format: CSV of the quiz questions. */
    public const CSV_QUESTIONS = 'questions';
    /** @var string[] Formats. */
    public const FORMATS = [self::PDF, self::CSV_LEARNERS, self::CSV_ACTIVITIES, self::CSV_QUESTIONS];
    /** @var string[] Tabs ticked by default. */
    public const DEFAULT_TABS = [course_view::TAB_SUMMARY, course_view::TAB_LEARNERS, course_view::TAB_ACTIVITIES,
        course_view::TAB_TRAINING, course_view::TAB_HEALTH];
    /** @var int Most learners in the PDF. */
    public const MAX_PDF_LEARNERS = 500;
    /** @var string Plugin component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param \stdClass $course
     * @param renderer_base $output
     */
    public function __construct(
        /** @var \stdClass The course. */
        private \stdClass $course,
        /** @var renderer_base Renderer. */
        private renderer_base $output
    ) {
    }

    /**
     * File name without the extension.
     *
     * @param string $what
     * @return string
     */
    public function filename(string $what): string {
        $name = clean_filename(format_string($this->course->shortname));
        return 'course-report-' . preg_replace('/\s+/', '-', \core_text::strtolower($name)) . '-' . $what . '-' . date('Y-m-d');
    }

    /**
     * Learners with names and where each stands.
     *
     * @return array[] name, email, department, status, progress, stopped, time, lastaccess, due, completed.
     */
    private function learner_rows(): array {
        global $DB;
        $data = new learners($this->course);
        $all = $data->all();
        $users = [];
        foreach (array_chunk(array_keys($all), 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk, '', 'id, email, department, '
                . implode(', ', \core_user\fields::get_name_fields()));
        }
        $date = fn($t) => $t ? userdate($t, get_string('strftimedatefullshort', 'langconfig')) : '';
        $rows = [];
        foreach ($all as $userid => $l) {
            if (!isset($users[$userid])) {
                continue;
            }
            $rows[] = [
                'name' => fullname($users[$userid]),
                'email' => $users[$userid]->email,
                'department' => (string) $users[$userid]->department,
                'status' => get_string('coursereport:lr:' . $l->status, self::C),
                'progress' => $l->progress . '%',
                'stopped' => $l->stopped,
                'time' => base_report::active_time($l->seconds, $l->estseconds),
                'lastaccess' => $date($l->lastaccess),
                'due' => $date($l->due),
                'completed' => $date($l->timecompleted),
            ];
        }
        return $rows;
    }

    /**
     * Rows of the learners CSV.
     *
     * @return array [columns, rows]
     */
    public function learners_csv(): array {
        $columns = [get_string('coursereport:lr:col:learner', self::C), get_string('email'), get_string('department'),
            get_string('coursereport:lr:col:status', self::C), get_string('coursereport:lr:col:progress', self::C),
            get_string('coursereport:lr:col:stopped', self::C), get_string('coursereport:lr:col:time', self::C),
            get_string('coursereport:lr:col:lastaccess', self::C), get_string('coursereport:lr:col:due', self::C),
            get_string('coursereport:num:completed', self::C)];
        return [$columns, array_map('array_values', $this->learner_rows())];
    }

    /**
     * Rows of the activities CSV.
     *
     * @return array [columns, rows]
     */
    public function activities_csv(): array {
        $view = new course_view($this->course, course_view::TAB_ACTIVITIES);
        $columns = [get_string('coursereport:act:col:activity', self::C), get_string('coursereport:act:col:type', self::C),
            get_string('coursereport:act:col:completed', self::C), get_string('coursereport:act:col:median', self::C),
            get_string('coursereport:act:col:expected', self::C), get_string('coursereport:act:col:flag', self::C)];
        $rows = array_map(fn($r) => [$r['name'], $r['type'], $r['percent'], $r['median'], $r['expected'],
            $r['flag']['label'] ?? $r['flagtext']], $view->export_activities()['rows']);
        return [$columns, $rows];
    }

    /**
     * Rows of the questions CSV.
     *
     * @return array [columns, rows]
     */
    public function questions_csv(): array {
        $columns = [get_string('coursereport:as:col:question', self::C), get_string('coursereport:as:col:quiz', self::C),
            get_string('coursereport:as:col:correct', self::C), get_string('coursereport:as:col:tells', self::C),
            get_string('coursereport:as:col:suggests', self::C)];
        $rows = [];
        foreach (assessment::questions((int) $this->course->id)['questions'] as $q) {
            $rows[] = [$q->name, $q->quiz, $q->correct . '%', get_string($q->tells ? 'yes' : 'no'),
                $q->suggestion === '' ? '' : get_string('coursereport:as:q:' . $q->suggestion, self::C)];
        }
        return [$columns, $rows];
    }

    /**
     * Numbers as one line, for the PDF.
     *
     * @param array[] $numbers
     * @return string
     */
    private static function numbers(array $numbers): string {
        $html = '<table border="1" cellpadding="4" style="border-color:#d5d8dd"><tr>';
        foreach ($numbers as $n) {
            $html .= '<td><span style="font-size:7pt;color:#4a4f57">' . s($n['label']) . '</span><br><b style="font-size:12pt">'
                . s(strip_tags((string) $n['value'])) . '</b>'
                . (!empty($n['sub']) ? '<br><span style="font-size:6pt;color:#4a4f57">'
                . s(\core_text::strtoupper(strip_tags((string) $n['sub']))) . '</span>' : '') . '</td>';
        }
        return $html . '</tr></table>';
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
        $html .= '<table cellpadding="3" style="font-size:8pt"><tr style="font-weight:bold">';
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
     * The HTML of the report, for the PDF and its preview.
     *
     * @param string[] $tabs
     * @param bool $signature
     * @param bool $preview Only the start, for the preview of the first page.
     * @return string
     */
    public function html(array $tabs, bool $signature, bool $preview = false): string {
        global $SITE, $USER;
        $name = format_string($this->course->fullname, true, ['context' => \context_course::instance($this->course->id)]);
        $view = new course_view($this->course);
        $html = '<table cellpadding="0" style="border-bottom:2px solid #0d1117"><tr><td width="70%">'
            . '<span style="font-size:7pt;color:#4a4f57">' . s(\core_text::strtoupper(get_string('coursereport:title', self::C)
                . ' · ' . format_string($SITE->fullname))) . '</span><br>'
            . '<span style="font-size:18pt;font-weight:bold">' . s($name) . '</span><br>'
            . '<span style="font-size:8pt;color:#4a4f57">' . s(implode(' · ', array_map(
                fn($c) => $c['label'] . ': ' . $c['value'],
                $this->chips()
            ))) . '</span></td>'
            . '<td width="30%" align="right" style="font-size:7pt;color:#4a4f57">' . s(\core_text::strtoupper(
                get_string('learnerreport:pdf:dataasof', self::C)
            )) . '<br>' . s(\core_text::strtoupper(userdate(time(), get_string('strftimedatetimeshort', 'langconfig'))))
            . '</td></tr></table>'
            . '<p style="font-size:11pt;font-weight:bold">' . s($view->headline($name)) . '</p>';
        foreach ($tabs as $tab) {
            $title = get_string('coursereport:tab:' . $tab, self::C);
            switch ($tab) {
                case course_view::TAB_SUMMARY:
                    $s = $view->export_summary();
                    $html .= self::numbers($s['numbers']);
                    $html .= self::table(get_string('coursereport:next', self::C), [get_string(
                        'coursereport:he:col:severity',
                        self::C
                    ), get_string('coursereport:he:col:problem', self::C), ''], array_map(
                        fn($r) => [$r['severitylabel'], $r['text'], $r['why']],
                        $s['steps']
                    ));
                    break;
                case course_view::TAB_LEARNERS:
                    $rows = array_map(fn($r) => [$r['name'], $r['status'], $r['progress'], $r['stopped'], $r['time'],
                        $r['lastaccess'], $r['due']], array_slice(
                            $this->learner_rows(),
                            0,
                            $preview ? 12 : self::MAX_PDF_LEARNERS
                        ));
                    $html .= self::table(
                        $title,
                        [get_string('coursereport:lr:col:learner', self::C),
                        get_string('coursereport:lr:col:status', self::C), get_string('coursereport:lr:col:progress', self::C),
                        get_string('coursereport:lr:col:stopped', self::C), get_string('coursereport:lr:col:time', self::C),
                        get_string('coursereport:lr:col:lastaccess', self::C), get_string('coursereport:lr:col:due', self::C)],
                        $rows
                    );
                    break;
                case course_view::TAB_ACTIVITIES:
                    [$head, $rows] = $this->activities_csv();
                    $html .= self::table($title, $head, $rows);
                    break;
                case course_view::TAB_ASSESSMENT:
                    $a = $view->export_assessment();
                    $html .= '<h3 style="font-size:11pt">' . s($title) . '</h3>' . self::numbers($a['numbers']);
                    $html .= self::table(
                        get_string('coursereport:as:assignments', self::C),
                        [
                        get_string('coursereport:as:col:assignment', self::C), get_string('coursereport:as:col:due', self::C),
                        get_string('coursereport:as:col:submitted', self::C), get_string('coursereport:as:col:late', self::C),
                        get_string('coursereport:as:col:waiting', self::C), get_string('coursereport:as:col:oldest', self::C)],
                        array_map(
                            fn($r) => [$r['name'], $r['due'], $r['submitted'], $r['late'], $r['waiting'], $r['oldest']],
                            $a['assignments']
                        )
                    );
                    [$head, $rows] = $this->questions_csv();
                    $html .= self::table(get_string('coursereport:as:questions', self::C), $head, $rows);
                    break;
                case course_view::TAB_ENGAGEMENT:
                    $e = $view->export_engagement();
                    $html .= '<h3 style="font-size:11pt">' . s($title) . '</h3>' . self::numbers($e['numbers']);
                    break;
                case course_view::TAB_TIME:
                    if (\local_chronifycompliance\local\timetrack::enabled()) {
                        $t = $view->export_time();
                        $html .= '<h3 style="font-size:11pt">' . s($title) . '</h3>' . self::numbers($t['numbers']);
                    }
                    break;
                case course_view::TAB_TRAINING:
                    $t = $view->export_training();
                    $html .= '<h3 style="font-size:11pt">' . s($title) . '</h3>' . self::numbers($t['numbers']);
                    $html .= self::table(get_string('coursereport:tr:who', self::C), [get_string(
                        'coursereport:tr:col:for',
                        self::C
                    ), get_string('coursereport:tr:col:people', self::C),
                        get_string('coursereport:tr:col:completed', self::C), get_string(
                            'coursereport:tr:col:overdue',
                            self::C
                        )], array_map(fn($r) => array_values($r), $t['rules']));
                    break;
                case course_view::TAB_TEACHERS:
                    $t = $view->export_teachers();
                    $html .= self::table(
                        $title,
                        [get_string('coursereport:te:col:teacher', self::C),
                        get_string('coursereport:te:col:graded', self::C), get_string('coursereport:te:col:waiting', self::C),
                        get_string('coursereport:te:col:gradetime', self::C), get_string('coursereport:te:col:replies', self::C),
                        get_string('coursereport:te:col:lastedit', self::C), get_string('coursereport:te:col:time', self::C)],
                        array_map(
                            fn($r) => [$r['name'], $r['graded'], $r['waiting'], $r['gradedays'], $r['replies'],
                            $r['lastedit'],
                            $r['time']],
                            $t['rows']
                        )
                    );
                    $html .= self::table(get_string('coursereport:te:changes', self::C), [get_string(
                        'coursereport:te:col:when',
                        self::C
                    ), get_string('coursereport:te:col:who', self::C), get_string(
                        'coursereport:te:col:change',
                        self::C
                    )], array_map(fn($r) => [$r['when'], $r['who'], $r['change']], $t['changes']));
                    break;
                case course_view::TAB_HEALTH:
                    $h = $view->export_health();
                    $html .= self::table(
                        $title . ': ' . $h['problemcount'],
                        [get_string('coursereport:he:col:problem', self::C),
                        get_string('coursereport:he:col:where', self::C), get_string('coursereport:he:col:severity', self::C)],
                        array_map(fn($r) => [$r['name'], $r['where'], $r['severitylabel']], $h['problems'])
                    );
                    break;
                case course_view::TAB_TIMELINE:
                    $t = (new course_view($this->course, course_view::TAB_TIMELINE))->export_timeline();
                    $html .= self::table(get_string('learnerreport:pdf:timeline', self::C), [
                        get_string('learnerreport:pdf:date', self::C), get_string('learnerreport:pdf:kind', self::C),
                        get_string('learnerreport:pdf:event', self::C)], array_map(
                            fn($r) => [$r['when'], $r['kind'], $r['text'] . ($r['sub'] ? ' (' . $r['sub'] . ')' : '')],
                            $t['events']
                        ));
                    break;
            }
            if ($preview && strlen($html) > 6000) {
                break;
            }
        }
        if ($signature && !$preview) {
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
     * Category, start, due and renewal, for the PDF's header.
     *
     * @return array[] label, value
     */
    private function chips(): array {
        $out = [];
        $category = \core_course_category::get((int) $this->course->category, IGNORE_MISSING, true);
        if ($category) {
            $out[] = ['label' => get_string('category'), 'value' => $category->get_formatted_name()];
        }
        $date = get_string('strftimedate', 'langconfig');
        if ((int) $this->course->startdate) {
            $out[] = ['label' => get_string('coursereport:started', self::C), 'value' => userdate(
                (int) $this->course->startdate,
                $date
            )];
        }
        if ((int) $this->course->enddate) {
            $out[] = ['label' => get_string('coursereport:due', self::C), 'value' => userdate(
                (int) $this->course->enddate,
                $date
            )];
        }
        return $out;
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
        $pdf->SetTitle(get_string('coursereport:title', self::C) . ': ' . format_string($this->course->fullname));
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
}
