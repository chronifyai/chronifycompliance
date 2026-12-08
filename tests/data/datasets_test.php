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

namespace local_chronifycompliance\data;

use local_chronifycompliance\data\datasets\enrolments;
use local_chronifycompliance\data\datasets\plugins;
use local_chronifycompliance\data\datasets\scorm;
use local_chronifycompliance\data\datasets\storage;
use local_chronifycompliance\data\datasets\tasks;

#[\PHPUnit\Framework\Attributes\CoversClass(enrolments::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(storage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(plugins::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(scorm::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(tasks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(refresher::class)]
/**
 * Tests of the enrolments, storage, plugins, SCORM and task datasets, and of snapshot passes.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\data\datasets\enrolments
 * @covers \local_chronifycompliance\data\datasets\storage
 * @covers \local_chronifycompliance\data\datasets\plugins
 * @covers \local_chronifycompliance\data\datasets\scorm
 * @covers \local_chronifycompliance\data\datasets\tasks
 * @covers \local_chronifycompliance\data\refresher
 */
final class datasets_test extends \advanced_testcase {
    /**
     * Refresh to the end, without pauses.
     *
     * @param dataset $dataset
     * @param array $options
     * @return \stdClass
     */
    private function refresh(dataset $dataset, array $options = []): \stdClass {
        return refresher::refresh($dataset, $options + ['pace' => 0]);
    }

    /**
     * Rows of the last complete pass.
     *
     * @param string $table
     * @param string $datasetid
     * @param array $conditions
     * @return array
     */
    private function rows(string $table, string $datasetid, array $conditions = []): array {
        global $DB;
        return array_values($DB->get_records($table, ['pass' => dataset::get_complete_pass($datasetid)] + $conditions));
    }

    /**
     * Today's total of a metric.
     *
     * @param string $datasetid
     * @param string $metric
     * @return int
     */
    private function total(string $datasetid, string $metric): int {
        global $DB;
        return (int) $DB->get_field(
            dataset::TABLE_SUM,
            'value',
            ['dataset' => $datasetid, 'day' => dataset::day_of(), 'metric' => $metric]
        );
    }

    /**
     * Every dataset is registered with a name.
     */
    public function test_registered(): void {
        $this->resetAfterTest();
        $this->assertSame(
            ['accessibility', 'activity', 'aiusage', 'assignments', 'attendance', 'badges', 'certifications',
                'cmtime', 'competencies', 'completiontime', 'coursechanges', 'dropoff', 'enrolments', 'feedback', 'forums',
                'gradebands', 'grades', 'grading', 'h5p', 'messages', 'moduleviews', 'overdue', 'patterns', 'people', 'plugins',
                'progress', 'questionbank', 'quizzes', 'readiness', 'scorm', 'sessions', 'sitetime', 'storage', 'tasks',
                'timespent', 'usertime', 'withdrawals'],
            array_keys(dataset_registry::get_datasets())
        );
        foreach (dataset_registry::get_datasets() as $dataset) {
            $this->assertNotEmpty($dataset->get_name());
        }
    }

