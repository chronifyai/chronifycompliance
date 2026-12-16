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

use local_chronifycompliance\tests\demo\seeder;
use local_chronifycompliance\tests\demo\site_scenario;

#[\PHPUnit\Framework\Attributes\CoversClass(answerer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(answer_context::class)]
/**
 * Tests of Ask's answers on the demo data.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ask\answerer
 * @covers \local_chronifycompliance\ask\answer_context
 */
final class answerer_test extends \advanced_testcase {
    /**
     * The demo site: demo courses audited, failing site checks, a renewal, required training and a person.
     *
     * @return array Blank => details filling it.
     */
    private function demo(): array {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $courses = seeder::seed(['nocriteria', 'trackingoff']);
        foreach ($courses as $courseid) {
            \local_chronifycompliance\check\course_auditor::audit((int) $courseid);
        }
        $gen = $this->getDataGenerator();
        foreach (['cronstale', 'adminmfa'] as $id) {
            site_scenario::get_all()[$id]->fail($gen);
        }
        \local_chronifycompliance\check\site_auditor::audit(true);
        $course = get_course(reset($courses));
        $user = $gen->create_and_enrol($course, 'student', ['firstname' => 'Maria', 'lastname' => 'Lopez']);
        \local_chronifycompliance\local\renewals::set([$course->id => 12]);
        \local_chronifycompliance\local\required::set([$course->id => ['days' => 30, 'date' => 0, 'cohortid' => 0]]);
        $cohort = $gen->create_cohort(['name' => 'Care assistants']);
        foreach (['progress', 'overdue'] as $dataset) {
            \local_chronifycompliance\data\refresher::refresh(
                \local_chronifycompliance\data\dataset_registry::get_dataset($dataset),
                ['pace' => 0]
            );
        }
        \local_chronifycompliance\plugins\installed::set_demo([
            ['component' => 'block_configurable_reports', 'name' => 'Configurable Reports', 'version' => 2024051300,
                'release' => '4.1.0'],
        ]);
        details::reset();
        matcher::reset();
        $check = \local_chronifycompliance\check\check_registry::get_check('nocriteria');
        $frameworks = \local_chronifycompliance\framework\loader::get_all();
        $fw = reset($frameworks);
        $control = array_key_first($fw->controls);
        $category = $DB->get_record('course', ['id' => $course->id], 'category')->category;
        return [
            'course' => ['value' => (string) $course->id, 'label' => format_string($course->fullname)],
            'category' => ['value' => (string) $category, 'label' => 'Demo'],
            'person' => ['value' => (string) $user->id, 'label' => 'Maria Lopez'],
            'group' => ['value' => 'cohort:' . $cohort->id, 'label' => 'Care assistants'],
            'check' => ['value' => 'nocriteria', 'label' => $check->get_name()],
            'report' => ['value' => 'timespent', 'label' => 'Time spent'],
            'notification' => ['value' => 'overdue', 'label' => 'Overdue'],
            'framework' => ['value' => $fw->id, 'label' => $fw->name],
            'control' => ['value' => $fw->id . ':' . $control, 'label' => $control],
            'plugin' => ['value' => 'block_configurable_reports', 'label' => 'Configurable Reports'],
            'version' => ['value' => '503', 'label' => 'Moodle 5.3'],
            'period' => ['value' => (time() - 7 * DAYSECS) . '-' . time(), 'label' => 'this week'],
            'number' => ['value' => '>3day', 'label' => 'over 3 days'],
            'dataset' => ['value' => 'activity', 'label' => 'Activity'],
            'help' => ['value' => 'fixhelp', 'label' => 'Fix it for me'],
        ];
    }

    /**
     * Every question gets an answer on the demo data: a sentence and somewhere to go, never an error.
     */
    public function test_every_question(): void {
        $fill = $this->demo();
        $generic = [];
        $guided = 0;
        $cards = 0;
        foreach (pool::questions() as $id => $q) {
            $details = array_intersect_key($fill, array_flip($q['blanks']));
            $answer = answerer::answer($id, $details);
            $this->assertNull($answer['needs'], $id);
            $this->assertNotSame('', trim($answer['sentence']), $id);
            $this->assertStringNotContainsString('{', $answer['question'], $id);
            $this->assertTrue((bool) ($answer['links'] || $answer['items']), $id . ' leads nowhere');
            // A guided setup link only for a problem whose check has one (no "This finding has no guided setup").
            foreach (array_merge($answer['links'], $answer['items']) as $link) {
                $url = (string) ($link['url'] ?? '');
                if (preg_match('~/guided\.php\?id=(\d+)~', $url, $m)) {
                    $f = \local_chronifycompliance\local\finding_store::get((int) $m[1]);
                    $this->assertInstanceOf(
                        \local_chronifycompliance\check\guided_fix::class,
                        \local_chronifycompliance\check\check_registry::get_check($f->checkid),
                        $id . ' ' . $url
                    );
                    $guided++;
                }
                if (preg_match('~#finding-(\d+)~', $url)) {
                    $cards++;
                }
            }
            if (str_starts_with($answer['sentence'], 'Open ')) {
                $generic[] = $id;
            }
        }
        // Most answers are worked out from the numbers; the rest point to the page that has them.
        $this->assertLessThan(10, count($generic), implode(', ', $generic));
        // Site problems without a guided setup open their own card.
        $this->assertGreaterThan(0, $cards);
    }

    /**
     * A few answers in their words.
     */
    public function test_answers(): void {
        $fill = $this->demo();
        $answer = answerer::answer('checkproblem', ['check' => $fill['check']]);
        $this->assertSame('crit', $answer['tone']);
        $this->assertMatchesRegularExpression('/: 1 problems in 1 courses/', $answer['sentence']);
        $this->assertCount(1, $answer['items']);

        $answer = answerer::answer('cronrunning');
        $this->assertSame('crit', $answer['tone']);
        $this->assertStringContainsString('Cron', $answer['sentence']);
        $this->assertSame('Fix it for me', $answer['links'][0]['text']);

        $answer = answerer::answer('healthscore');
        $this->assertMatchesRegularExpression('/^Your health score is \d+ out of 100/', $answer['sentence']);

        $answer = answerer::answer('resetduecourse', ['course' => $fill['course']]);
        $this->assertStringContainsString('Reset when due is off', $answer['sentence']);

        $answer = answerer::answer('persondoing', ['person' => $fill['person']]);
        $this->assertStringContainsString('Maria Lopez has 1 required courses', $answer['sentence']);
        $this->assertStringContainsString('person.php', $answer['links'][0]['url']);

        $answer = answerer::answer('coursedoing');
        $this->assertSame('course', $answer['needs']);
        $this->assertSame('Choose a course.', $answer['sentence']);

        $answer = answerer::answer('fixcheck', ['check' => $fill['check']]);
        $this->assertSame(
            \local_chronifycompliance\check\check_registry::get_check('nocriteria')->get_description(),
            $answer['sentence']
        );
    }

    /**
     * People who may not see the plugin get no answers.
     */
    public function test_access(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        answerer::answer('healthscore');
    }
}
