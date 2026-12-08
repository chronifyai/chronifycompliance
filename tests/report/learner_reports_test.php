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
use local_chronifycompliance\data\datasets\dropoff as dropoff_dataset;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(reports\dropoff::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\timetocomplete::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\certifications::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\badges::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\competencies::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(dropoff_dataset::class)]
/**
 * Tests of the Drop off points, Time to complete, Certifications and renewals, Badges and Competencies reports and
 * their datasets.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\reports\dropoff
 * @covers \local_chronifycompliance\report\reports\timetocomplete
 * @covers \local_chronifycompliance\report\reports\certifications
 * @covers \local_chronifycompliance\report\reports\badges
 * @covers \local_chronifycompliance\report\reports\competencies
 * @covers \local_chronifycompliance\data\datasets\moduleviews
 * @covers \local_chronifycompliance\data\datasets\dropoff
 * @covers \local_chronifycompliance\data\datasets\completiontime
 * @covers \local_chronifycompliance\data\datasets\certifications
 * @covers \local_chronifycompliance\data\datasets\badges
 * @covers \local_chronifycompliance\data\datasets\competencies
 */
final class learner_reports_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass[] Learners 1 to 3. */
    private array $learners = [];

    /**
     * A course with three pages and three learners, completions, a renewal period, badges and a learning plan.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $now = time();
        $day = fn(float $days) => (int) ($now - $days * DAYSECS);
        $this->course = $gen->create_course(['fullname' => 'Safeguarding 2026', 'startdate' => $day(100),
            'enddate' => $day(100) + 30 * DAYSECS, 'enablecompletion' => 1]);
        for ($i = 1; $i <= 3; $i++) {
            $this->learners[$i] = $gen->create_user();
            $gen->enrol_user($this->learners[$i]->id, $this->course->id, 'student');
        }

        // Pages: learner 1 opens all three, learner 2 the first, learner 3 the first two, 20 days ago.
        $pages = [];
        foreach (['Welcome video', 'Module 1 reading', 'Module 3 quiz'] as $name) {
            $pages[] = $gen->create_module('page', ['course' => $this->course->id, 'name' => $name]);
        }
        foreach ([1 => 3, 2 => 1, 3 => 2] as $i => $reach) {
            foreach (array_slice($pages, 0, $reach) as $page) {
                $DB->insert_record('logstore_standard_log', ['eventname' => '\\mod_page\\event\\course_module_viewed',
                    'component' => 'mod_page', 'action' => 'viewed', 'target' => 'course_module', 'crud' => 'r', 'edulevel' => 2,
                    'contextid' => \context_module::instance($page->cmid)->id, 'contextlevel' => CONTEXT_MODULE,
                    'contextinstanceid' => $page->cmid, 'userid' => $this->learners[$i]->id, 'courseid' => $this->course->id,
                    'anonymous' => 0, 'timecreated' => $day(20), 'origin' => 'web']);
            }
        }

        // Completions: [learner, enrolled days ago, completed days ago].
        foreach ([[1, 30, 20], [2, 400, 380], [3, 360, 350]] as [$i, $enrolled, $completed]) {
            $DB->insert_record('course_completions', ['userid' => $this->learners[$i]->id, 'course' => $this->course->id,
                'timeenrolled' => $day($enrolled), 'timecompleted' => $day($completed), 'reaggregate' => 0]);
        }
        renewals::set([$this->course->id => 12]);

        // Badges: a site badge earned twice, a course badge never earned.
        $badges = $gen->get_plugin_generator('core_badges');
        $site = $badges->create_badge(['name' => 'Compliance champion', 'type' => 1, 'status' => 1]);
        $badges->create_badge(['name' => 'Course star', 'type' => 2, 'status' => 1, 'courseid' => $this->course->id]);
        foreach ([1, 2] as $i) {
            $DB->insert_record('badge_issued', ['badgeid' => $site->id, 'userid' => $this->learners[$i]->id,
                'uniquehash' => sha1($site->id . '-' . $i), 'dateissued' => $day(3), 'visible' => 1]);
        }

        // Competencies: one plan per learner with two competencies; learner 1 proficient in one, learner 2 rated in one.
        $cgen = $gen->get_plugin_generator('core_competency');
        $framework = $cgen->create_framework(['shortname' => 'Leadership']);
        $template = $cgen->create_template(['shortname' => 'Leaders']);
        $comps = [];
        foreach (['Lead a difficult conversation', 'Plan a team week'] as $name) {
            $comps[] = $c = $cgen->create_competency(['competencyframeworkid' => $framework->get('id'), 'shortname' => $name]);
            $cgen->create_template_competency(['templateid' => $template->get('id'), 'competencyid' => $c->get('id')]);
        }
        foreach ($this->learners as $learner) {
            $cgen->create_plan(['userid' => $learner->id, 'templateid' => $template->get('id'), 'status' => 1]);
        }
        $cgen->create_user_competency(['userid' => $this->learners[1]->id, 'competencyid' => $comps[1]->get('id'),
            'proficiency' => 1, 'grade' => 1]);
        $cgen->create_user_competency(['userid' => $this->learners[2]->id, 'competencyid' => $comps[1]->get('id'),
            'proficiency' => 0, 'grade' => 1]);

        set_config('refreshfirstload', 365, 'local_chronifycompliance');
        foreach (['moduleviews', 'dropoff', 'completiontime', 'certifications', 'badges', 'competencies'] as $id) {
            $dataset = dataset_registry::get_dataset($id);
            refresher::reset($dataset);
            $this->assertSame(refresher::RESULT_DONE, refresher::refresh($dataset, ['pace' => 0])->result, $id);
        }
    }

    /**
     * Values of the four numbers.
     *
     * @param string $id
     * @param array $filters
     * @return string[]
     */
    private function numbers(string $id, array $filters = []): array {
        $report = report_registry::get_report($id);
        return array_column($report->get_numbers(filters::from_array($filters + ['period' => 30])), 'value');
    }

    /**
     * First column and one more of each table row.
     *
     * @param string $id
     * @param int $column
     * @param array $filters
     * @return string[]
     */
    private function table(string $id, int $column, array $filters = []): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array($filters + ['period' => 30]), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][0]['html']) . ': ' . strip_tags($r['cells'][$column]['html']),
            $table['rows']
        );
    }

    /**
     * Drop off points: started, reached the end, stopped part way and the biggest drop.
     */
    public function test_dropoff(): void {
        $this->assertSame(['3', '1', '2', 'Module 1 reading'], $this->numbers('dropoff'));
        $this->assertSame(['3', '1', '0', 'Module 1 reading'], $this->numbers('dropoff', ['extra' => ['away' => 30]]));
        $report = report_registry::get_report('dropoff');
        $chart = $report->get_cards(filters::from_array([]))[0]['cards'][0]['chart']['steps']['rows'];
        $this->assertSame(['3', '2', '1'], array_column($chart, 'display'));
        $this->assertSame(['Safeguarding 2026: 1'], $this->table('dropoff', 5));
        $this->assertSame(
            'In Safeguarding 2026, 33% of learners stop at Module 1 reading',
            $report->get_headline(filters::from_array([]))
        );
    }

    /**
     * Time to complete: the completion in the period, its days and the expected time.
     */
    public function test_time_to_complete(): void {
        $numbers = $this->numbers('timetocomplete');
        $this->assertSame(['10 days', '100%'], [$numbers[0], $numbers[3]]);
        $this->assertSame(['Safeguarding 2026: 10 days'], $this->table('timetocomplete', 3, ['period' => 365]));
    }

    /**
     * Certifications: one valid, one lapsed, one expiring within 30 days.
     */
    public function test_certifications(): void {
        $this->assertSame(['2', '1', '1', '1'], $this->numbers('certifications'));
        $rows = $this->table('certifications', 6);
        $this->assertCount(3, $rows);
        $this->assertStringContainsString('Lapsed', $rows[0]);
    }

    /**
     * Badges: earned, people, available and never earned.
     */
    public function test_badges(): void {
        $this->assertSame(['2', '2', '2', '1'], $this->numbers('badges'));
        $this->assertSame(['2', '2', '1', '0'], $this->numbers('badges', ['extra' => ['type' => 'site']]));
        $this->assertSame(['0', '0', '1', '1'], $this->numbers('badges', ['extra' => ['type' => 'course']]));
        $this->assertSame(['Compliance champion: 2', 'Course star: 0'], $this->table('badges', 2));
    }

    /**
     * Competencies: six ratings, one proficient, one in progress.
     */
    public function test_competencies(): void {
        $this->assertSame(['1', '2', '17%', '67%'], $this->numbers('competencies'));
        $this->assertSame(['Lead a difficult conversation: 0%', 'Plan a team week: 33%'], $this->table('competencies', 3));
    }

    /**
     * A learner deleted leaves no rows in the new datasets.
     */
    public function test_delete_user(): void {
        global $DB;
        $userid = (int) $this->learners[1]->id;
        foreach (['moduleviews', 'dropoff', 'completiontime', 'certifications', 'badges', 'competencies'] as $id) {
            dataset_registry::get_dataset($id)->delete_user($userid);
        }
        foreach (['modview', 'dropuser', 'ctime', 'cert', 'bissue', 'ucomp'] as $table) {
            $this->assertFalse($DB->record_exists('local_chronifycompliance_' . $table, ['userid' => $userid]), $table);
        }
    }
}
