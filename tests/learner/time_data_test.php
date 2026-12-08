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

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\timetrack;

#[\PHPUnit\Framework\Attributes\CoversClass(time_data::class)]
/**
 * Tests for one person's time on the learner diagnostic.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\learner\time_data
 * @covers     \local_chronifycompliance\output\learner_report
 */
final class time_data_test extends \advanced_testcase {
    /**
     * Refresh datasets to the end.
     *
     * @param string[] $ids
     */
    private function refresh(array $ids): void {
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        foreach ($ids as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            do {
                $outcome = refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === refresher::RESULT_MORE);
            $this->assertSame(refresher::RESULT_DONE, $outcome->result, $id);
        }
    }

    /**
     * Time in the course, per activity, visits and courses, and the diagnostic shows them.
     */
    public function test_time_on_the_diagnostic(): void {
        global $CFG, $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        set_config('timetracking', 1, 'local_chronifycompliance');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'fullname' => 'Safeguarding']);
        $other = $gen->create_course(['enablecompletion' => 1, 'fullname' => 'Fire safety']);
        $assign = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Reflection log',
            'completion' => COMPLETION_TRACKING_MANUAL]);
        require_once($CFG->dirroot . '/completion/criteria/completion_criteria_activity.php');
        $config = (object) ['id' => $course->id, 'criteria_activity' => [$assign->cmid => 1]];
        (new \completion_criteria_activity())->update_config($config);
        $user = $gen->create_and_enrol($course, 'student');
        $gen->enrol_user($user->id, $other->id, 'student');
        $start = timetrack::day(time() - 3 * DAYSECS);
        set_config('timetrackstart', $start, 'local_chronifycompliance');
        $today = timetrack::day(time());
        $DB->insert_records(timetrack::TABLE_DAY, [
            ['userid' => $user->id, 'courseid' => $course->id, 'cmid' => $assign->cmid, 'kind' => 'activity', 'day' => $today,
                'seconds' => 1440],
            ['userid' => $user->id, 'courseid' => $course->id, 'cmid' => 0, 'kind' => 'course', 'day' => $start,
                'seconds' => 660],
            ['userid' => $user->id, 'courseid' => $other->id, 'cmid' => 0, 'kind' => 'course', 'day' => $today,
                'seconds' => 300],
        ]);
        $DB->insert_records(timetrack::TABLE_SESSION, [
            ['userid' => $user->id, 'timestart' => time() - 4000, 'timeend' => time() - 1000, 'seconds' => 1200],
            ['userid' => $user->id, 'timestart' => time() - 90000, 'timeend' => time() - 88000, 'seconds' => 2880],
        ]);
        $this->refresh(['progress', 'usertime', 'cmtime']);

        $time = time_data::course((int) $user->id, (int) $course->id);
        $this->assertSame(2100, $time->seconds);
        $this->assertSame('', $time->pace);
        $days = time_data::active_days((int) $user->id, (int) $course->id);
        $this->assertSame(2, $days->days);
        $this->assertSame($today, $days->last);
        $visits = time_data::visits((int) $user->id);
        $this->assertSame(2, $visits->count);
        $this->assertSame(2880, $visits->longest);
        $acts = time_data::activities((int) $user->id, (int) $course->id);
        $this->assertSame([(int) $assign->cmid, 0], array_column($acts, 'cmid'));
        $this->assertSame(1440, $acts[0]->usual);
        $this->assertSame(2, count(time_data::courses((int) $user->id)));

        $PAGE->set_url('/local/chronifycompliance/learner.php');
        $PAGE->set_context(\context_course::instance($course->id));
        $html = $PAGE->get_renderer('local_chronifycompliance')->learner_report(
            $course,
            $user,
            explainer::explain((int) $course->id, (int) $user->id),
            [],
            ''
        );
        $this->assertStringContainsString('data-region="learner-time"', $html);
        $this->assertStringContainsString('Reflection log', $html);
        $this->assertStringContainsString('Time: 24 min', $html);
        $this->assertStringContainsString('Course pages, not in an activity', $html);
        $this->assertStringContainsString('Fire safety', $html);
        $this->assertStringNotContainsString('[[', $html);

        // The learner report's Time tab: days, courses, weeks, hours and visits.
        $byday = time_data::site_days((int) $user->id, $start);
        $this->assertSame(2400, array_sum($byday));
        $hours = time_data::hours((int) $user->id, time() - 91 * DAYSECS);
        $this->assertEqualsWithDelta(1200 + 2880, array_sum($hours), 5);
        $PAGE->set_url('/local/chronifycompliance/person.php');
        $PAGE->set_context(\context_system::instance());
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(
            new \local_chronifycompliance\output\learner_person((int) $user->id, 'time')
        );
        foreach (
            ['lcc-dcal-weeks', 'Time per course', 'Active time per week', 'When they are active', 'Median visit',
                'Safeguarding'] as $text
        ) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('[[', $html);

        // Time tracking off: no time on the page.
        set_config('timetracking', 0, 'local_chronifycompliance');
        $html = $PAGE->get_renderer('local_chronifycompliance')->learner_report(
            $course,
            $user,
            explainer::explain((int) $course->id, (int) $user->id),
            [],
            ''
        );
        $this->assertStringNotContainsString('data-region="learner-time"', $html);
    }
}
