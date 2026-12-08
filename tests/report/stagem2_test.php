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

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\datasets\attendance as attendance_dataset;
use local_chronifycompliance\data\datasets\overdue as overdue_dataset;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\local\required;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(reports\overduetraining::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\attendance::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(overdue_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(attendance_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(required::class)]
/**
 * Tests of the Stage M reports Overdue training and Attendance, with their datasets and the Required training setting.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\reports\overduetraining
 * @covers \local_chronifycompliance\report\reports\attendance
 * @covers \local_chronifycompliance\data\datasets\overdue
 * @covers \local_chronifycompliance\data\datasets\attendance
 * @covers \local_chronifycompliance\local\required
 */
final class stagem2_test extends \advanced_testcase {
    /**
     * Refresh datasets.
     *
     * @param string[] $ids
     */
    private function refresh(array $ids): void {
        foreach ($ids as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            $outcome = refresher::refresh($dataset, ['pace' => 0]);
            $this->assertSame(refresher::RESULT_DONE, $outcome->result, $id . ' ' . ($outcome->error ?? ''));
        }
    }

    /**
     * Two columns of each table row.
     *
     * @param string $id
     * @param int $first
     * @param int $second
     * @return string[]
     */
    private function table(string $id, int $first, int $second): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array(['period' => 30]), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][$first]['html']) . ': ' . strip_tags($r['cells'][$second]['html']),
            $table['rows']
        );
    }

    /**
     * Required training keeps valid rules only, and a date wins over days.
     */
    public function test_required_setting(): void {
        $this->resetAfterTest();
        required::set([5 => ['days' => 30], 6 => ['days' => 0, 'date' => 0], 7 => ['days' => 10, 'date' => 2000000000,
            'cohortid' => 3]]);
        $this->assertSame([5 => ['days' => 30, 'date' => 0, 'cohortid' => 0], 7 => ['days' => 0, 'date' => 2000000000,
            'cohortid' => 3]], required::get());
        $this->assertSame(1000 + 30 * DAYSECS, required::due(required::get()[5], 1000));
        $this->assertSame(2000000000, required::due(required::get()[7], 1000));
        required::set([5 => []]);
        $this->assertSame([7], array_keys(required::get()));
    }

    /**
     * Overdue training: enrolled learners and a cohort member who is not enrolled, one finished on time, one overdue
     * with progress, one due soon, and a lapsed renewal.
     */
    public function test_overduetraining(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['fullname' => 'Fire safety refresher', 'enablecompletion' => 1]);
        $renewal = $gen->create_course(['fullname' => 'Safeguarding 2026', 'enablecompletion' => 1]);
        $page = $gen->create_module('page', ['course' => $course->id, 'completion' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'completion' => 1]);
        $cohort = $gen->create_cohort();
        $done = $gen->create_user(['firstname' => 'Grace', 'lastname' => 'Kim']);
        $late = $gen->create_user(['firstname' => 'Lucas', 'lastname' => 'Martin']);
        $soon = $gen->create_user(['firstname' => 'Sofia', 'lastname' => 'Rossi']);
        $member = $gen->create_user(['firstname' => 'Omar', 'lastname' => 'Haddad']);
        $lapsed = $gen->create_user(['firstname' => 'Aisha', 'lastname' => 'Rahman']);
        $teacher = $gen->create_user();
        $gen->enrol_user($done->id, $course->id, 'student', 'manual', $now - 60 * DAYSECS);
        $gen->enrol_user($late->id, $course->id, 'student', 'manual', $now - 40 * DAYSECS);
        $gen->enrol_user($soon->id, $course->id, 'student', 'manual', $now - 20 * DAYSECS);
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        cohort_add_member($cohort->id, $member->id);
        $DB->set_field('cohort_members', 'timeadded', $now - 35 * DAYSECS, ['userid' => $member->id]);
        $DB->insert_record('course_completions', ['course' => $course->id, 'userid' => $done->id,
            'timeenrolled' => 0, 'timestarted' => 0, 'timecompleted' => $now - 50 * DAYSECS, 'reaggregate' => 0]);
        $DB->insert_record('course_modules_completion', ['coursemoduleid' => $page->cmid, 'userid' => $late->id,
            'completionstate' => 1, 'timemodified' => $now]);
        required::set([$course->id => ['days' => 30, 'cohortid' => $cohort->id]]);
        // A completion of the renewal course 13 months ago, valid for 12 months.
        renewals::set([$renewal->id => 12]);
        $DB->insert_record('course_completions', ['course' => $renewal->id, 'userid' => $lapsed->id,
            'timeenrolled' => 0, 'timestarted' => 0, 'timecompleted' => $now - 400 * DAYSECS, 'reaggregate' => 0]);
        $this->refresh(['certifications', 'people', 'overdue']);

        $this->assertSame(4, $DB->count_records(overdue_dataset::TABLE, ['kind' => overdue_dataset::KIND_REQUIRED]));
        $report = report_registry::get_report('overduetraining');
        $f = filters::from_array([]);
        $this->assertSame(['4', '33%', '3', '1'], array_column($report->get_numbers($f), 'value'));
        $this->assertSame(
            get_string('report:overduetraining:headline', 'local_chronifycompliance', '3'),
            $report->get_headline($f)
        );
        $cards = $report->get_cards($f);
        $this->assertSame(get_string(
            'report:overduetraining:card:courses:lapsed',
            'local_chronifycompliance',
            ['lapsed' => '1', 'all' => '3']
        ), $cards[0]['cards'][1]['note']);
        $rows = $this->table('overduetraining', 0, 1);
        sort($rows);
        $this->assertSame(['Aisha Rahman: Safeguarding 2026', 'Lucas Martin: Fire safety refresher',
            'Omar Haddad: Fire safety refresher'], $rows);
        $progress = $this->table('overduetraining', 0, 5);
        sort($progress);
        $this->assertSame(['Aisha Rahman: ' . get_string('report:overduetraining:lapsed', 'local_chronifycompliance'),
            'Lucas Martin: 50%', 'Omar Haddad: 0%'], array_slice($progress, 0, 3));
        // Filtered to the required course.
        $this->assertSame('2', $report->get_numbers(filters::from_array(['extra' => ['course' => $course->id]]))[2]['value']);
    }

    /**
     * Without required courses the headline asks to choose them.
     */
    public function test_overduetraining_setup(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->refresh(['overdue']);
        $report = report_registry::get_report('overduetraining');
        $this->assertSame(
            get_string('report:overduetraining:headline:setup', 'local_chronifycompliance'),
            $report->get_headline(filters::from_array([]))
        );
    }

    /**
     * Attendance: hidden without the activity; with its tables, rates, learners below the threshold and sessions not taken.
     */
    public function test_attendance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->assertArrayNotHasKey('attendance', report_registry::get_reports());
        $this->assertSame('present', attendance_dataset::kind('P', 2));
        $this->assertSame('late', attendance_dataset::kind('l', 1));
        $this->assertSame('excused', attendance_dataset::kind('E', 1));
        $this->assertSame('absent', attendance_dataset::kind('A', 0));

        $tables = $this->create_attendance_tables();
        try {
            $this->assertArrayHasKey('attendance', report_registry::get_reports());
            $gen = $this->getDataGenerator();
            $now = time();
            $course = $gen->create_course(['fullname' => 'Statistics refresher']);
            $page = $gen->create_module('page', ['course' => $course->id]);
            $module = $DB->insert_record('modules', ['name' => 'attendance', 'visible' => 1]);
            $attid = $DB->insert_record('attendance', ['course' => $course->id, 'name' => 'Attendance']);
            $DB->set_field('course_modules', 'module', $module, ['id' => $page->cmid]);
            $DB->set_field('course_modules', 'instance', $attid, ['id' => $page->cmid]);
            $statuses = [];
            foreach ([['P', 2], ['L', 1], ['E', 1], ['A', 0]] as [$acronym, $grade]) {
                $statuses[$acronym] = $DB->insert_record('attendance_statuses', ['attendanceid' => $attid,
                    'acronym' => $acronym, 'grade' => $grade]);
            }
            $good = $gen->create_user(['firstname' => 'Grace', 'lastname' => 'Kim']);
            $poor = $gen->create_user(['firstname' => 'Lucas', 'lastname' => 'Martin']);
            // Four sessions taken, one not taken, one in the future.
            $marks = [['P', 'A'], ['P', 'A'], ['L', 'P'], ['E', 'A']];
            foreach ($marks as $i => [$a, $b]) {
                $sid = $DB->insert_record('attendance_sessions', ['attendanceid' => $attid,
                    'sessdate' => $now - (10 - $i) * DAYSECS, 'lasttaken' => $now]);
                foreach ([[$good, $a], [$poor, $b]] as [$user, $acronym]) {
                    $DB->insert_record('attendance_log', ['sessionid' => $sid, 'studentid' => $user->id,
                        'statusid' => $statuses[$acronym]]);
                }
            }
            $DB->insert_record('attendance_sessions', ['attendanceid' => $attid, 'sessdate' => $now - DAYSECS, 'lasttaken' => 0]);
            $DB->insert_record('attendance_sessions', ['attendanceid' => $attid, 'sessdate' => $now + DAYSECS, 'lasttaken' => 0]);
            $this->refresh(['attendance']);

            $report = report_registry::get_report('attendance');
            $f = filters::from_array(['period' => 30]);
            // Rate: 4 present or late out of 7 recorded (the excused mark is left out).
            $this->assertSame(['5', '57%', '1', '1'], array_column($report->get_numbers($f), 'value'));
            $this->assertSame(get_string(
                'report:attendance:headline',
                'local_chronifycompliance',
                ['count' => '1', 'threshold' => 80]
            ), $report->get_headline($f));
            $this->assertSame(['Lucas Martin: 25%', 'Grace Kim: 100%'], $this->table('attendance', 0, 6));
        } finally {
            $dbman = $DB->get_manager();
            foreach ($tables as $table) {
                $dbman->drop_table($table);
            }
        }
    }

    /**
     * The few columns of the Attendance activity's tables the dataset reads, as temporary tables.
     *
     * @return \xmldb_table[]
     */
    private function create_attendance_tables(): array {
        global $DB;
        $dbman = $DB->get_manager();
        $defs = [
            'attendance' => ['course' => XMLDB_TYPE_INTEGER, 'name' => XMLDB_TYPE_CHAR],
            'attendance_sessions' => ['attendanceid' => XMLDB_TYPE_INTEGER, 'sessdate' => XMLDB_TYPE_INTEGER,
                'lasttaken' => XMLDB_TYPE_INTEGER],
            'attendance_statuses' => ['attendanceid' => XMLDB_TYPE_INTEGER, 'acronym' => XMLDB_TYPE_CHAR,
                'grade' => XMLDB_TYPE_NUMBER],
            'attendance_log' => ['sessionid' => XMLDB_TYPE_INTEGER, 'studentid' => XMLDB_TYPE_INTEGER,
                'statusid' => XMLDB_TYPE_INTEGER],
        ];
        $tables = [];
        foreach ($defs as $name => $fields) {
            $table = new \xmldb_table($name);
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            foreach ($fields as $field => $type) {
                $length = $type === XMLDB_TYPE_CHAR ? '255' : ($type === XMLDB_TYPE_NUMBER ? '5, 2' : '10');
                $table->add_field($field, $type, $length, null, XMLDB_NOTNULL, null, $type === XMLDB_TYPE_CHAR ? null : '0');
            }
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $dbman->create_temp_table($table);
            $tables[] = $table;
        }
        return $tables;
    }
}
