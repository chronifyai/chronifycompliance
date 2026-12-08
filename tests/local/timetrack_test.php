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

namespace local_chronifycompliance\local;

#[\PHPUnit\Framework\Attributes\CoversClass(timetrack::class)]
/**
 * Tests of time tracking: page tokens, kinds of page, who is measured, the buffer, the minute task and cleanup.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\local\timetrack
 * @covers \local_chronifycompliance\task\time_flush
 */
final class timetrack_test extends \advanced_testcase {
    /**
     * Time tracking is off by default: these tests measure, so they turn it on.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('timetracking', 1, 'local_chronifycompliance');
    }

    /**
     * Off unless an administrator turns it on.
     */
    public function test_off_by_default(): void {
        unset_config('timetracking', 'local_chronifycompliance');
        $this->assertFalse(timetrack::enabled());
        set_config('timetracking', 1, 'local_chronifycompliance');
        $this->assertTrue(timetrack::enabled());
    }

    /**
     * A token names the person and page, and is refused when changed, too old or of an unknown kind.
     */
    public function test_tokens(): void {
        $this->resetAfterTest();
        $now = time();
        $token = timetrack::token(5, 7, 9, timetrack::KIND_QUIZ, $now);
        $this->assertSame(['userid' => 5, 'courseid' => 7, 'cmid' => 9, 'kind' => 'quiz'], timetrack::read_token($token, $now));
        $this->assertNull(timetrack::read_token(str_replace('5.7.9', '6.7.9', $token), $now));
        $this->assertNull(timetrack::read_token($token, $now + 25 * HOURSECS));
        $this->assertNull(timetrack::read_token(timetrack::token(5, 7, 9, 'secret', $now), $now));
        $this->assertNull(timetrack::read_token('garbage', $now));
    }

    /**
     * Kinds of page from the address, layout and context.
     */
    public function test_kinds(): void {
        $this->assertSame('grading', timetrack::kind('/mod/assign/view.php', ['action' => 'grader'], 'incourse', true, true));
        $this->assertSame('activity', timetrack::kind('/mod/assign/view.php', ['id' => 3], 'incourse', true, true));
        $this->assertSame('grading', timetrack::kind('/mod/quiz/report.php', ['mode' => 'grading'], 'report', true, true));
        $this->assertSame('grading', timetrack::kind('/grade/report/grader/index.php', [], 'report', true, false));
        $this->assertSame('quiz', timetrack::kind('/mod/quiz/attempt.php', [], 'incourse', true, true));
        $this->assertSame('forum', timetrack::kind('/mod/forum/discuss.php', [], 'incourse', true, true));
        $this->assertSame('course', timetrack::kind('/course/view.php', [], 'course', true, false));
        $this->assertSame('admin', timetrack::kind('/admin/search.php', [], 'admin', false, false));
        $this->assertSame('profile', timetrack::kind('/user/profile.php', [], 'mypublic', false, false));
        $this->assertSame('other', timetrack::kind('/my/index.php', [], 'mydashboard', false, false));
    }

    /**
     * Learners and teachers are measured; administrators only with their own setting; nobody when it is off.
     */
    public function test_who_is_measured(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $admin = get_admin();
        $this->assertTrue(timetrack::enabled());
        $this->assertTrue(timetrack::tracks_user((int) $user->id));
        $this->assertFalse(timetrack::tracks_user((int) $admin->id));
        $this->assertFalse(timetrack::tracks_user((int) guest_user()->id));
        set_config('timetrackingadmins', 1, 'local_chronifycompliance');
        $this->assertTrue(timetrack::tracks_user((int) $admin->id));
        set_config('timetracking', 0, 'local_chronifycompliance');
        $this->assertFalse(timetrack::tracks_user((int) $user->id));
    }

    /**
     * Beats are kept, capped at 60 seconds; invalid tokens and beats while tracking is off are not.
     */
    public function test_record_beat(): void {
        global $DB;
        $this->resetAfterTest();
        $token = timetrack::token(5, 7, 0, timetrack::KIND_COURSE);
        $this->assertTrue(timetrack::record_beat($token, 300, true));
        $this->assertSame(60, (int) $DB->get_field(timetrack::TABLE_BEAT, 'seconds', []));
        $this->assertFalse(timetrack::record_beat('5.7.0.course.1.bad', 30, true));
        $this->assertFalse(timetrack::record_beat($token, 0, true));
        set_config('timetracking', 0, 'local_chronifycompliance');
        $this->assertFalse(timetrack::record_beat($token, 30, true));
        $this->assertSame(1, $DB->count_records(timetrack::TABLE_BEAT));
    }

