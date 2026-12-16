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

namespace local_chronifycompliance\review;

use local_chronifycompliance\course\week;
use local_chronifycompliance\output\review_pages;

/**
 * The free review offer: the review file and when the card shows.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chronifycompliance\review\review_file
 * @covers     \local_chronifycompliance\review\offer
 */
final class review_file_test extends \advanced_testcase {
    /**
     * A course that needs a look, with a learner whose details must never reach the file.
     *
     * @return \stdClass The course.
     */
    private function site(): \stdClass {
        global $DB;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Secret Harbour Safety', 'shortname' => 'SHS101']);
        $user = $gen->create_user(['email' => 'pat.learner@example.org', 'username' => 'patlearner']);
        $gen->enrol_user($user->id, $course->id, 'student');
        $DB->insert_record(week::TABLE, ['courseid' => $course->id, 'position' => 1, 'reason' => 'stuck',
            'details' => json_encode(['learners' => 4]), 'timecreated' => time()]);
        return $course;
    }

    /**
     * The file has its format, only the parts chosen, and no personal data or course names unless asked.
     */
    public function test_file_holds_no_personal_data(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->site();

        $json = (new review_file(review_file::default_parts()))->json();
        $file = json_decode($json, true);
        $this->assertSame(review_file::FORMAT, $file['format']);
        $this->assertSame(review_file::VERSION, $file['version']);
        $this->assertArrayNotHasKey('plan', $file);
        $this->assertSame(1, $file['courses']['courses'][0]['number']);
        foreach (['pat.learner@example.org', 'patlearner', 'Secret Harbour Safety', 'SHS101', 'admin@'] as $never) {
            $this->assertStringNotContainsString($never, $json);
        }
        $this->assertStringNotContainsString($GLOBALS['CFG']->dataroot, $json);

        // With course names on, the name is there, and people still are not.
        $json = (new review_file(['courses'], true))->json();
        $this->assertStringContainsString('Secret Harbour Safety', $json);
        $this->assertStringNotContainsString('pat.learner@example.org', $json);
        $this->assertSame(['courses'], json_decode($json, true)['parts']);
        $this->assertNotEmpty($course->id);
    }

    /**
     * Every part builds, and the pages show the course's issues in a sentence.
     */
    public function test_every_part_and_pages(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->site();
        $file = (new review_file(review_file::PARTS))->build();
        foreach (review_file::PARTS as $part) {
            $this->assertArrayHasKey($part, $file);
        }
        $this->assertMatchesRegularExpression('/^chronify-review-[a-z0-9-]+-\d{4}-\d{2}-\d{2}\.json$/', review_file::filename());
        $data = (new review_pages($file))->export_for_template($PAGE->get_renderer('core'));
        $this->assertNotEmpty($data['courses']);
        $this->assertNotSame('', $data['courses'][0]['issues']);
    }

    /**
     * The card shows to site administrators with a score, and stays away when put away or turned off.
     */
    public function test_card_rules(): void {
        $this->resetAfterTest();
        $now = 1_800_000_000;
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(offer::card(60, $now));

        $this->setAdminUser();
        $this->assertFalse(offer::card(null, $now));
        $this->assertTrue(offer::card(60, $now));
        $this->assertNotNull(offer::line('criticals'));

        offer::put_away('notnow', $now);
        $this->assertFalse(offer::card(60, $now + DAYSECS));
        $this->assertTrue(offer::card(60, $now + offer::NOT_NOW + 1));

        offer::put_away('downloaded', $now);
        $this->assertFalse(offer::card(60, $now + offer::NOT_NOW + 1));

        set_config('feature_offer', 0, 'local_chronifycompliance');
        $this->assertNull(offer::line('criticals'));
        $this->assertFalse(offer::card(60, $now + 2 * offer::AFTER_DOWNLOAD));
        set_config('feature_offer', 1, 'local_chronifycompliance');

        offer::put_away('never', $now);
        $this->assertFalse(offer::card(60, $now + 2 * offer::AFTER_DOWNLOAD));
    }
}
