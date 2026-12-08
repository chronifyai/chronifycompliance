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
use local_chronifycompliance\data\datasets\cmtime;
use local_chronifycompliance\data\datasets\sitetime;
use local_chronifycompliance\data\datasets\usertime;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(usertime::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(cmtime::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sitetime::class)]
/**
 * Tests of the time columns of Stage N: time per person, the usual time per course and the pace tags.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\data\datasets\usertime
 * @covers \local_chronifycompliance\data\datasets\cmtime
 * @covers \local_chronifycompliance\data\datasets\sitetime
 * @covers \local_chronifycompliance\report\reports\courseprogress
 * @covers \local_chronifycompliance\report\reports\useraccess
 */
final class stagen_test extends \advanced_testcase {
    /**
     * Pace against the usual time.
     */
    public function test_pace(): void {
        $this->assertSame('', usertime::pace(100, true, 3600, 9));
        $this->assertSame('fast', usertime::pace(600, true, 3600, 10));
        $this->assertSame('ontime', usertime::pace(3600, true, 3600, 10));
        $this->assertSame('slow', usertime::pace(8000, true, 3600, 10));
        $this->assertSame('slow', usertime::pace(8000, false, 3600, 10));
        $this->assertSame('', usertime::pace(600, false, 3600, 10));
        $this->assertSame('48 min', base_report::active_time(2880));
        $this->assertSame('1.4 h', base_report::active_time(5040));
        $this->assertSame('1.4 h est.', base_report::active_time(5040, 3000));
    }

    /**
     * Time per person and course, site time, usual times, and the columns that show them.
     */
    public function test_usertime(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Excel for Analysts', 'enablecompletion' => 1]);
        $today = timetrack::day(time());
        $users = [];
        // Ten learners completed in an hour each, one in five minutes; one is still going after three hours.
        for ($i = 0; $i < 12; $i++) {
            $user = $gen->create_user(['firstname' => 'L' . $i, 'lastname' => 'Learner' . str_pad($i, 2, '0', STR_PAD_LEFT)]);
            $gen->enrol_user($user->id, $course->id, 'student');
            $seconds = $i === 10 ? 300 : ($i === 11 ? 3 * HOURSECS : HOURSECS);
            $DB->insert_record(timetrack::TABLE_DAY, ['userid' => $user->id, 'courseid' => $course->id, 'cmid' => 0,
                'kind' => 'course', 'day' => $today, 'seconds' => $seconds]);
            if ($i < 11) {
                $DB->insert_record('course_completions', ['course' => $course->id, 'userid' => $user->id, 'timeenrolled' => 0,
                    'timestarted' => 0, 'timecompleted' => time() - HOURSECS, 'reaggregate' => 0]);
            }
            $users[$i] = $user;
        }
        $DB->insert_record(timetrack::TABLE_DAY, ['userid' => $users[0]->id, 'courseid' => 0, 'cmid' => 0, 'kind' => 'other',
            'day' => $today, 'seconds' => 600]);
        set_config('timetrackstart', $today, 'local_chronifycompliance');
        set_config('refreshfirstload', 30, 'local_chronifycompliance');
        foreach (['progress', 'people', 'dropoff', 'usertime'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            $outcome = refresher::refresh($dataset, ['pace' => 0]);
            $this->assertSame(refresher::RESULT_DONE, $outcome->result, $id . ' ' . ($outcome->error ?? ''));
        }
        $this->assertSame(HOURSECS, (int) $DB->get_field(usertime::TABLE, 'seconds', ['userid' => $users[0]->id]));
        $this->assertSame(HOURSECS + 600, (int) $DB->get_field(usertime::TABLE_USER, 'seconds', ['userid' => $users[0]->id]));
        $usual = $DB->get_record(usertime::TABLE_COURSE, ['courseid' => $course->id]);
        $this->assertSame(11, (int) $usual->completers);
        $this->assertSame(HOURSECS, (int) $usual->mediancompleted);

        // Course progress: time with pace tags, and the pace filter.
        $report = report_registry::get_report('courseprogress');
        $rows = $DB->get_records_sql("SELECT p.userid, " . \local_chronifycompliance\data\datasets\usertime::pace_sql(
            "(SELECT ut.seconds FROM {" . usertime::TABLE . "} ut WHERE ut.userid = p.userid AND ut.courseid = p.courseid)",
            'p.timecompleted',
            (string) HOURSECS,
            '11'
        ) . " AS pace FROM {" . \local_chronifycompliance\data\datasets\progress::TABLE . "} p");
        $paces = array_count_values(array_column($rows, 'pace'));
        $this->assertSame(['ontime' => 10, 'fast' => 1, 'slow' => 1], $paces);
        $row = (object) ['timeest' => 0, 'timedone' => 1, 'timeusual' => HOURSECS, 'timecompleters' => 11];
        $this->assertStringContainsString('lcc-pace-fast', reports\courseprogress::time_with_pace(300, $row));
        $this->assertSame('0 min', reports\courseprogress::time_with_pace(null, $row));
        $def = $report->get_table(filters::from_array(['extra' => ['pace' => 'slow']]));
        $this->assertSame(1, $DB->count_records_sql(
            "SELECT COUNT(1) FROM {" . $def['table'] . "} dt WHERE " . str_replace('{alias}', 'dt', $def['where']),
            $def['params']
        ));
    }

    /**
     * Median time per activity, site time per day and the median visit.
     */
    public function test_activity_and_site_time(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $assign = $gen->create_module('assign', ['course' => $course->id]);
        $today = timetrack::day(time());
        foreach ([600, 1200, 3000] as $i => $seconds) {
            $user = $gen->create_user();
            $DB->insert_record(timetrack::TABLE_DAY, ['userid' => $user->id, 'courseid' => $course->id,
                'cmid' => $assign->cmid, 'kind' => 'activity', 'day' => $today, 'seconds' => $seconds]);
            $DB->insert_record(timetrack::TABLE_SESSION, ['userid' => $user->id, 'timestart' => time() - $seconds - 60,
                'timeend' => time() - 60, 'seconds' => $seconds]);
        }
        set_config('timetrackstart', $today, 'local_chronifycompliance');
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        foreach (['cmtime', 'sitetime'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            do {
                $outcome = refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === refresher::RESULT_MORE);
            $this->assertSame(refresher::RESULT_DONE, $outcome->result, $id . ' ' . ($outcome->error ?? ''));
        }
        $cm = $DB->get_record(cmtime::TABLE, ['cmid' => $assign->cmid]);
        $this->assertSame('assign', $cm->modname);
        $this->assertSame((int) $assign->id, (int) $cm->instance);
        $this->assertSame(3, (int) $cm->people);
        $this->assertSame(1200, (int) $cm->median);
        $site = $DB->get_record(sitetime::TABLE, ['day' => $today]);
        $this->assertSame(4800, (int) $site->seconds);
        $this->assertSame(0, (int) $site->est);
        $this->assertSame(3, (int) $site->visits);
        $this->assertSame(1200, (int) $site->mediansession);
    }
}
