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

namespace local_chronifycompliance\content;

use local_chronifycompliance\fix\fixer;
use local_chronifycompliance\fix\label_dismiss;

#[\PHPUnit\Framework\Attributes\CoversClass(finder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(view::class)]
/**
 * Step V4: content findings (dead ends, trouble, questions, skipped, slow), the Content tab, its tags and dismissals.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\content\finder
 * @covers \local_chronifycompliance\content\view
 */
final class content_test extends \advanced_testcase {
    /** @var int Pass of the datasets. */
    private const PASS = 1700000000;
    /** @var \stdClass */
    private \stdClass $course;
    /** @var int[] Course modules in course order: five pages, the last needed for completion. */
    private array $cms = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1, 'fullname' => 'Fire safety']);
        foreach (['Welcome', 'Module 1', 'Further reading', 'Module 2', 'Module 3'] as $i => $name) {
            $this->cms[] = (int) $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
                'name' => $name], ['completion' => $i === 4 || $i === 1 ? COMPLETION_TRACKING_MANUAL : COMPLETION_TRACKING_NONE])
                ->cmid;
        }
        foreach (['dropoff', 'cmtime', 'quizzes', 'progress'] as $id) {
            set_config('pass_' . $id, self::PASS, 'local_chronifycompliance');
        }
    }

    /**
     * Twenty learners who opened every page but Further reading; times per page with Module 2 slow.
     */
    private function views_and_times(): void {
        global $DB;
        foreach (range(1, 20) as $u) {
            foreach ($this->cms as $i => $cmid) {
                if ($i === 2 && $u > 4) {
                    continue;
                }
                $DB->insert_record('local_chronifycompliance_modview', ['courseid' => $this->course->id, 'userid' => 1000 + $u,
                    'cmid' => $cmid, 'timefirst' => time() - 60 * DAYSECS, 'timelast' => time() - 60 * DAYSECS]);
            }
        }
        foreach ([300, 600, 400, 2400, 500] as $i => $median) {
            $DB->insert_record('local_chronifycompliance_timecm', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'cmid' => $this->cms[$i], 'modname' => 'page', 'instance' => $i + 1, 'people' => 10, 'median' => $median]);
        }
    }

    public function test_skipped_slow_and_questions(): void {
        global $DB;
        $this->views_and_times();
        $DB->insert_record('local_chronifycompliance_qitem', ['pass' => self::PASS, 'quizid' => 7, 'cmid' => $this->cms[3],
            'courseid' => $this->course->id, 'name' => 'Module 2 check', 'attempts' => 40, 'learners' => 40,
            'passed' => 20, 'avgscore' => 60, 'avgduration' => 600]);
        foreach ([[1, 'Q7', 4, 30], [2, 'Q9', 30, -18], [3, 'Q3', 39, 3], [4, 'Q4', 30, 40]] as [$qid, $name, $correct, $d]) {
            $DB->insert_record('local_chronifycompliance_qques', ['pass' => self::PASS, 'quizid' => 7,
                'courseid' => $this->course->id, 'questionid' => $qid, 'name' => $name, 'attempts' => 40, 'correct' => $correct,
                'scoresum' => 0, 'rightscoresum' => 0, 'scoresquares' => 0, 'discrim' => $d]);
        }
        $this->assertSame(5, finder::note($this->course));
        $all = view::findings((int) $this->course->id);
        $this->assertSame(['question', 'question', 'question', 'skipped', 'slow'], array_column($all, 'kind'));
        $this->assertSame('Further reading', $all[3]->name);
        $this->assertEquals(80, $all[3]->value, '16 of 20 who reached it never opened it');
        $this->assertSame((int) $this->cms[3], (int) $all[4]->cmid);
        $this->assertEquals(5.3, $all[4]->value, 'Module 2: 2400 s against 450 s around it');
        $this->assertSame(['wrong', 'reversed', 'flat'], array_map(fn($f) => $f->facts['type'], array_slice($all, 0, 3)));

        $this->assertSame(
            [$this->cms[2] => ['skipped' => 80.0], $this->cms[3] => ['slow' => 5.3]],
            view::tags((int) $this->course->id)
        );
        $this->assertSame(2, view::count_to_fix((int) $this->course->id), 'Wrong and reversed questions');

        $data = view::export($this->course, '', 20, true);
        $this->assertSame('Q7 (Module 2 check): 90% get it wrong', $data['rows'][0]['title']);
        $this->assertSame('Further reading (page): 80% skip it', $data['rows'][3]['title']);
        $this->assertSame('warn', $data['rows'][3]['tone']);
        $this->assertSame('5.3×', $data['rows'][4]['number']);
        $this->assertSame('3', (string) $data['numbers'][2]['value']);
        $this->assertCount(3, view::export($this->course, finder::QUESTION, 20, true)['rows']);
        $this->assertCount(6, view::csv($this->course), 'A head and five findings');
    }

    public function test_dismiss_comes_back_when_worse(): void {
        global $DB;
        $this->views_and_times();
        finder::note($this->course);
        $slow = array_values(array_filter(view::findings((int) $this->course->id), fn($f) => $f->kind === 'slow'))[0];
        fixer::dismiss_label(
            label_dismiss::KIND_CONTENT,
            (int) $this->course->id,
            0,
            $slow->key,
            ['slow', (string) $slow->value],
            '',
            2
        );
        $this->assertSame([], view::tags((int) $this->course->id)[$this->cms[3]] ?? []);
        $data = view::export($this->course, view::DISMISSED, 20, true);
        $this->assertCount(1, $data['rows']);
        $this->assertNotNull($data['rows'][0]['undo']);

        // Same numbers: still dismissed. Twice as slow: back.
        finder::note($this->course);
        $this->assertCount(1, view::export($this->course, view::DISMISSED, 20, true)['rows']);
        $DB->set_field('local_chronifycompliance_timecm', 'median', 4800, ['cmid' => $this->cms[3]]);
        finder::note($this->course);
        $this->assertCount(0, view::export($this->course, view::DISMISSED, 20, true)['rows']);
    }

    public function test_dead_end_and_trouble(): void {
        global $DB;
        $now = time();
        foreach ($this->cms as $i => $cmid) {
            $DB->insert_record('local_chronifycompliance_dropstep', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'position' => $i + 1, 'cmid' => $cmid, 'name' => 'Step ' . ($i + 1), 'reached' => 30]);
        }
        // Five learners stopped after step 3 for two weeks: stuck before step 4, which has an open problem.
        foreach (range(1, 5) as $u) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            $DB->insert_record('local_chronifycompliance_dropuser', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'userid' => $user->id, 'furthest' => 3, 'steps' => 5, 'lastseen' => $now - 14 * DAYSECS]);
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'userid' => $user->id, 'timeenrolled' => $now - 30 * DAYSECS, 'timecompleted' => 0]);
        }
        $DB->insert_record(\local_chronifycompliance\local\finding_store::TABLE, ['courseid' => $this->course->id,
            'cmid' => $this->cms[3], 'checkid' => 'scormnocompletion', 'component' => 'local_chronifycompliance',
            'severity' => 3, 'baseseverity' => 3, 'fingerprint' => sha1('x'), 'status' => 'open', 'messagekey' => 'x',
            'timecreated' => $now, 'timemodified' => $now, 'lastseen' => $now]);
        // Step 2: 12 reached it long ago and 2 left there; 12 reached it after it was edited and 6 left there.
        $editor = $this->getDataGenerator()->create_user(['firstname' => 'Ana', 'lastname' => 'Ruiz']);
        $edit = $now - 25 * DAYSECS;
        $DB->insert_record('local_chronifycompliance_cchange', ['courseid' => $this->course->id, 'userid' => $editor->id,
            'target' => 'module', 'action' => 'updated', 'cmid' => $this->cms[1], 'objectid' => $this->cms[1],
            'timecreated' => $edit]);
        foreach (range(1, 24) as $u) {
            $after = $u > 12;
            $left = $after ? $u <= 18 : $u <= 2;
            $DB->insert_record('local_chronifycompliance_modview', ['courseid' => $this->course->id, 'userid' => 2000 + $u,
                'cmid' => $this->cms[1], 'timefirst' => $after ? $edit + DAYSECS : $edit - 10 * DAYSECS, 'timelast' => $now]);
            $DB->insert_record('local_chronifycompliance_dropuser', ['pass' => self::PASS, 'courseid' => $this->course->id,
                'userid' => 2000 + $u, 'furthest' => $left ? 2 : 4, 'steps' => 5,
                'lastseen' => $left ? $now - 10 * DAYSECS : $now]);
        }
        finder::note($this->course, $now);
        $all = view::findings((int) $this->course->id);
        $this->assertSame(['deadend', 'trouble'], array_slice(array_column($all, 'kind'), 0, 2));
        $this->assertEquals(5, $all[0]->value);
        $this->assertEquals(50, $all[1]->value);
        $this->assertEquals(17, $all[1]->base);

        $data = view::export($this->course, '', 30, true);
        $this->assertSame('Learners cannot get past Step 4', $data['rows'][0]['title']);
        // A course problem has no guided setup: Fix it for me opens its card on the course report.
        $this->assertStringContainsString('tab=problems#finding-', $data['rows'][0]['action']['url']);
        $this->assertStringContainsString(
            'by Ana Ruiz, 50% of learners who reach it leave the course here, up from 17%.',
            $data['rows'][1]['detail']
        );
        $this->assertSame('2 critical', $data['numbers'][0]['sub']);
        $this->assertEquals(11, $data['numbers'][1]['value'], '5 blocked and 6 left');
    }
}
