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

#[\PHPUnit\Framework\Attributes\CoversClass(pool::class)]
/**
 * Tests of the question pool of Ask.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ask\pool
 */
final class pool_test extends \advanced_testcase {
    /**
     * The pool is complete: every report, page, check and notification is reached, and every question has its words.
     */
    public function test_complete(): void {
        $this->assertSame([], pool::problems());
        $questions = pool::questions();
        $this->assertCount(216, $questions);
        $this->assertSame(pool::AREAS, array_values(array_unique(array_column($questions, 'area'))));
        $this->assertSame('What is our health score?', pool::text('healthscore'));
        $this->assertSame('Why can\'t learners complete {course}?', pool::text('cantlearnerscompletecourse'));
        $this->assertSame(['course won\'t complete', 'stuck at 99%'], pool::phrasings('cantlearnerscompletecourse'));
        $this->assertContains('students', pool::synonyms()['learners']);
        // Each question can be asked in at least two ways.
        foreach (array_keys($questions) as $id) {
            $this->assertNotEmpty(pool::phrasings($id), $id);
        }
    }

    /**
     * A report no question reads, an unknown kind and blanks that differ from the words are reported.
     */
    public function test_problems(): void {
        $this->resetAfterTest();
        $data = pool::data();
        $broken = $data;
        foreach ($broken['questions'] as &$q) {
            $q['reads'] = array_values(array_diff($q['reads'], ['report:storage']));
            if ($q['id'] === 'healthscore') {
                $q['kind'] = 'guess';
            }
            if ($q['id'] === 'cantlearnerscompletecourse') {
                $q['blanks'] = [];
            }
        }
        unset($q);
        $property = new \ReflectionProperty(pool::class, 'data');
        $property->setValue(null, $broken);
        $problems = implode("\n", pool::problems());
        $this->assertStringContainsString('No question reads the report storage', $problems);
        $this->assertStringContainsString("healthscore: unknown kind 'guess'", $problems);
        $this->assertStringContainsString('cantlearnerscompletecourse: the blanks in the words (course) differ', $problems);
        pool::reset();
        $this->assertSame([], pool::problems());
    }
}