    /**
     * The minute task: one beat per person and minute (the focused page), daily totals, sessions split by a 30 minute
     * gap, and an empty buffer.
     */
    public function test_flush(): void {
        global $DB;
        $this->resetAfterTest();
        $base = usergetmidnight(time()) + 10 * HOURSECS;
        $beat = fn(int $user, int $course, int $cm, string $kind, int $seconds, int $focus, int $time) =>
            $DB->insert_record(timetrack::TABLE_BEAT, ['userid' => $user, 'courseid' => $course, 'cmid' => $cm, 'kind' => $kind,
                'seconds' => $seconds, 'focus' => $focus, 'timecreated' => $time]);
        // Two tabs in the same minute: the focused one counts.
        $beat(5, 7, 0, 'course', 60, 0, $base);
        $beat(5, 8, 0, 'course', 40, 1, $base + 10);
        // The next minutes in course 7, then a visit an hour later.
        $beat(5, 7, 0, 'course', 60, 1, $base + 60);
        $beat(5, 7, 0, 'course', 30, 1, $base + 120);
        $beat(5, 7, 9, 'activity', 45, 1, $base + 3600);
        $this->assertSame(5, timetrack::flush());
        $this->assertSame(0, $DB->count_records(timetrack::TABLE_BEAT));
        $day = timetrack::day($base);
        $seconds = fn(int $course, int $cm) => (int) $DB->get_field(
            timetrack::TABLE_DAY,
            'seconds',
            ['userid' => 5, 'courseid' => $course, 'cmid' => $cm, 'day' => $day]
        );
        $this->assertSame(90, $seconds(7, 0));
        $this->assertSame(40, $seconds(8, 0));
        $this->assertSame(45, $seconds(7, 9));
        $sessions = array_values($DB->get_records(timetrack::TABLE_SESSION, ['userid' => 5], 'timestart'));
        $this->assertCount(2, $sessions);
        $this->assertSame(130, (int) $sessions[0]->seconds);
        $this->assertSame(45, (int) $sessions[1]->seconds);

        // A later run adds to the same day and session.
        $beat(5, 7, 9, 'activity', 15, 1, $base + 3660);
        timetrack::flush();
        $this->assertSame(60, $seconds(7, 9));
        $this->assertSame(2, $DB->count_records(timetrack::TABLE_SESSION, ['userid' => 5]));
        $last = $DB->get_record(timetrack::TABLE_SESSION, ['id' => $sessions[1]->id]);
        $this->assertSame(60, (int) $last->seconds);
        $this->assertSame($base + 3660, (int) $last->timeend);

        // The task runs the same.
        $beat(6, 0, 0, 'other', 20, 1, $base);
        (new \local_chronifycompliance\task\time_flush())->execute();
        $this->expectOutputRegex('/1 beats added up/');
        $this->assertSame(20, (int) $DB->get_field(timetrack::TABLE_DAY, 'seconds', ['userid' => 6]));
    }

