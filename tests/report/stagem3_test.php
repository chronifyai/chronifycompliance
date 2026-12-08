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

use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\course_auditor;
use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\datasets\gradebands;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\readiness;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(reports\coursereadiness::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\gradedistribution::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(readiness::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(gradebands::class)]
/**
 * Tests of the Stage M reports Course readiness and Grade distribution, the readiness checks and their datasets.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\reports\coursereadiness
 * @covers \local_chronifycompliance\report\reports\gradedistribution
 * @covers \local_chronifycompliance\local\readiness
 * @covers \local_chronifycompliance\data\datasets\readiness
 * @covers \local_chronifycompliance\data\datasets\gradebands
 * @covers \local_chronifycompliance\check\completion\readiness_check
 */
final class stagem3_test extends \advanced_testcase {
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
     * @param array $filters
     * @param int $first
     * @param int $second
     * @return string[]
     */
    private function table(string $id, array $filters, int $first, int $second): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array($filters), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][$first]['html']) . ': ' . strip_tags($r['cells'][$second]['html']),
            $table['rows']
        );
    }

    /**
     * Create the course of a demo scenario.
     *
     * @param string $id
     * @return \stdClass
     */
    private function scenario(string $id): \stdClass {
        $class = '\\local_chronifycompliance\\tests\\demo\\scenario\\' . $id;
        $category = $this->getDataGenerator()->create_category();
        return (new $class())->create($this->getDataGenerator(), (int) $category->id);
    }

    /**
     * Readiness checks look only at courses starting within 30 days, and Completion off leaves activities that track
     * completion to Completion tracking off.
     */
    public function test_readiness_checks(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->scenario('readyteacher');
        $check = check_registry::get_check('readyteacher');
        $this->assertTrue($check->applies_to_course($course));
        $started = (object) ['startdate' => time() - DAYSECS];
        $later = (object) ['startdate' => time() + 40 * DAYSECS];
        $this->assertFalse($check->applies_to_course($started));
        $this->assertFalse($check->applies_to_course($later));

        $course = $this->scenario('readycompletion');
        $ids = fn() => array_values(array_unique(array_map(
            fn($f) => $f->checkid,
            course_auditor::audit((int) $course->id, false)->findings
        )));
        $this->assertSame(['readycompletion'], $ids());
        $cmid = $DB->get_field('course_modules', 'id', ['course' => $course->id], IGNORE_MULTIPLE);
        $DB->set_field('course_modules', 'completion', COMPLETION_TRACKING_MANUAL, ['id' => $cmid]);
        rebuild_course_cache((int) $course->id, true);
        $this->assertSame(['trackingoff'], $ids());
    }

    /**
     * Course readiness: two courses starting soon, one ready and one without a teacher, and a running course hidden.
     */
    public function test_coursereadiness(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $ready = $this->scenario('readyenddate');
        $DB->set_field('course', 'enddate', time() + 100 * DAYSECS, ['id' => $ready->id]);
        $this->scenario('readyteacher');
        $running = $this->scenario('readyvisible');
        $DB->set_field('course', 'startdate', time() - 5 * DAYSECS, ['id' => $running->id]);
        $this->refresh(['readiness']);

        $report = report_registry::get_report('coursereadiness');
        $f = filters::from_array([]);
        $this->assertSame(['2', '1', '1', '1'], array_column($report->get_numbers($f), 'value'));
        $this->assertSame(get_string(
            'report:coursereadiness:headline',
            'local_chronifycompliance',
            ['notready' => '1', 'soon' => '2']
        ), $report->get_headline($f));
        $cards = $report->get_cards($f);
        $this->assertEquals([1, 1, 0, 0], array_column($cards[0]['cards'][0]['chart']['columns']['cols'], 'raw'));
        $rows = $this->table('coursereadiness', [], 4, 5);
        sort($rows);
        $this->assertSame(['0: ', '1: No teacher'], $rows);
        $this->assertSame(['1: Hidden from learners'], $this->table(
            'coursereadiness',
            ['extra' => ['state' => 'running']],
            4,
            5
        ));
    }

    /**
     * Bands follow the course letters, and other letters fall back to the default bands.
     */
    public function test_bands(): void {
        $this->assertSame('A', gradebands::band(95, ['93' => 'A', '90' => 'A-', '0' => 'F']));
        $this->assertSame('A', gradebands::band(91, ['93' => 'A', '90' => 'A-', '0' => 'F']));
        $this->assertSame('F', gradebands::band(40, ['50' => 'E', '0' => 'E']));
        $this->assertSame('C', gradebands::band(75, ['50' => 'Pass', '0' => 'Fail']));
    }

    /**
     * Grade distribution: four final grades and one learner who withdrew.
     */
    public function test_gradedistribution(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Statistics refresher']);
        $item = \grade_item::fetch_course_item($course->id);
        $DB->set_field('grade_items', 'gradepass', 60, ['id' => $item->id]);
        foreach ([95, 85, 65, 40] as $grade) {
            $user = $gen->create_user();
            $gen->enrol_user($user->id, $course->id, 'student');
            $DB->insert_record('grade_grades', ['itemid' => $item->id, 'userid' => $user->id, 'finalgrade' => $grade,
                'rawgrademax' => 100, 'timecreated' => time(), 'timemodified' => time()]);
        }
        $left = $gen->create_user();
        $gen->enrol_user($left->id, $course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->refresh(['gradebands']);

        $report = report_registry::get_report('gradedistribution');
        $f = filters::from_array(['period' => 30]);
        // D, F or withdrawn: 65 (D), 40 (F) and the learner who left, 3 of 5.
        $this->assertSame(['4', '75%', '60%', 'C'], array_column($report->get_numbers($f), 'value'));
        $this->assertSame(
            get_string('report:gradedistribution:headline', 'local_chronifycompliance', 60),
            $report->get_headline($f)
        );
        $this->assertSame(['Statistics refresher: 60%'], $this->table('gradedistribution', ['period' => 30], 0, 9));
    }
}
