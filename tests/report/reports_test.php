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

use core_reportbuilder\system_report_factory;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\reportbuilder\local\systemreports\report_table;

/**
 * Tests of the ready reports: each number matches a direct count on the Moodle tables of a demo site.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class reports_test extends \advanced_testcase {
    /** @var \stdClass[] Courses: busy, quiet, hidden. */
    private array $courses = [];
    /** @var \stdClass[] Users. */
    private array $users = [];

    /**
     * A demo site: three courses, enrolments of every kind, log rows, completions; then every dataset refreshed.
     */
    protected function setUp(): void {
        global $DB, $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/local/chronifycompliance/reports.php'));
        $DB->delete_records('logstore_standard_log');
        set_config('refreshpace', 0, 'local_chronifycompliance');
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $this->courses = [
            'busy' => $gen->create_course(['category' => $category->id, 'enablecompletion' => 1]),
            'quiet' => $gen->create_course(['category' => $category->id, 'enablecompletion' => 1]),
            'hidden' => $gen->create_course(['visible' => 0]),
        ];
        foreach (range(1, 6) as $i) {
            $this->users[$i] = $gen->create_user();
        }
        foreach ([1, 2, 3, 4] as $i) {
            $gen->enrol_user($this->users[$i]->id, $this->courses['busy']->id);
        }
        $gen->enrol_user($this->users[5]->id, $this->courses['busy']->id, null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $gen->enrol_user($this->users[6]->id, $this->courses['quiet']->id, null, 'self');
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['enrol' => 'self', 'courseid' => $this->courses['quiet']->id]);
        $gen->enrol_user(
            $this->users[1]->id,
            $this->courses['hidden']->id,
            null,
            'manual',
            time() - 9 * DAYSECS,
            time() - DAYSECS
        );

        // Users 1 to 3 use the busy course over the last days; user 4 forty days ago; user 1 and 2 complete it.
        foreach ([1 => [1, 2, 3], 2 => [1, 2], 3 => [5], 4 => [40]] as $i => $days) {
            foreach ($days as $ago) {
                $this->log('course_viewed', $this->users[$i]->id, $this->courses['busy']->id, $this->noon($ago));
            }
        }
        $this->log('user_loggedin', $this->users[1]->id, 0, $this->noon(1));
        $this->log('user_login_failed', 0, 0, $this->noon(1));
        $this->log('course_completed', $this->users[1]->id, $this->courses['busy']->id, $this->noon(2), $this->users[1]->id);
        $this->log('course_completed', $this->users[2]->id, $this->courses['busy']->id, $this->noon(50), $this->users[2]->id);

        // Files, a SCORM activity with attempts, task runs.
        $fs = get_file_storage();
        $fs->create_file_from_string(['contextid' => \context_course::instance($this->courses['busy']->id)->id,
            'component' => 'course', 'filearea' => 'overviewfiles', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'a.txt'], str_repeat('x', 2048));
        $scorm = $gen->create_module('scorm', ['course' => $this->courses['busy']->id]);
        $element = $DB->get_field('scorm_element', 'id', ['element' => 'cmi.core.lesson_status'])
            ?: $DB->insert_record('scorm_element', ['element' => 'cmi.core.lesson_status']);
        foreach ([[1, 'passed'], [2, 'failed'], [2, 'completed'], [3, 'incomplete']] as [$i, $status]) {
            $attempt = $DB->insert_record('scorm_attempt', ['userid' => $this->users[$i]->id, 'scormid' => $scorm->id,
                'attempt' => 1]);
            $DB->insert_record('scorm_scoes_value', ['scoid' => 0, 'attemptid' => $attempt, 'elementid' => $element,
                'value' => $status, 'timemodified' => time()]);
        }
        $DB->delete_records('task_log');
        $log = ['type' => 0, 'component' => 'core', 'userid' => 0, 'dbreads' => 0, 'dbwrites' => 0, 'output' => '',
            'hostname' => 'h', 'pid' => 1];
        foreach ([[1, 0, 5], [1, 1, 30], [2, 0, 2], [40, 0, 9]] as [$ago, $result, $seconds]) {
            $start = $this->noon($ago);
            $DB->insert_record('task_log', $log + ['classname' => '\\core\\task\\demo', 'timestart' => $start,
                'timeend' => $start + $seconds, 'result' => $result]);
        }

        set_config('refreshfirstload', 365, 'local_chronifycompliance');
        foreach (dataset_registry::get_datasets() as $dataset) {
            refresher::reset($dataset);
            refresher::refresh($dataset, ['pace' => 0]);
        }
    }

    /**
     * Add a row to the standard log.
     *
     * @param string $event
     * @param int $userid
     * @param int $courseid
     * @param int $time
     * @param int $relateduserid
     */
    private function log(string $event, int $userid, int $courseid, int $time, int $relateduserid = 0): void {
        global $DB;
        $DB->insert_record('logstore_standard_log', [
            'eventname' => '\\core\\event\\' . $event, 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
            'crud' => 'r', 'edulevel' => 2, 'contextid' => \context_system::instance()->id, 'contextlevel' => CONTEXT_SYSTEM,
            'contextinstanceid' => 0, 'userid' => $userid, 'courseid' => $courseid, 'relateduserid' => $relateduserid ?: null,
            'anonymous' => 0, 'timecreated' => $time, 'origin' => 'web',
        ]);
    }

    /**
     * Noon of a day in the past, server time zone.
     *
     * @param int $daysago
     * @return int
     */
    private function noon(int $daysago): int {
        return usergetmidnight(time() - $daysago * DAYSECS, \core_date::get_server_timezone()) + 12 * HOURSECS;
    }

    /**
     * Headline values of a report.
     *
     * @param string $id
     * @param array $filters
     * @return string[]
     */
    private function headlines(string $id, array $filters = []): array {
        return array_column(report_registry::get_report($id)->get_headlines(filters::from_array($filters)), 'value');
    }

    /**
     * Detail table HTML of a report.
     *
     * @param string $id
     * @param array $filters
     * @return string
     */
    private function table(string $id, array $filters = []): string {
        return system_report_factory::create(
            report_table::class,
            \context_system::instance(),
            'local_chronifycompliance',
            '',
            0,
            ['report' => $id] + filters::from_array($filters)->to_array()
        )->output();
    }

    /**
     * Every report is ready after the refresh, and every table renders.
     */
    public function test_all_render(): void {
        foreach (report_registry::get_reports() as $id => $report) {
            $this->assertTrue($report->is_ready(), $id);
            $this->assertNotEmpty($report->get_headlines(new filters()), $id);
            $this->assertStringContainsString('<table', $this->table($id), $id);
        }
    }

    /**
     * Course activity: courses used and their active users match the log.
     */
    public function test_course_activity(): void {
        global $DB;
        $from = usergetmidnight(time() - 6 * DAYSECS, \core_date::get_server_timezone());
        $direct = $DB->get_records_sql('SELECT courseid, COUNT(DISTINCT userid) AS users FROM {logstore_standard_log}
                                         WHERE courseid > 1 AND timecreated >= :from GROUP BY courseid', ['from' => $from]);
        $this->assertSame(
            [(string) count($direct), '7', '2'],
            $this->headlines('courseactivity', ['period' => 7]),
            'Courses used, events in courses (busy: 3 + 2 + 1 + completion 1), courses with none'
        );
        $rows = reports\courseactivity::per_course(filters::from_array(['period' => 7]));
        $this->assertSame((int) $direct[$this->courses['busy']->id]->users, (int) $rows[$this->courses['busy']->id]->users);
    }

    /**
     * Completion rates: completions match the completion events, enrolled matches active enrolments.
     */
    public function test_completion_rates(): void {
        global $DB;
        $period = $DB->count_records_select(
            'logstore_standard_log',
            "eventname = :e AND timecreated >= :from",
            ['e' => '\\core\\event\\course_completed', 'from' => usergetmidnight(time() - 29 * DAYSECS)]
        );
        $total = $DB->count_records('logstore_standard_log', ['eventname' => '\\core\\event\\course_completed']);
        $enrolled = $DB->count_records_sql(
            'SELECT COUNT(1) FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                             WHERE ue.status = 0 AND e.status = 0 AND (ue.timeend = 0 OR ue.timeend > :now)',
            ['now' => time()]
        );
        $this->assertSame([(string) $period, (string) $total, (string) $enrolled], $this->headlines('completionrates'));
        $this->assertStringContainsString('50%', $this->table('completionrates'), '2 completions of 4 active enrolments');
    }

    /**
     * Inactive courses: courses with no log rows in the period.
     */
    public function test_inactive_courses(): void {
        $this->assertSame(
            ['2', '1', '1'],
            $this->headlines('inactivecourses', ['period' => 7]),
            'quiet and hidden are inactive; quiet is visible and has an active enrolment'
        );
        $html = $this->table('inactivecourses', ['period' => 7]);
        $this->assertStringContainsString($this->courses['quiet']->fullname, $html);
        $this->assertStringNotContainsString($this->courses['busy']->fullname, $html);
        $this->assertSame(['2', '1', '1'], $this->headlines('inactivecourses', ['period' => 90]), 'busy is active in both');
    }

    /**
     * Enrolment health: totals match user_enrolments.
     */
    public function test_enrolment_health(): void {
        global $DB;
        $active = $DB->count_records_sql(
            'SELECT COUNT(1) FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                           WHERE ue.status = 0 AND e.status = 0 AND (ue.timeend = 0 OR ue.timeend > :now)',
            ['now' => time()]
        );
        $suspended = $DB->count_records_sql('SELECT COUNT(1) FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                              WHERE ue.status <> 0 OR e.status <> 0');
        $ended = $DB->count_records_select('user_enrolments', 'timeend > 0 AND timeend < :now', ['now' => time()]);
        $recent = $DB->count_records_select('user_enrolments', 'timecreated >= :t', ['t' => time() - 30 * DAYSECS]);
        $this->assertSame(
            [(string) $active, (string) $suspended, (string) $ended, (string) $recent],
            $this->headlines('enrolmenthealth')
        );
        $html = $this->table('enrolmenthealth');
        $this->assertStringContainsString(get_string('pluginname', 'enrol_self'), $html);
        $this->assertNotNull(report_registry::get_report('enrolmenthealth')->get_chart(new filters()));
    }

    /**
     * Storage: size and files match the files table (directories left out).
     */
    public function test_storage(): void {
        global $DB;
        $direct = $DB->get_record_sql("SELECT SUM(filesize) AS bytes, COUNT(1) AS files FROM {files} WHERE filename <> '.'");
        $this->assertSame(
            [display_size((int) $direct->bytes), (string) $direct->files],
            array_slice($this->headlines('storage'), 0, 2)
        );
        $this->assertStringContainsString('overviewfiles', $this->table('storage'));
    }

    /**
     * Plugin usage: plugins used match course_modules and course blocks; the rest of the installed ones are unused.
     */
    public function test_plugin_usage(): void {
        global $DB;
        $mods = $DB->get_fieldset_sql('SELECT DISTINCT m.name FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module');
        $blocks = $DB->get_fieldset_sql('SELECT DISTINCT bi.blockname FROM {block_instances} bi
                                          JOIN {context} ctx ON ctx.id = bi.parentcontextid AND ctx.contextlevel = 50');
        $installed = count(\core_component::get_plugin_list('mod')) + count(\core_component::get_plugin_list('block'));
        $used = count($mods) + count($blocks);
        $activities = $DB->count_records('course_modules');
        $hidden = $DB->count_records('course_modules', ['visible' => 0]);
        $this->assertSame(
            [(string) $used, (string) ($installed - $used), (string) $activities, (string) $hidden],
            $this->headlines('pluginusage')
        );
        $this->assertStringContainsString(get_string('pluginname', 'mod_scorm'), $this->table('pluginusage'));
    }

    /**
     * SCORM overview: learners match scorm_attempt; completion rate and failures match the status values.
     */
    public function test_scorm_overview(): void {
        global $DB;
        $learners = $DB->count_records_sql('SELECT COUNT(DISTINCT userid) FROM {scorm_attempt}');
        $this->assertSame(
            ['1', (string) $learners, '67%', '1'],
            $this->headlines('scormoverview'),
            '3 learners; users 1 and 2 completed (passed, completed); user 2 also failed an attempt'
        );
        $this->assertStringContainsString('67%', $this->table('scormoverview'));
    }

    /**
     * Logins: logins and failed logins match the log.
     */
    public function test_logins(): void {
        global $DB;
        $logins = $DB->count_records('logstore_standard_log', ['eventname' => '\\core\\event\\user_loggedin']);
        $failed = $DB->count_records('logstore_standard_log', ['eventname' => '\\core\\event\\user_login_failed']);
        $this->assertSame([(string) $logins, (string) $failed, '50%', '1'], $this->headlines('logins', ['period' => 7]));
    }

    /**
     * Site load: task runs and failures in the period match the task log.
     */
    public function test_site_load(): void {
        global $DB;
        $from = usergetmidnight(time() - 6 * DAYSECS, \core_date::get_server_timezone());
        $runs = $DB->count_records_select('task_log', 'timestart >= :from', ['from' => $from]);
        $failures = $DB->count_records_select('task_log', 'timestart >= :from AND result <> 0', ['from' => $from]);
        $this->assertSame([(string) $runs, (string) $failures], array_slice($this->headlines('siteload', ['period' => 7]), 2));
        $html = $this->table('siteload', ['period' => 7]);
        $this->assertStringContainsString('demo', $html);
        $this->assertNotNull(report_registry::get_report('siteload')->get_chart(filters::from_array(['period' => 7])));
    }

    /**
     * The reports, in list order.
     */
    public function test_ten_reports(): void {
        $expected = ['activeusers', 'courseprogress', 'useraccess', 'dropoff', 'timespent', 'courseactivity',
            'completionrates', 'timetocomplete', 'overduetraining', 'certifications', 'badges', 'competencies',
            'inactivecourses', 'coursereadiness', 'teacheractivity', 'accessibility', 'enrolmenthealth', 'storage',
            'pluginusage', 'scormoverview', 'logins', 'aiusage', 'siteload', 'assignments', 'needsgrading', 'grades',
            'gradedistribution', 'quizzes', 'questionbank', 'forums', 'h5p', 'feedback', 'messages', 'whatworks'];
        // Reports that read another plugin show only when it is there (the Accessibility toolkit left Moodle 5).
        $missing = [];
        if (!\local_chronifycompliance\data\datasets\accessibility::is_installed()) {
            $missing[] = 'accessibility';
        }
        if (!\local_chronifycompliance\data\datasets\aiusage::is_installed()) {
            $missing[] = 'aiusage';
        }
        $this->assertSame(array_values(array_diff($expected, $missing)), array_keys(report_registry::get_reports()));
    }

    /**
     * Active users shows recent completions and the two distributions instead of the day table.
     */
    public function test_activeusers_extras(): void {
        $report = report_registry::get_report('activeusers');
        $this->assertFalse($report->show_table());
        $extras = $report->get_extras(new filters(30));

        // Latest first: user 1 two days ago, then user 2 fifty days ago.
        $this->assertCount(2, $extras['recent']);
        $this->assertSame(fullname($this->users[1]), $extras['recent'][0]['name']);
        $this->assertSame(fullname($this->users[2]), $extras['recent'][1]['name']);

        // The busy course: 2 of 4 active enrolments complete (50%); the quiet course: none of 1.
        [$completion, $engagement] = $extras['distributions'];
        $values = array_column($completion['bars'], 'value', 'label');
        $this->assertSame('1', $values['0%']);
        $this->assertSame('1', $values['26 to 50%']);
        $this->assertSame('0', $values['100%']);

        // In the last 30 days: user 1 on 3 days, user 2 on 2 days, user 3 on 1 day; everyone else on none.
        $values = array_column($engagement['bars'], 'value', 'label');
        $this->assertSame('1', $values['3 to 5 days']);
        $this->assertSame('2', $values['1 to 2 days']);
        $this->assertSame('0', $values['21 days or more']);
        $this->assertSame((string) (count($this->users) + 1 - 3), $values['0 days']);
        $this->assertStringContainsString('Engagement distribution', $engagement['label']);
    }

    /**
     * The catalog's summaries come from the same headlines as the reports, with the watched headline first.
     */
    public function test_summaries(): void {
        $data = summary_store::build(1767225600);
        $filters = filters::from_array([]);
        foreach (report_registry::get_reports() as $id => $report) {
            $summary = $data['reports'][$id];
            $this->assertTrue($summary['ready'], $id);
            $headlines = array_values($report->get_headlines($filters));
            $index = $report->get_watch()['index'] ?? 0;
            $this->assertSame($headlines[$index]['value'], $summary['value'], $id);
            $this->assertSame($headlines[$index]['label'], $summary['stats'][0]['label'], $id);
            $this->assertLessThanOrEqual(3, count($summary['stats']));
        }
        $this->assertSame('line', $data['reports']['logins']['chart']['type']);
        $this->assertArrayHasKey('20260101', $data['history']);
        $this->assertEquals($data, summary_store::get());
    }
}