    /**
     * Cleanup removes time past the retention and stale beats; deleting a person removes their time.
     */
    public function test_cleanup_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $old = time() - 800 * DAYSECS;
        $DB->insert_record(timetrack::TABLE_DAY, ['userid' => 5, 'courseid' => 7, 'cmid' => 0, 'kind' => 'course',
            'day' => timetrack::day($old), 'seconds' => 60]);
        $DB->insert_record(timetrack::TABLE_DAY, ['userid' => 5, 'courseid' => 7, 'cmid' => 0, 'kind' => 'course',
            'day' => timetrack::day(time()), 'seconds' => 60]);
        $DB->insert_record(timetrack::TABLE_BEAT, ['userid' => 5, 'courseid' => 7, 'cmid' => 0, 'kind' => 'course',
            'seconds' => 60, 'focus' => 1, 'timecreated' => time() - 2 * DAYSECS]);
        $this->assertSame(2, timetrack::cleanup());
        $this->assertSame(1, $DB->count_records(timetrack::TABLE_DAY));
        timetrack::delete_user(5);
        $this->assertSame(0, $DB->count_records(timetrack::TABLE_DAY));
    }

    /**
     * The first visit message shows to site administrators until they close it.
     */
    public function test_notice(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(timetrack::show_notice());
        $this->setAdminUser();
        $this->assertTrue(timetrack::show_notice());
        $this->assertStringContainsString('data-region="time-notice"', page::time_notice());
        set_user_preference(timetrack::NOTICE_PREFERENCE, 1);
        $this->assertFalse(timetrack::show_notice());
        $this->assertSame('', page::time_notice());
    }

    /**
     * The script is added for a learner on a course page, and not for an administrator.
     */
    public function test_add_script(): void {
        global $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $page = new \moodle_page();
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));
        $page->set_course($course);
        timetrack::add_script($page);
        $this->assertStringContainsString('local_chronifycompliance/timetrack', $page->requires->get_end_code());

        $this->setAdminUser();
        $page = new \moodle_page();
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));
        $page->set_course($course);
        timetrack::add_script($page);
        $this->assertStringNotContainsString('local_chronifycompliance/timetrack', $page->requires->get_end_code());
    }

    /**
     * Time spent reads estimates before measuring began and measured time from then on, and marks courses whose time
     * is mostly estimated.
     */
    public function test_measured_time_spent(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Leadership Foundations']);
        $user = $gen->create_user();
        $gen->enrol_user($user->id, $course->id, 'student');
        $today = timetrack::day(time());
        $yesterday = timetrack::day(time() - DAYSECS);
        $this->assertSame('(SELECT', substr(trim(timetrack::days_sql()), 0, 7));
        // An estimate yesterday, measured time today; another estimate today is ignored once measuring began.
        $DB->insert_record(\local_chronifycompliance\data\datasets\sessions::TABLE, ['day' => $yesterday, 'userid' => $user->id,
            'courseid' => $course->id, 'seconds' => 600, 'sessions' => 1]);
        $DB->insert_record(\local_chronifycompliance\data\datasets\sessions::TABLE, ['day' => $today, 'userid' => $user->id,
            'courseid' => $course->id, 'seconds' => 999, 'sessions' => 1]);
        $DB->insert_record(timetrack::TABLE_BEAT, ['userid' => $user->id, 'courseid' => $course->id, 'cmid' => 0,
            'kind' => 'course', 'seconds' => 60, 'focus' => 1, 'timecreated' => time()]);
        timetrack::flush();
        $this->assertSame($today, timetrack::start_day());
        $rows = $DB->get_records_sql("SELECT s.day, s.seconds, s.est FROM " . timetrack::days_sql() . " s ORDER BY s.day");
        $this->assertEquals([[$yesterday, 600, 1], [$today, 60, 0]], array_map(fn($r) => [(int) $r->day, (int) $r->seconds,
            (int) $r->est], array_values($rows)));

        foreach (['progress', 'timespent'] as $id) {
            $dataset = \local_chronifycompliance\data\dataset_registry::get_dataset($id);
            \local_chronifycompliance\data\refresher::reset($dataset);
            \local_chronifycompliance\data\refresher::refresh($dataset, ['pace' => 0]);
        }
        $row = $DB->get_record(\local_chronifycompliance\data\datasets\timespent::TABLE, ['courseid' => $course->id,
            'period' => 7]);
        $this->assertSame(660, (int) $row->seconds);
        $this->assertSame(600, (int) $row->estseconds);
        $report = \local_chronifycompliance\report\report_registry::get_report('timespent');
        $this->assertSame(get_string('report:timespent:desc:measured', 'local_chronifycompliance'), $report->get_description());
        $f = \local_chronifycompliance\report\filters::from_array(['period' => 7]);
        $this->assertStringContainsString('Measured since', $report->get_cards($f)[0]['cards'][0]['note']);
        $table = \local_chronifycompliance\output\designed_table::export($report, $f, new \moodle_url('/'));
        $this->assertStringContainsString('est.', strip_tags($table['rows'][0]['cells'][4]['html']));
    }
}