    /**
     * Enrolments: active, suspended, ended and new, per course and method; a second pass replaces the first, and a
     * pass in progress is not shown.
     */
    public function test_enrolments(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        foreach (range(1, 3) as $i) {
            $gen->enrol_user($gen->create_user()->id, $course->id);
        }
        $gen->enrol_user($gen->create_user()->id, $course->id, null, 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $gen->enrol_user($gen->create_user()->id, $course->id, null, 'manual', time() - 10 * DAYSECS, time() - DAYSECS);
        $gen->enrol_user($gen->create_user()->id, $course->id, null, 'self');

        $dataset = new enrolments();
        $this->assertSame(refresher::RESULT_DONE, $this->refresh($dataset)->result);
        $rows = array_column($this->rows(enrolments::TABLE, 'enrolments', ['courseid' => $course->id]), null, 'method');
        $this->assertSame(
            ['total' => 5, 'active' => 3, 'suspended' => 1, 'ended' => 1, 'recent' => 5],
            array_map('intval', array_intersect_key((array) $rows['manual'], array_flip(['total', 'active', 'suspended',
            'ended',
            'recent'])))
        );
        $this->assertSame(1, (int) $rows['self']->total);
        $this->assertSame(6, $this->total('enrolments', 'total'));

        // A second pass, stopped after one small batch, is not shown; finishing it replaces the first.
        $gen->enrol_user($gen->create_user()->id, $course->id);
        $first = dataset::get_complete_pass('enrolments');
        $this->waitForSecond();
        $this->assertSame(refresher::RESULT_MORE, $this->refresh($dataset, ['batchsize' => 2, 'maxbatches' => 1])->result);
        $this->assertSame($first, dataset::get_complete_pass('enrolments'));
        $this->assertSame(5, (int) array_column(
            $this->rows(enrolments::TABLE, 'enrolments', ['courseid' => $course->id]),
            'total',
            'method'
        )['manual']);
        $this->refresh($dataset, ['batchsize' => 2]);
        $this->assertGreaterThan($first, dataset::get_complete_pass('enrolments'));
        $this->assertSame(6, (int) array_column(
            $this->rows(enrolments::TABLE, 'enrolments', ['courseid' => $course->id]),
            'total',
            'method'
        )['manual']);
        $this->assertSame(0, $DB->count_records_select(
            enrolments::TABLE,
            'pass <> :pass',
            ['pass' => dataset::get_complete_pass('enrolments')]
        ), 'Older passes are deleted');
        $this->assertSame(7, $this->total('enrolments', 'total'), 'Today replaced, not added');

        $dataset->delete_course((int) $course->id);
        $this->assertSame([], $this->rows(enrolments::TABLE, 'enrolments', ['courseid' => $course->id]));
    }

    /**
     * Storage: files and bytes per course and area; directories do not count.
     */
    public function test_storage(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();
        foreach (['a.txt' => 'hello', 'b.txt' => 'hello world'] as $name => $content) {
            $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'course', 'filearea' => 'overviewfiles',
                'itemid' => 0, 'filepath' => '/', 'filename' => $name], $content);
        }
        $this->refresh(new storage());
        $rows = $this->rows(storage::TABLE, 'storage', ['courseid' => $course->id, 'filearea' => 'overviewfiles']);
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int) $rows[0]->files);
        $this->assertSame(16, (int) $rows[0]->bytes);
        $this->assertGreaterThanOrEqual(2, $this->total('storage', 'files'));
    }

    /**
     * Plugins: activities per course with hidden ones, and blocks.
     */
    public function test_plugins(): void {
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $gen->create_module('page', ['course' => $course->id]);
        $gen->create_module('page', ['course' => $course->id, 'visible' => 0]);
        $gen->create_module('forum', ['course' => $course->id]);
        $gen->create_block('online_users', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $this->refresh(new plugins());
        $rows = [];
        foreach ($this->rows(plugins::TABLE, 'plugins', ['courseid' => $course->id]) as $row) {
            $rows[$row->plugintype . '_' . $row->plugin] = [(int) $row->instances, (int) $row->hidden];
        }
        $this->assertSame([2, 1], $rows['mod_page']);
        $this->assertSame([1, 0], $rows['mod_forum']);
        $this->assertSame([1, 0], $rows['block_online_users']);
        $this->assertGreaterThanOrEqual(3, $this->total('plugins', 'pluginsused'));
    }

    /**
     * SCORM: learners, attempts and outcomes per package.
     */
    public function test_scorm(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $scorm = $gen->create_module('scorm', ['course' => $course->id]);
        $sco = $DB->get_field_select(
            'scorm_scoes',
            'id',
            "scorm = :scorm AND scormtype = 'sco'",
            ['scorm' => $scorm->id],
            IGNORE_MULTIPLE
        );
        $element = $DB->get_field('scorm_element', 'id', ['element' => 'cmi.core.lesson_status'])
            ?: $DB->insert_record('scorm_element', ['element' => 'cmi.core.lesson_status']);
        $users = [$gen->create_user()->id, $gen->create_user()->id, $gen->create_user()->id];
        $tracks = [[$users[0], 1, 'failed'], [$users[0], 2, 'passed'], [$users[1], 1, 'incomplete'], [$users[2], 1, 'failed']];
        foreach ($tracks as [$userid, $number, $status]) {
            $attempt = $DB->insert_record('scorm_attempt', ['userid' => $userid, 'scormid' => $scorm->id, 'attempt' => $number]);
            $DB->insert_record('scorm_scoes_value', ['scoid' => $sco, 'attemptid' => $attempt, 'elementid' => $element,
                'value' => $status, 'timemodified' => 1000 + $number]);
        }
        $this->refresh(new scorm());
        $row = $this->rows(scorm::TABLE, 'scorm', ['scormid' => $scorm->id])[0];
        $this->assertSame([3, 4, 1, 1, 2, 1002], [(int) $row->learners, (int) $row->attempts, (int) $row->completed,
            (int) $row->passed, (int) $row->failed, (int) $row->lastactivity]);
        $this->assertSame(1, $this->total('scorm', 'packages'));
    }

    /**
     * Tasks: runs, failures and run time per task and day, added incrementally.
     */
    public function test_tasks(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $DB->delete_records('task_log');
        $dataset = new tasks();
        $this->refresh($dataset);
        $start = time() - HOURSECS;
        $log = ['type' => 0, 'component' => 'core', 'userid' => 0, 'dbreads' => 0, 'dbwrites' => 0, 'output' => '',
            'hostname' => 'h', 'pid' => 1];
        $DB->insert_record('task_log', $log + ['classname' => '\\core\\task\\a', 'timestart' => $start, 'timeend' => $start + 4,
            'result' => 0]);
        $DB->insert_record('task_log', $log + ['classname' => '\\core\\task\\a', 'timestart' => $start + 60,
            'timeend' => $start + 70, 'result' => 1]);
        $this->refresh($dataset);
        $DB->insert_record('task_log', $log + ['classname' => '\\core\\task\\a', 'timestart' => $start + 120,
            'timeend' => $start + 122, 'result' => 0]);
        $this->refresh($dataset);
        $row = $DB->get_record(tasks::TABLE, ['classname' => '\\core\\task\\a']);
        $this->assertSame([3, 1, 16, 10], [(int) $row->runs, (int) $row->failures, (int) $row->seconds, (int) $row->maxseconds]);
        $this->assertSame(3, (int) $DB->get_field(
            dataset::TABLE_SUM,
            'value',
            ['dataset' => 'tasks', 'day' => dataset::day_of($start), 'metric' => 'runs']
        ));
        $this->assertSame(1, $dataset->delete_older_than(-1));
    }
}
