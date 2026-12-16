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

namespace local_chronifycompliance\ask;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;
use moodle_url;

/**
 * Answers a question of the pool from the plugin's own tables and settings: a short sentence built from the numbers
 * first, then what to open next. Seven kinds: a number, a list, a status, a trend, a setting, how to, and a lookup.
 * No AI, and only what the person may already see.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answerer {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Items listed in an answer. */
    public const ITEMS = 5;
    /** @var string[] Blanks a question can be answered without (a period of 30 days, no number). */
    private const OPTIONAL = ['period', 'number'];
    /** @var array Pages: address and the string of their name. */
    private const PAGES = [
        'overview' => ['/local/chronifycompliance/index.php', [], 'nav:dashboard'],
        'findings' => ['/local/chronifycompliance/completion.php', ['tab' => 'courses'], 'nav:completion'],
        'completion' => ['/local/chronifycompliance/completion.php', [], 'nav:completion'],
        'readiness' => ['/local/chronifycompliance/reports.php', ['report' => 'coursereadiness'], 'report:coursereadiness:name'],
        'scorm' => ['/local/chronifycompliance/completion.php', ['tab' => 'scorm'], 'section:tab:scorm'],
        'links' => ['/local/chronifycompliance/completion.php', ['tab' => 'courses'], 'nav:completion'],
        'security' => ['/local/chronifycompliance/security.php', ['tab' => 'checks'], 'section:tab:checks'],
        'check' => ['/local/chronifycompliance/security.php', ['tab' => 'checks'], 'section:tab:checks'],
        'fixhelp' => ['/local/chronifycompliance/help.php', [], 'nav:help', 'fixhelp'],
        'fix' => ['/local/chronifycompliance/completion.php', ['tab' => 'courses'], 'nav:completion'],
        'fixlog' => ['/local/chronifycompliance/completion.php', ['tab' => 'courses'], 'nav:completion'],
        'ignores' => ['/local/chronifycompliance/completion.php', ['tab' => 'courses'], 'nav:completion'],
        'frameworks' => ['/local/chronifycompliance/security.php', ['tab' => 'frameworks'], 'section:tab:frameworks'],
        'upgrade' => ['/local/chronifycompliance/security.php', ['tab' => 'upgrade'], 'section:tab:upgrade'],
        'plugins' => ['/local/chronifycompliance/security.php', ['tab' => 'plugins'], 'section:tab:plugins'],
        'renewals' => ['/local/chronifycompliance/renewals.php', [], 'renewals:title'],
        'recert' => ['/local/chronifycompliance/renewals.php', [], 'renewals:title'],
        'required' => ['/local/chronifycompliance/required.php', [], 'required:title'],
        'notifications' => ['/local/chronifycompliance/notifications.php', [], 'nav:notifications'],
        'sequences' => ['/local/chronifycompliance/notifications.php', ['tab' => 'sequences'], 'notify:tab:sequences'],
        'reachout' => ['/local/chronifycompliance/reachout.php', [], 'reachout:title'],
        'courseprogress' => ['/local/chronifycompliance/reports.php', ['report' => 'courseprogress'], 'report:courseprogress:name'],
        'withdrawals' => ['/local/chronifycompliance/reports.php', ['report' => 'enrolmenthealth'], 'report:enrolmenthealth:name'],
        'terms' => ['/local/chronifycompliance/terms.php', [], 'terms:title'],
        'person' => ['/local/chronifycompliance/reports.php', [], 'nav:reports'],
        'coursereport' => ['/local/chronifycompliance/course.php', [], 'nav:reports'],
        'settings' => ['/admin/settings.php', ['section' => 'local_chronifycompliance'], 'settings'],
        'export' => ['/local/chronifycompliance/reports.php', [], 'nav:reports'],
        'data' => ['/local/chronifycompliance/data.php', [], 'nav:data'],
        'report' => ['/local/chronifycompliance/reports.php', [], 'nav:reports'],
        'reports' => ['/local/chronifycompliance/reports.php', [], 'nav:reports'],
        'dashboards' => ['/local/chronifycompliance/dashboards.php', [], 'dash:gallery:heading'],
        'builder' => ['/local/chronifycompliance/builder.php', [], 'ask:build:heading'],
        'briefing' => ['/local/chronifycompliance/dashboards.php', [], 'dash:gallery:heading'],
        'help' => ['/local/chronifycompliance/help.php', [], 'nav:help'],
        'setup' => ['/local/chronifycompliance/setup.php', [], 'nav:help', 'start'],
        'ask' => ['/local/chronifycompliance/index.php', [], 'ask:title', 'ask'],
        'askwords' => ['/local/chronifycompliance/askwords.php', [], 'ask:words:title'],
        'riskscore' => ['/admin/settings.php', ['section' => 'local_chronifycompliance_risk'], 'settings:risk'],
        'connectai' => ['/local/chronifycompliance/ai.php', ['tab' => 'connect'], 'ai:tab:connect'],
        'ailog' => ['/local/chronifycompliance/ai.php', ['tab' => 'log'], 'ai:tab:log'],
        'chat' => ['/local/chronifycompliance/chat.php', [], 'nav:chat'],
        'plan' => ['/local/chronifycompliance/plan.php', [], 'nav:plan'],
        'features' => ['/local/chronifycompliance/features.php', [], 'features:title'],
        'review' => ['/local/chronifycompliance/review.php', [], 'review:title'],
    ];
    /** @var array Help sections that answer the How to questions. */
    private const HELP = [
        'checkeverythingagainnow' => 'checkagain', 'fixcheck' => 'guided', 'undofix' => 'actions',
        'personaldatapluginkeep' => 'privacy',
        'pluginsenddataanywhere' => 'privacy', 'controlask' => 'frameworks', 'checkcontrol' => 'frameworks',
        'addanotherframework' => 'frameworks', 'letpeopletakecourse' => 'renewals',
        'makecourserequired' => 'report-overduetraining',
        'timetrackingmeasure' => 'report-timespent', 'sendreminderoverduelearners' => 'courseview',
        'turnnotification' => 'notifedit', 'pauseallnotifications' => 'notifdashboard', 'refreshdatasetnow' => 'data',
        'explainreport' => 'reports', 'downloadreport' => 'reports', 'savedashboard' => 'reports',
        'sendeverymonday' => 'notifications',
        'useplugin' => 'start', 'setplugin' => 'start', 'askexpert' => 'expert', 'checkmean' => 'checks', 'howtohelp' => 'start',
    ];

    /**
     * Answer a question.
     *
     * @param string $id Question id.
     * @param array $details Blank => [value, label], as the matcher gives them.
     * @param int|null $now
     * @return array id, kind, question (the words with details), sentence, items (text, url, meta), links (text, url),
     *     tone (ok, warn, crit or ''), needs (a blank still to choose, or null)
     */
    public static function answer(string $id, array $details = [], ?int $now = null): array {
        $now ??= time();
        $q = pool::questions()[$id] ?? null;
        if (!$q) {
            throw new \moodle_exception('invalidparameter');
        }
        if (!pool::allowed($id)) {
            throw new \required_capability_exception(\context_system::instance(), $q['capability'], 'nopermissions', '');
        }
        $text = pool::text($id);
        foreach ($details as $blank => $d) {
            $text = str_replace('{' . $blank . '}', $d['label'], $text);
        }
        $out = ['id' => $id, 'kind' => $q['kind'], 'question' => $text, 'sentence' => '', 'items' => [], 'links' => [],
            'tone' => '', 'needs' => null];
        foreach ($q['blanks'] as $blank) {
            if (!isset($details[$blank]) && !in_array($blank, self::OPTIONAL, true)) {
                $out['needs'] = $blank;
                $out['sentence'] = get_string('ask:needs:' . $blank, self::C);
                return $out;
            }
        }
        $answer = new answer_context($q, $details, $now);
        if ($q['kind'] === 'lookup' && $id !== 'makebriefingmeeting') {
            self::lookup($answer);
        } else if ($q['kind'] === 'howto' || $id === 'makebriefingmeeting') {
            self::howto($answer);
        } else if ($id === 'hasntstartedterm') {
            // An early warning: not started since the start of term, by course.
            self::from_page($answer, 'terms');
        } else if (isset($details['check'])) {
            // Questions about a check by name read that check.
            self::from_checks($answer);
        } else {
            [$type, $name] = explode(':', $q['reads'][0], 2);
            match ($type) {
                'check' => self::from_checks($answer),
                'report' => self::from_report($answer, $name),
                default => self::from_page($answer, $name),
            };
        }
        if ($answer->sentence === '') {
            self::open_page($answer, $q['reads']);
        } else if (!$answer->links) {
            self::page_link($answer, $q['reads']);
        }
        return array_merge($out, $answer->export());
    }

    /**
     * Checks a question is about: those it reads, or the one named.
     *
     * @param answer_context $a
     * @return string[]
     */
    private static function checks(answer_context $a): array {
        if (isset($a->details['check'])) {
            return [$a->details['check']['value']];
        }
        $out = [];
        foreach ($a->q['reads'] as $read) {
            if (str_starts_with($read, 'check:')) {
                $out[] = substr($read, 6);
            }
        }
        return $out;
    }

    /**
     * Status or list from the open problems of checks.
     *
     * @param answer_context $a
     */
    private static function from_checks(answer_context $a): void {
        global $DB;
        $ids = array_values(array_filter(self::checks($a), fn($id) => check_registry::get_check($id)));
        if (!$ids) {
            return;
        }
        $names = implode(', ', array_map(fn($id) => check_registry::get_check($id)->get_name(), $ids));
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $where = "checkid {$insql} AND status = :open";
        $params['open'] = finding::STATUS_OPEN;
        if (isset($a->details['course'])) {
            $where .= ' AND courseid = :course';
            $params['course'] = (int) $a->details['course']['value'];
        }
        $scope = \local_chronifycompliance\local\scope::for_user();
        if ($scope->limited()) {
            [$scopesql, $scopeparams] = $scope->course_sql('courseid');
            $where .= " AND {$scopesql}";
            $params += $scopeparams;
        }
        $rows = $DB->get_records_select('local_chronifycompliance_finding', $where, $params, 'severity DESC, id', '*', 0, 200);
        $total = $DB->count_records_select('local_chronifycompliance_finding', $where, $params);
        $critical = count(array_filter($rows, fn($r) => (int) $r->severity === base_check::SEVERITY_CRITICAL));
        $courses = array_unique(array_map(fn($r) => (int) $r->courseid, array_filter($rows, fn($r) => (int) $r->courseid !==
            (int) SITEID)));
        if (!$total) {
            $a->tone = 'ok';
            $a->sentence = get_string('ask:answer:checkok', self::C, $names);
        } else {
            $a->tone = $critical ? 'crit' : 'warn';
            $first = finding::from_record(reset($rows));
            $a->sentence = get_string($courses ? 'ask:answer:checkcourses' : 'ask:answer:checksite', self::C, (object) [
                'names' => $names, 'count' => $total, 'courses' => count($courses), 'message' => $first->get_message()]);
        }
        if ($courses) {
            $titles = $DB->get_records_list('course', 'id', array_slice($courses, 0, self::ITEMS), '', 'id, fullname');
            $per = array_count_values(array_map(fn($r) => (int) $r->courseid, $rows));
            foreach (array_slice($courses, 0, self::ITEMS) as $courseid) {
                if (isset($titles[$courseid])) {
                    $a->item(format_string($titles[$courseid]->fullname), new moodle_url(
                        '/local/chronifycompliance/course.php',
                        ['id' => $courseid, 'tab' => 'problems']
                    ), get_string('ask:answer:problems', self::C, $per[$courseid]));
                }
            }
        } else if ($total) {
            foreach (array_slice($rows, 0, self::ITEMS) as $row) {
                // Each problem opens its guided setup when its check has one, otherwise its own card.
                $f = finding::from_record($row);
                $a->item($f->get_message(), \local_chronifycompliance\local\finding_link::url($f));
            }
        }
        if ($total && count($rows) && has_capability('local/chronifycompliance:applyfix', \context_system::instance())) {
            $a->link(
                get_string('ask:link:fixit', self::C),
                \local_chronifycompliance\local\finding_link::url(finding::from_record(reset($rows)))
            );
        }
        if ($scope->limited()) {
            return;
        }
        $pack = check_registry::get_check($ids[0])->get_pack();
        $a->link(get_string(in_array($pack, [base_check::PACK_SECURITY, base_check::PACK_SITE], true)
            ? 'section:tab:checks' : 'nav:completion', self::C), in_array($pack, [base_check::PACK_SECURITY,
            base_check::PACK_SITE], true) ? new moodle_url('/local/chronifycompliance/security.php', ['tab' => 'checks'])
            : new moodle_url('/local/chronifycompliance/completion.php'));
    }

    /**
     * The report's filters from the details.
     *
     * @param answer_context $a
     * @return filters
     */
    public static function filters(answer_context $a): filters {
        $values = [];
        if (isset($a->details['course'])) {
            $values['course'] = (int) $a->details['course']['value'];
        }
        if (isset($a->details['category'])) {
            $values['category'] = (int) $a->details['category']['value'];
        }
        if (isset($a->details['person'])) {
            $values['search'] = $a->details['person']['label'];
        }
        if (isset($a->details['group']) && str_starts_with($a->details['group']['value'], 'field:')) {
            [, $field, $value] = explode(':', $a->details['group']['value'], 3);
            $values['profile'] = [$field => [$value]];
        }
        if (isset($a->details['by'])) {
            $values['showby'] = $a->details['by']['value'];
        }
        if (isset($a->details['period'])) {
            [$from, $to] = array_map('intval', explode('-', $a->details['period']['value']));
            $days = max(1, (int) ceil((max($to, $a->now) - $from) / DAYSECS));
            $values['period'] = 365;
            foreach (filters::PERIODS as $period) {
                if ($period >= $days) {
                    $values['period'] = $period;
                    break;
                }
            }
        }
        return filters::from_array($values);
    }

    /**
     * An early warning: a measure since the start of term (or the last 30 days), the courses with most, and what
     * stands out.
     *
     * @param answer_context $a
     * @param string $measure
     */
    private static function early_warning(answer_context $a, string $measure): void {
        global $DB;
        $pop = new \local_chronifycompliance\warn\population(array_intersect_key(
            $a->details,
            array_flip(['course', 'category', 'group'])
        ));
        $explainer = new \local_chronifycompliance\warn\explainer([$measure], $pop, $a->now);
        $counts = $explainer->counts($measure);
        $explanation = $explainer->explanation(false, false, null);
        $term = $pop->term($a->now);
        $a->sentence = $explanation['changed'] . ($term ? ' ' . get_string('ask:answer:since', self::C, userdate(
            (int) $term->timestart,
            get_string('strftimedatefullshort', 'langconfig')
        )) : '') . ($explanation['why'] ? ' ' . $explanation['why'] : '');
        $a->tone = $counts ? 'warn' : 'ok';
        $names = $counts ? $DB->get_records_list(
            'course',
            'id',
            array_slice(array_keys($counts), 0, self::ITEMS),
            '',
            'id, fullname'
        ) : [];
        foreach (array_slice($counts, 0, self::ITEMS, true) as $courseid => $count) {
            if (isset($names[$courseid])) {
                $a->item(
                    format_string($names[$courseid]->fullname, true, ['context' => \context_system::instance()]),
                    \local_chronifycompliance\output\course_view::url((int) $courseid),
                    get_string('warn:measure:count', self::C, (object) ['count' => $count,
                    'measure' => \core_text::strtolower(get_string(
                        'warn:measure:' . $measure,
                        self::C
                    ))])
                );
            }
        }
        if (isset(\local_chronifycompliance\dash\gallery::ready()['firstweeks'])) {
            $a->link(get_string('dash:ready:firstweeks', self::C), new moodle_url(
                '/local/chronifycompliance/dashboards.php',
                ['ready' => 'firstweeks']
            ));
        }
    }

    /**
     * Number, trend or list from a report: its headline numbers, or its first rows.
     *
     * @param answer_context $a
     * @param string $reportid
     */
    private static function from_report(answer_context $a, string $reportid): void {
        $report = report_registry::get_report($reportid);
        if (!$report) {
            return;
        }
        $filters = self::filters($a);
        $url = new moodle_url('/local/chronifycompliance/reports.php', ['report' => $reportid] + $filters->to_params());
        $headlines = $report->get_headlines($filters);
        $parts = [];
        foreach (array_slice($headlines, 0, 3) as $h) {
            $parts[] = get_string('ask:answer:headline', self::C, (object) ['label' => strip_tags((string) $h['label']),
                'value' => strip_tags((string) $h['value'])]);
        }
        $lead = $report->get_headline($filters);
        $lead = $lead ? trim(strip_tags($lead)) : '';
        if ($lead !== '' && !preg_match('/[.?!]$/u', $lead)) {
            $lead .= '.';
        }
        $a->sentence = trim($lead . ' ' . implode(' ', $parts));
        if ($a->kind === 'list') {
            $table = \local_chronifycompliance\output\designed_table::export($report, $filters, $url);
            foreach (array_slice($table['rows'] ?? [], 0, self::ITEMS) as $row) {
                $cells = $row['cells'];
                $first = trim(html_entity_decode(strip_tags((string) $cells[0]['html'])));
                $second = isset($cells[1]) ? trim(html_entity_decode(strip_tags((string) $cells[1]['html']))) : '';
                $a->item($first, $cells[0]['url'] ? new moodle_url($cells[0]['url']) : null, $second);
            }
            if (!$a->items) {
                $a->sentence = get_string('ask:answer:none', self::C) . ($a->sentence !== '' ? ' ' . $a->sentence : '');
            }
        }
        if ($a->sentence === '') {
            $a->sentence = get_string('ask:answer:report', self::C, $report->get_name());
        }
        $a->link(get_string('ask:link:open', self::C, $report->get_name()), $url);
    }

    /**
     * Answers that read one page's data.
     *
     * @param answer_context $a
     * @param string $page
     */
    private static function from_page(answer_context $a, string $page): void {
        global $DB;
        switch ($page) {
            case 'overview':
                $site = \local_chronifycompliance\score\health_score::site();
                $critical = (int) $DB->count_records('local_chronifycompliance_finding', ['status' => finding::STATUS_OPEN,
                    'severity' => base_check::SEVERITY_CRITICAL]);
                if ($site->overall === null) {
                    $a->sentence = get_string('ask:answer:noscore', self::C);
                } else {
                    $a->tone = $site->overall >= 80 ? 'ok' : ($site->overall >= 50 ? 'warn' : 'crit');
                    $a->sentence = get_string('ask:answer:score', self::C, (object) ['score' => $site->overall,
                        'critical' => $critical]);
                }
                $breakdown = array_slice(\local_chronifycompliance\score\health_score::site_breakdown(), 0, self::ITEMS, true);
                foreach ($breakdown as $checkid => $points) {
                    $check = check_registry::get_check($checkid);
                    if ($check) {
                        $a->item($check->get_name(), null, get_string('ask:answer:points', self::C, round($points, 1)));
                    }
                }
                break;
            case 'findings':
                $from = self::from($a, 7);
                $count = $DB->count_records_select(
                    'local_chronifycompliance_finding',
                    'timecreated >= :from AND status = :open',
                    ['from' => $from, 'open' => finding::STATUS_OPEN]
                );
                $a->sentence = get_string('ask:answer:newfindings', self::C, (object) ['count' => $count,
                    'date' => userdate($from, get_string('strftimedate', 'langconfig'))]);
                $rows = $DB->get_records_select(
                    'local_chronifycompliance_finding',
                    'timecreated >= :from AND status = :open',
                    ['from' => $from, 'open' => finding::STATUS_OPEN],
                    'severity DESC, timecreated DESC',
                    '*',
                    0,
                    self::ITEMS
                );
                foreach ($rows as $row) {
                    $a->item(finding::from_record($row)->get_message());
                }
                break;
            case 'fixlog':
            case 'fix':
                $from = self::from($a, 30);
                $count = $DB->count_records_select(
                    'local_chronifycompliance_fixlog',
                    'timecreated >= :from AND undone = 0',
                    ['from' => $from]
                );
                $a->sentence = get_string('ask:answer:fixes', self::C, (object) ['count' => $count,
                    'date' => userdate($from, get_string('strftimedate', 'langconfig'))]);
                foreach (
                    $DB->get_records_select(
                        'local_chronifycompliance_fixlog',
                        'timecreated >= :from AND undone = 0',
                        ['from' => $from],
                        'timecreated DESC',
                        '*',
                        0,
                        self::ITEMS
                    ) as $row
                ) {
                    $check = check_registry::get_check($row->checkid);
                    $a->item(
                        $check ? $check->get_name() : get_string('recert:history:name', self::C),
                        new moodle_url('/local/chronifycompliance/course.php', ['id' => $row->courseid, 'tab' => 'fixed']),
                        userdate((int) $row->timecreated, get_string('strftimedatetimeshort', 'langconfig'))
                    );
                }
                break;
            case 'ignores':
                $count = $DB->count_records('local_chronifycompliance_finding', ['status' => finding::STATUS_IGNORED]);
                $a->sentence = get_string('ask:answer:ignored', self::C, $count);
                foreach (
                    $DB->get_records(
                        'local_chronifycompliance_finding',
                        ['status' => finding::STATUS_IGNORED],
                        'timeignored DESC',
                        '*',
                        0,
                        self::ITEMS
                    ) as $row
                ) {
                    $a->item(finding::from_record($row)->get_message(), null, (string) $row->ignorereason);
                }
                break;
            case 'frameworks':
                self::frameworks($a);
                break;
            case 'upgrade':
                self::upgrade($a);
                break;
            case 'plugins':
                $plugins = \local_chronifycompliance\plugins\installed::addons();
                $updates = array_filter($plugins, fn($p) => !empty($p->newer));
                $a->sentence = get_string('ask:answer:plugins', self::C, (object) ['count' => count($plugins),
                    'updates' => count($updates)]);
                foreach (array_slice($a->q['id'] === 'pluginsupdateswaiting' ? $updates : $plugins, 0, self::ITEMS) as $p) {
                    $a->item($p->name, null, $p->release ?: $p->component);
                }
                break;
            case 'renewals':
                self::renewals($a);
                break;
            case 'recert':
                $records = isset($a->details['person'])
                    ? \local_chronifycompliance\recert\history::for_user((int) $a->details['person']['value'])
                    : (isset($a->details['course']) ? \local_chronifycompliance\recert\history::for_course((int)
                    $a->details['course']['value']) : []);
                $a->sentence = get_string('ask:answer:past', self::C, count($records));
                $names = \local_chronifycompliance\output\course_view::users(array_map(fn($r) => (int) $r->resetby, $records));
                foreach (array_slice($records, 0, self::ITEMS) as $r) {
                    $cells = \local_chronifycompliance\output\course_view::past_cells($r, $names);
                    $a->item(
                        format_string((string) $DB->get_field('course', 'fullname', ['id' => $r->courseid])),
                        null,
                        $cells['completed'] . ', ' . $cells['how']
                    );
                }
                break;
            case 'required':
                $rules = \local_chronifycompliance\local\required::get();
                $a->sentence = get_string('ask:answer:required', self::C, count($rules));
                $titles = $rules ? $DB->get_records_list(
                    'course',
                    'id',
                    array_slice(array_keys($rules), 0, self::ITEMS),
                    '',
                    'id, fullname'
                ) : [];
                foreach ($titles as $c) {
                    $a->item(format_string($c->fullname), new moodle_url('/local/chronifycompliance/course.php', ['id' => $c->id,
                        'tab' => 'training']));
                }
                break;
            case 'notifications':
                self::notifications($a);
                break;
            case 'reachout':
                global $USER;
                $count = \local_chronifycompliance\reach\reachout::count_for((int) $USER->id);
                $a->sentence = get_string($count ? 'ask:answer:reachoutweek' : 'ask:answer:reachoutweek:none', self::C, $count);
                break;
            case 'sequences':
                $stats = \local_chronifycompliance\notify\sequences\membership::stats(time());
                $a->sentence = get_string('ask:answer:nudgesequences', self::C, (object) [
                    'in' => array_sum(array_column($stats, 'in')), 'moved' => array_sum(array_column($stats, 'moved'))]);
                break;
            case 'data':
                self::data($a);
                break;
            case 'ailog':
                $now = $a->now;
                $month = $DB->get_record_sql(
                    'SELECT COUNT(1) AS requests, COUNT(DISTINCT userid) AS people FROM {'
                        . \local_chronifycompliance\ai\usage::TABLE . '} WHERE kind = :kind AND timecreated >= :since',
                    ['kind' => \local_chronifycompliance\ai\usage::ANSWER,
                        'since' => \local_chronifycompliance\ai\usage::month_start($now)]
                );
                $a->sentence = get_string(
                    \local_chronifycompliance\ai\settings::enabled() ? 'ask:answer:ailog' : 'ask:answer:ailog:off',
                    self::C,
                    (object) ['requests' => (int) $month->requests, 'people' => (int) $month->people,
                        'tokens' => \local_chronifycompliance\report\base_report::number(
                            \local_chronifycompliance\ai\usage::month_tokens($now)
                        )]
                );
                break;
            case 'coursereport':
                if (isset($a->details['course'])) {
                    self::course($a, (int) $a->details['course']['value']);
                } else {
                    $scope = \local_chronifycompliance\local\scope::for_user();
                    $week = \local_chronifycompliance\course\week::get($scope->site ? self::ITEMS : 100);
                    if ($scope->limited()) {
                        $week['courses'] = array_slice(array_values(array_filter(
                            $week['courses'],
                            fn($row) => $scope->allows_course((int) $row->courseid)
                        )), 0, self::ITEMS);
                        $week['total'] = count($week['courses']);
                    }
                    $a->sentence = get_string('ask:answer:week', self::C, $week['total']);
                    foreach ($week['courses'] as $row) {
                        $a->item(
                            format_string((string) $DB->get_field('course', 'fullname', ['id' => $row->courseid])),
                            \local_chronifycompliance\output\course_view::url((int) $row->courseid)
                        );
                    }
                }
                break;
            case 'security':
                $section = \local_chronifycompliance\score\health_score::section(
                    \local_chronifycompliance\local\sections::PACKS[\local_chronifycompliance\local\sections::SECURITY]
                );
                $a->tone = $section->critical ? 'crit' : ($section->score !== null && $section->score < 80 ? 'warn' : 'ok');
                $a->sentence = $section->score === null ? get_string('ask:answer:noscore', self::C)
                    : get_string('ask:answer:security', self::C, (object) ['score' => $section->score,
                    'critical' => $section->critical]);
                foreach (array_slice($section->points, 0, self::ITEMS, true) as $checkid => $points) {
                    $check = check_registry::get_check($checkid);
                    if ($check) {
                        $a->item($check->get_name(), null, get_string('ask:answer:points', self::C, round($points, 1)));
                    }
                }
                break;
            case 'links':
                $rows = $DB->get_records_sql(
                    "SELECT courseid, COUNT(1) AS n FROM {" . \local_chronifycompliance\links\link_store::TABLE . "}
                      WHERE status = :broken GROUP BY courseid ORDER BY COUNT(1) DESC",
                    ['broken' => \local_chronifycompliance\links\link_checker::STATUS_BROKEN]
                );
                $last = (int) $DB->get_field_sql('SELECT MAX(timechecked) FROM {local_chronifycompliance_link}');
                $a->sentence = get_string('ask:answer:links', self::C, (object) ['count' => count($rows),
                    'last' => $last ? userdate($last, get_string('strftimedatetimeshort', 'langconfig')) : get_string('never')]);
                $a->tone = $rows ? 'warn' : 'ok';
                foreach (array_slice($rows, 0, self::ITEMS, true) as $courseid => $row) {
                    $a->item(
                        format_string((string) $DB->get_field('course', 'fullname', ['id' => $courseid])),
                        new moodle_url('/local/chronifycompliance/course.php', ['id' => $courseid, 'tab' => 'links']),
                        get_string('ask:answer:broken', self::C, $row->n)
                    );
                }
                break;
            case 'completion':
                $checkids = array_keys(check_registry::get_checks(null, false, [base_check::PACK_COMPLETION]));
                [$insql, $params] = $DB->get_in_or_equal($checkids, SQL_PARAMS_NAMED);
                $rows = $DB->get_records_sql(
                    "SELECT courseid, COUNT(1) AS n FROM {local_chronifycompliance_finding}
                      WHERE checkid {$insql} AND status = :open AND courseid <> :site
                   GROUP BY courseid ORDER BY COUNT(1) DESC",
                    $params + ['open' => finding::STATUS_OPEN, 'site' => SITEID]
                );
                $a->sentence = get_string('ask:answer:courseproblems', self::C, count($rows));
                $a->tone = $rows ? 'warn' : 'ok';
                $titles = $rows ? $DB->get_records_list(
                    'course',
                    'id',
                    array_slice(array_keys($rows), 0, self::ITEMS),
                    '',
                    'id, fullname'
                ) : [];
                foreach (array_slice($rows, 0, self::ITEMS, true) as $courseid => $row) {
                    if (isset($titles[$courseid])) {
                        $a->item(format_string($titles[$courseid]->fullname), new moodle_url(
                            '/local/chronifycompliance/course.php',
                            ['id' => $courseid, 'tab' => 'problems']
                        ), get_string('ask:answer:problems', self::C, $row->n));
                    }
                }
                break;
            case 'withdrawals':
                self::early_warning($a, \local_chronifycompliance\warn\measures::WITHDREW);
                break;
            case 'terms':
                self::early_warning($a, \local_chronifycompliance\warn\measures::NOTSTARTED);
                break;
            case 'person':
                if (isset($a->details['person'])) {
                    self::person($a, (int) $a->details['person']['value']);
                }
                break;
            case 'reports':
                if (\local_chronifycompliance\local\scope::for_user()->limited()) {
                    // The catalog's figures are the whole site's: a limited view gets the reports it may open.
                    $reports = report_registry::get_allowed_reports();
                    $a->sentence = get_string('ask:answer:reportsyours', self::C, count($reports));
                    foreach (array_slice($reports, 0, self::ITEMS, true) as $id => $report) {
                        $a->item(
                            $report->get_name(),
                            new moodle_url('/local/chronifycompliance/reports.php', ['report' => $id]),
                            $report->get_question()
                        );
                    }
                    break;
                }
                $data = \local_chronifycompliance\report\summary_store::get();
                $look = [];
                foreach (report_registry::get_reports() as $id => $report) {
                    $why = \local_chronifycompliance\report\summary_store::look($report, $data);
                    if ($why) {
                        $look[$id] = [$report, $why];
                    }
                }
                $a->sentence = get_string('ask:answer:reportslook', self::C, count($look));
                foreach (array_slice($look, 0, self::ITEMS, true) as $id => [$report, $why]) {
                    $a->item(
                        $report->get_name(),
                        new moodle_url('/local/chronifycompliance/reports.php', ['report' => $id]),
                        strip_tags((string) $why['text'])
                    );
                }
                break;
            case 'settings':
                $on = \local_chronifycompliance\local\timetrack::enabled();
                $a->sentence = get_string($on ? 'ask:answer:timeon' : 'ask:answer:timeoff', self::C);
                break;
        }
    }

    /**
     * Start of the period asked for, or so many days back.
     *
     * @param answer_context $a
     * @param int $days
     * @return int
     */
    private static function from(answer_context $a, int $days): int {
        return isset($a->details['period']) ? (int) explode('-', $a->details['period']['value'])[0] : $a->now - $days * DAYSECS;
    }

    /**
     * Frameworks: controls met, partly met and not met; or the controls not met; or a control and its problems.
     *
     * @param answer_context $a
     */
    private static function frameworks(answer_context $a): void {
        $frameworks = \local_chronifycompliance\framework\loader::get_all();
        if (isset($a->details['control'])) {
            [$fwid, $controlid] = explode(':', $a->details['control']['value'], 2);
            $control = $frameworks[$fwid]->controls[$controlid] ?? null;
            if ($control) {
                $a->sentence = $controlid . ': ' . $control->text;
                foreach ($control->checks as $checkid) {
                    $check = check_registry::get_check($checkid);
                    if ($check) {
                        $a->item($check->get_name());
                    }
                }
            }
        } else {
            $chosen = isset($a->details['framework']) ? [$a->details['framework']['value']] : array_keys($frameworks);
            $parts = [];
            foreach ($chosen as $fwid) {
                if (!isset($frameworks[$fwid])) {
                    continue;
                }
                $summary = \local_chronifycompliance\framework\result_store::get_summary($fwid);
                $c = $summary['counts'];
                $parts[] = get_string('ask:answer:framework', self::C, (object) ['name' => $frameworks[$fwid]->name,
                    'met' => $c['met'] ?? 0, 'partial' => $c['partial'] ?? 0, 'notmet' => $c['notmet'] ?? 0]);
                if (count($chosen) === 1) {
                    foreach (\local_chronifycompliance\framework\result_store::get($fwid) as $controlid => $result) {
                        if ($result['status'] === 'notmet' && count($a->items) < self::ITEMS) {
                            $title = $frameworks[$fwid]->controls[$controlid]->title ?? '';
                            $a->item($controlid . ' ' . $title, new moodle_url(
                                '/local/chronifycompliance/security.php',
                                ['tab' => 'frameworks', 'fw' => $fwid]
                            ));
                        }
                    }
                }
            }
            $a->sentence = implode(' ', $parts) ?: get_string('ask:answer:noframeworks', self::C);
        }
        $a->link(get_string('section:tab:frameworks', self::C), new moodle_url(
            '/local/chronifycompliance/security.php',
            ['tab' => 'frameworks']
        ));
    }

    /**
     * Upgrade readiness for a version, or the next.
     *
     * @param answer_context $a
     */
    private static function upgrade(answer_context $a): void {
        $targets = \local_chronifycompliance\plugins\upgrade::targets();
        $target = isset($a->details['version']) ? (int) $a->details['version']['value'] : (int) ($targets[0] ?? 0);
        if (!$target) {
            $a->sentence = get_string('ask:answer:latest', self::C);
            return;
        }
        $plan = \local_chronifycompliance\plugins\upgrade::plan($target);
        $name = \local_chronifycompliance\plugins\installed::branch_name($target);
        $a->tone = $plan->blocking ? 'warn' : 'ok';
        $a->sentence = get_string(
            $plan->steps ? 'ask:answer:upgradesteps' : 'ask:answer:upgradeready',
            self::C,
            (object) ['version' => $name, 'steps' => count($plan->steps), 'ready' => $plan->ready, 'total' => $plan->total,
            'php' => \local_chronifycompliance\plugins\upgrade::REQUIREMENTS[$target]['php'] ?? '']
        );
        global $PAGE;
        $view = (new \local_chronifycompliance\output\upgrade_view($target))->export_for_template($PAGE->get_renderer('core'));
        foreach (array_slice($view['steps'] ?? [], 0, self::ITEMS) as $step) {
            $a->item(strip_tags((string) $step['title']), new moodle_url($step['url']));
        }
        $a->link(get_string('section:tab:upgrade', self::C), new moodle_url(
            '/local/chronifycompliance/security.php',
            ['tab' => 'upgrade', 'target' => $target]
        ));
    }

    /**
     * Renewal periods and Reset when due.
     *
     * @param answer_context $a
     */
    private static function renewals(answer_context $a): void {
        global $DB;
        $periods = \local_chronifycompliance\local\renewals::get();
        $resets = \local_chronifycompliance\local\renewals::resets();
        if (isset($a->details['course'])) {
            $courseid = (int) $a->details['course']['value'];
            $mode = $resets[$courseid] ?? null;
            $a->sentence = !isset($periods[$courseid]) ? get_string('ask:answer:norenewal', self::C, $a->details['course']['label'])
                : get_string($mode ? 'ask:answer:reseton' : 'ask:answer:resetoff', self::C, (object) ['course' =>
                $a->details['course']['label'], 'months' => $periods[$courseid]]);
            if ($mode) {
                $due = array_slice(\local_chronifycompliance\recert\due::preview($courseid, $mode, $a->now), 0, self::ITEMS);
                foreach ($due as $row) {
                    $a->item(
                        fullname(\core_user::get_user((int) $row->userid)),
                        null,
                        userdate((int) $row->reset, get_string('strftimedate', 'langconfig'))
                    );
                }
            }
        } else {
            $a->sentence = get_string('ask:answer:renewals', self::C, (object) ['count' => count($periods),
                'on' => count(array_intersect_key($resets, $periods))]);
            $titles = $periods ? $DB->get_records_list(
                'course',
                'id',
                array_slice(array_keys($periods), 0, self::ITEMS),
                '',
                'id, fullname'
            ) : [];
            foreach ($titles as $c) {
                $a->item(format_string($c->fullname), null, get_string('ask:answer:months', self::C, $periods[$c->id]));
            }
        }
        $a->link(get_string('renewals:title', self::C), new moodle_url('/local/chronifycompliance/renewals.php'));
    }

    /**
     * Notifications: which are on, what was sent, and who is reached.
     *
     * @param answer_context $a
     */
    private static function notifications(answer_context $a): void {
        global $DB;
        $all = \local_chronifycompliance\notify\registry::all();
        if (isset($a->details['notification'])) {
            $n = $all[$a->details['notification']['value']] ?? null;
            if ($n) {
                $rule = \local_chronifycompliance\notify\registry::rule($n);
                $a->sentence = get_string(
                    $rule->enabled ? 'ask:answer:notifon' : 'ask:answer:notifoff',
                    self::C,
                    (object) ['name' => $n->get_name(), 'who' => $n->get_who()]
                );
            }
        } else if (in_array($a->q['id'], ['notificationsweresentperiod'], true)) {
            $from = self::from($a, 7);
            $sent = (int) $DB->get_field_select(
                'local_chronifycompliance_nlog',
                'COALESCE(SUM(sent), 0)',
                'timecreated >= :from',
                ['from' => $from]
            );
            $a->sentence = get_string('ask:answer:sent', self::C, (object) ['count' => $sent,
                'date' => userdate($from, get_string('strftimedate', 'langconfig'))]);
        } else {
            $on = array_filter($all, fn($n) => \local_chronifycompliance\notify\registry::rule($n)->enabled);
            $a->sentence = get_string('ask:answer:notifications', self::C, (object) ['on' => count($on), 'count' => count($all)]);
            foreach (array_slice($on, 0, self::ITEMS) as $n) {
                $a->item($n->get_name(), null, $n->get_who());
            }
        }
        $a->link(get_string('nav:notifications', self::C), new moodle_url('/local/chronifycompliance/notifications.php'));
    }

    /**
     * Data processing: refreshes, failures and timing.
     *
     * @param answer_context $a
     */
    private static function data(answer_context $a): void {
        global $DB;
        $states = $DB->get_records('local_chronifycompliance_refresh', null, 'dataset');
        $failed = array_filter($states, fn($s) => $s->status === 'failed' || (int) $s->failures > 0);
        $last = max(array_merge([0], array_map(fn($s) => (int) $s->timefinished, $states)));
        $runtime = array_sum(array_map(fn($s) => (int) $s->runtime, $states));
        $a->tone = $failed ? 'warn' : 'ok';
        $a->sentence = get_string('ask:answer:data', self::C, (object) [
            'last' => $last ? userdate($last, get_string('strftimedatetimeshort', 'langconfig')) : get_string('never'),
            'failed' => count($failed), 'time' => format_time($runtime)]);
        foreach (array_slice($failed, 0, self::ITEMS) as $s) {
            $dataset = \local_chronifycompliance\data\dataset_registry::get_dataset($s->dataset);
            $a->item($dataset ? $dataset->get_name() : $s->dataset, null, (string) $s->lasterror);
        }
        $a->link(get_string('nav:data', self::C), new moodle_url('/local/chronifycompliance/data.php'));
    }

    /**
     * One course: what it says in the course report's summary.
     *
     * @param answer_context $a
     * @param int $courseid
     */
    private static function course(answer_context $a, int $courseid): void {
        $summary = \local_chronifycompliance\local\finding_store::get_summary($courseid);
        $a->sentence = get_string('ask:answer:course', self::C, (object) ['course' => $a->details['course']['label'],
            'problems' => $summary['total'], 'critical' => $summary['critical']]);
        $a->tone = $summary['critical'] ? 'crit' : ($summary['total'] ? 'warn' : 'ok');
        $a->link(get_string('ask:link:course', self::C), \local_chronifycompliance\output\course_view::url($courseid));
    }

    /**
     * One person: their courses and what is overdue.
     *
     * @param answer_context $a
     * @param int $userid
     */
    private static function person(answer_context $a, int $userid): void {
        global $DB;
        $required = (new \local_chronifycompliance\learner\person($userid))->mine(
            \local_chronifycompliance\learner\training_data::required($userid, $a->now)
        );
        $overdue = array_filter($required, fn($r) => $r->status === \local_chronifycompliance\learner\person::OVERDUE);
        $user = \core_user::get_user($userid);
        $a->sentence = get_string('ask:answer:person', self::C, (object) ['name' => $a->details['person']['label'],
            'required' => count($required), 'overdue' => count($overdue),
            'last' => $user && $user->lastaccess ? userdate($user->lastaccess, get_string('strftimedatetimeshort', 'langconfig'))
                : get_string('never')]);
        $a->tone = $overdue ? 'warn' : 'ok';
        foreach (array_slice($a->q['id'] === 'personoverdue' ? $overdue : $required, 0, self::ITEMS) as $r) {
            $a->item(
                (string) $r->name,
                \local_chronifycompliance\output\course_view::url((int) $r->courseid),
                get_string('learnerreport:status:' . $r->status, self::C)
            );
        }
        $a->link(get_string('ask:link:person', self::C), \local_chronifycompliance\output\learner_person::url($userid));
    }

    /**
     * Lookups: the learner or course report, a report, the SCORM analysis, an export.
     *
     * @param answer_context $a
     */
    private static function lookup(answer_context $a): void {
        $d = $a->details;
        if (isset($d['person'])) {
            self::person($a, (int) $d['person']['value']);
            if (str_contains($a->q['id'], 'export')) {
                $a->link(get_string('ask:link:export', self::C), new moodle_url(
                    '/local/chronifycompliance/person.php',
                    ['id' => $d['person']['value'], 'export' => 1]
                ));
            }
        } else if (isset($d['course'])) {
            self::course($a, (int) $d['course']['value']);
            if (str_contains($a->q['id'], 'export')) {
                $a->link(get_string('ask:link:export', self::C), new moodle_url(
                    '/local/chronifycompliance/course.php',
                    ['id' => $d['course']['value'], 'export' => 1]
                ));
            }
        } else if (isset($d['report'])) {
            self::from_report($a, $d['report']['value']);
        } else if (isset($d['framework'])) {
            $a->sentence = get_string('ask:answer:evidence', self::C, $d['framework']['label']);
            $a->link(get_string('ask:link:export', self::C), new moodle_url(
                '/local/chronifycompliance/frameworkexport.php',
                ['fw' => $d['framework']['value']]
            ));
        }
    }

    /**
     * How to: the steps from the Help page.
     *
     * @param answer_context $a
     */
    private static function howto(answer_context $a): void {
        $anchor = self::HELP[$a->q['id']] ?? null;
        if (isset($a->details['help'])) {
            $anchor = $a->details['help']['value'];
        }
        if (isset($a->details['check']) && in_array($a->q['id'], ['fixcheck', 'checkmean'], true)) {
            $check = check_registry::get_check($a->details['check']['value']);
            if ($check) {
                $a->sentence = $check->get_description();
                $a->link(get_string('nav:help', self::C), new moodle_url('/local/chronifycompliance/help.php', null, 'checks'));
                return;
            }
        }
        if (isset($a->details['report']) && $a->q['id'] === 'explainreport') {
            $report = report_registry::get_report($a->details['report']['value']);
            if ($report) {
                $a->sentence = $report->get_description();
                $a->link(get_string('ask:link:open', self::C, $report->get_name()), new moodle_url(
                    '/local/chronifycompliance/reports.php',
                    ['report' => $report->get_id()]
                ));
                return;
            }
        }
        if ($a->q['id'] === 'whatworks') {
            $works = new \local_chronifycompliance\report\reports\whatworks();
            $a->sentence = (string) $works->get_headline(\local_chronifycompliance\report\filters::from_array([])) . '. '
                . get_string('ask:answer:whatworks', self::C);
            self::page_link($a, $a->q['reads']);
            return;
        }
        if ($a->q['id'] === 'renewalwave') {
            $wave = \local_chronifycompliance\recert\wave::export(
                \local_chronifycompliance\recert\wave::for_user(time())
            );
            $a->sentence = $wave ? $wave['busy'] . ' ' . $wave['covered']
                : get_string('ask:answer:renewalwave:none', self::C);
            self::page_link($a, $a->q['reads']);
            return;
        }
        if (
            in_array($a->q['id'], ['teachaskword', 'whatcanask', 'buildquestion', 'savedashboard', 'settermdates',
                'sendeverymonday', 'makebriefingmeeting', 'whylearneratrisk', 'howriskscoreworks', 'dismissrisklabel',
                'comparelastrun', 'fixcoursecontent', 'contentskippedslow', 'usuallyactive', 'sendatusualtime',
                'turnonsequences', 'suggestedresets', 'connectai', 'askchronify', 'myplan', 'aibriefing', 'turnofffeatures',
                'freereview'], true)
        ) {
            $a->sentence = get_string('ask:answer:' . $a->q['id'], self::C);
            self::page_link($a, $a->q['reads']);
            return;
        }
        if ($anchor) {
            $a->sentence = self::help_text($anchor);
            $a->link(get_string('nav:help', self::C), new moodle_url('/local/chronifycompliance/help.php', null, $anchor));
        }
    }

    /**
     * The first paragraphs of a Help section.
     *
     * @param string $anchor
     * @return string
     */
    public static function help_text(string $anchor): string {
        foreach (\local_chronifycompliance\help\help_content::get_sections() as $section) {
            $inside = $section['id'] === $anchor;
            $texts = [];
            foreach ($section['blocks'] as $block) {
                if (isset($block['h3'])) {
                    if ($inside && $texts) {
                        break;
                    }
                    $inside = ($block['id'] ?? '') === $anchor;
                    continue;
                }
                if ($inside && isset($block['p'])) {
                    $texts[] = strip_tags($block['p']);
                    if (count($texts) === 2) {
                        break;
                    }
                }
            }
            if ($texts) {
                return implode(' ', $texts);
            }
        }
        return get_string('ask:answer:help', self::C);
    }

    /**
     * When nothing else answers: the page to open.
     *
     * @param answer_context $a
     * @param string[] $reads
     */
    private static function open_page(answer_context $a, array $reads): void {
        $label = self::page_link($a, $reads);
        $a->sentence = $label !== null ? get_string('ask:answer:openpage', self::C, $label)
            : get_string('ask:answer:help', self::C);
        if ($label === null) {
            $a->link(get_string('nav:help', self::C), new moodle_url('/local/chronifycompliance/help.php'));
        }
    }

    /**
     * Link the first page the question reads.
     *
     * @param answer_context $a
     * @param string[] $reads
     * @return string|null The page's name, null when it reads no page.
     */
    private static function page_link(answer_context $a, array $reads): ?string {
        foreach ($reads as $read) {
            [$type, $name] = explode(':', $read, 2);
            if ($type === 'report' && ($report = report_registry::get_report($name))) {
                $a->link(get_string('ask:link:open', self::C, $report->get_name()), new moodle_url(
                    '/local/chronifycompliance/reports.php',
                    ['report' => $name] + self::filters($a)->to_params()
                ));
                return $report->get_name();
            }
            if ($type === 'page' && isset(self::PAGES[$name])) {
                [$path, $params, $string] = self::PAGES[$name];
                $label = get_string($string, $string === 'settings' ? 'moodle' : self::C);
                $a->link($label, new moodle_url($path, $params, self::PAGES[$name][3] ?? null));
                return $label;
            }
        }
        return null;
    }
}
