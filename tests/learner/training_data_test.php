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
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\local\required;

#[\PHPUnit\Framework\Attributes\CoversClass(training_data::class)]
/**
 * Tests for one person's required training, certificates and what comes up.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\learner\training_data
 */
final class training_data_test extends \advanced_testcase {
    /**
     * Required courses, a lapsed certificate, a valid one and the Training tab.
     */
    public function test_training(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $fire = $gen->create_course(['fullname' => 'Fire safety', 'enablecompletion' => 1]);
        $data = $gen->create_course(['fullname' => 'Data protection', 'enablecompletion' => 1]);
        $safe = $gen->create_course(['fullname' => 'Safeguarding', 'enablecompletion' => 1]);
        $user = $gen->create_user();
        $now = time();
        $gen->enrol_user($user->id, $fire->id, 'student', 'manual', $now - 400 * DAYSECS);
        $gen->enrol_user($user->id, $data->id, 'student', 'manual', $now - 20 * DAYSECS);
        $gen->enrol_user($user->id, $safe->id, 'student', 'manual', $now - 10 * DAYSECS);
        // Fire safety was completed 13 months ago and renews every year: lapsed.
        $DB->insert_record('course_completions', ['course' => $fire->id, 'userid' => $user->id,
            'timeenrolled' => $now - 400 * DAYSECS, 'timestarted' => 0, 'timecompleted' => $now - 395 * DAYSECS,
            'reaggregate' => 0]);
        $DB->insert_record('course_completions', ['course' => $data->id, 'userid' => $user->id,
            'timeenrolled' => $now - 20 * DAYSECS, 'timestarted' => 0, 'timecompleted' => $now - 5 * DAYSECS, 'reaggregate' => 0]);
        renewals::set([$fire->id => 12, $data->id => 12]);
        required::set([$data->id => ['days' => 30], $safe->id => ['days' => 30]]);
        set_config('refreshfirstload', 400, 'local_chronifycompliance');
        foreach (['progress', 'certifications', 'overdue'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            do {
                $outcome = refresher::refresh($dataset, ['pace' => 0]);
            } while ($outcome->result === refresher::RESULT_MORE);
        }

        $required = training_data::required((int) $user->id, $now);
        $this->assertSame(['Safeguarding', 'Data protection'], array_column($required, 'name'));
        $this->assertSame(training_data::DUE_SOON, $required[0]->status);
        $this->assertSame(person::COMPLETED, $required[1]->status);
        $this->assertSame(12, $required[1]->months);
        $this->assertSame(training_data::VALID, $required[1]->certstate);

        $certs = training_data::certificates((int) $user->id, $now);
        $states = array_column($certs, 'state', 'name');
        $this->assertSame(training_data::LAPSED, $states['Fire safety']);
        $this->assertSame(training_data::VALID, $states['Data protection']);

        $coming = training_data::coming_up((int) $user->id, 5, $now);
        $this->assertSame(['due', 'renews'], array_column($coming, 'kind'));

        $this->setAdminUser();
        $PAGE->set_url('/local/chronifycompliance/person.php');
        $PAGE->set_context(\context_system::instance());
        $html = $PAGE->get_renderer('local_chronifycompliance')->render(
            new \local_chronifycompliance\output\learner_person((int) $user->id, 'training')
        );
        foreach (
            ['data-region="learner-required"', 'data-status="duesoon"', 'data-status="lapsed"', 'Every year',
                'Enrolled in the course'] as $text
        ) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('[[', $html);
    }
}
