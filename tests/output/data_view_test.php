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

namespace local_chronifycompliance\output;

use local_chronifycompliance\data\dataset_registry;
use local_chronifycompliance\data\refresher;

#[\PHPUnit\Framework\Attributes\CoversClass(data_view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(refresher::class)]
/**
 * Tests of the Data processing page and of cancelling refreshes.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\output\data_view
 * @covers \local_chronifycompliance\data\refresher
 */
final class data_view_test extends \advanced_testcase {
    /**
     * State row of a dataset.
     *
     * @param string $id
     * @param array $fields
     */
    private function state(string $id, array $fields): void {
        global $DB;
        $DB->delete_records(refresher::TABLE, ['dataset' => $id]);
        $DB->insert_record(refresher::TABLE, $fields + ['dataset' => $id, 'status' => 'idle', 'highwater' => 0, 'rowsread' => 0,
            'runtime' => 0, 'timefinished' => 0, 'timemodified' => time()]);
    }

    /**
     * Row of a dataset in the view.
     *
     * @param string $id
     * @return array
     */
    private function row(string $id): array {
        return data_view::export_dataset(dataset_registry::get_dataset($id));
    }

    /**
     * Every state shows the right label and action.
     */
    public function test_states(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame(['never', false, true], array_values(array_intersect_key(
            $this->row('tasks'),
            array_flip(['status', 'canrefresh', 'cancancel'])
        )));

        $this->state('tasks', ['status' => 'idle', 'timefinished' => time(), 'rowsread' => 1234, 'runtime' => 65]);
        $row = $this->row('tasks');
        $this->assertSame('ok', $row['status']);
        $this->assertSame('1,234', $row['rows']);
        $this->assertNotEmpty($row['last']);

        refresher::request('tasks');
        $row = $this->row('tasks');
        $this->assertSame('requested', $row['status']);
        $this->assertTrue($row['cancancel']);

        $this->state('enrolments', ['status' => 'running']);
        $this->assertSame('running', $this->row('enrolments')['status']);
        $this->assertTrue($this->row('enrolments')['hasprogress']);

        $this->state('storage', ['status' => 'queued']);
        $this->assertSame('firstload', $this->row('storage')['status']);

        $this->state('plugins', ['status' => 'failed', 'lasterror' => 'Table missing', 'timefinished' => time() - DAYSECS]);
        $row = $this->row('plugins');
        $this->assertSame('failed', $row['status']);
        $this->assertStringContainsString('Table missing', $row['error']);
        $this->assertTrue($row['canrefresh']);

        $data = (new data_view())->export_for_template($PAGE->get_renderer('core'));
        $this->assertCount(count(dataset_registry::get_datasets()), $data['datasets']);
        $this->assertTrue($data['canmanage']);
        $this->assertFalse($data['paused']);
        $this->assertCount(6, $data['settings']);
    }

    /**
     * The next refresh is the start of the next window when the window is closed.
     */
    public function test_next_refresh(): void {
        $this->resetAfterTest();
        $this->setTimezone('UTC', 'UTC');
        set_config('refreshhours', '1-5', 'local_chronifycompliance');
        // Noon two days ahead, after the task's next run, so the result does not depend on today's date.
        $noon = usergetmidnight(time() + 2 * DAYSECS, 'UTC') + 12 * HOURSECS;
        $next = data_view::get_next_refresh($noon);
        $this->assertSame($noon + 13 * HOURSECS, $next, '01:00 the next day');
        set_config('refreshhours', '', 'local_chronifycompliance');
        $this->assertGreaterThanOrEqual($noon, data_view::get_next_refresh($noon), 'Any time: the next task run');
    }

    /**
     * Cancel drops a waiting Refresh now, stops a queued refresh, and asks a running one to stop.
     */
    public function test_cancel(): void {
        $this->resetAfterTest();
        refresher::request('tasks');
        $this->assertTrue(refresher::is_requested('tasks'));
        refresher::cancel('tasks');
        $this->assertFalse(refresher::is_requested('tasks'));

        $this->state('storage', ['status' => 'queued', 'highwater' => 50]);
        refresher::cancel('storage');
        $this->assertSame('idle', refresher::get_state('storage')->status);
        $this->assertSame(50, (int) refresher::get_state('storage')->highwater, 'What was loaded stays');

        $this->state('enrolments', ['status' => 'running']);
        refresher::cancel('enrolments');
        $this->assertTrue(refresher::is_cancel_requested('enrolments'));
        $this->assertSame('running', refresher::get_state('enrolments')->status);

        $this->state('plugins', ['status' => 'running', 'timemodified' => time() - 2 * HOURSECS]);
        refresher::cancel('plugins');
        $this->assertSame('idle', refresher::get_state('plugins')->status, 'A run that died is stopped at once');
    }

    /**
     * A running refresh stops before its next batch when cancelled.
     */
    public function test_running_refresh_stops(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $DB->delete_records('task_log');
        $log = ['type' => 0, 'component' => 'core', 'classname' => '\\core\\task\\x', 'userid' => 0, 'dbreads' => 0,
            'dbwrites' => 0, 'result' => 0, 'output' => '', 'hostname' => 'h', 'pid' => 1];
        foreach (range(1, 5) as $i) {
            $DB->insert_record('task_log', $log + ['timestart' => time() - $i, 'timeend' => time()]);
        }
        $dataset = dataset_registry::get_dataset('tasks');
        refresher::reset($dataset);
        $this->state('tasks', ['highwater' => 0]);
        $outcome = refresher::refresh($dataset, ['batchsize' => 2, 'maxbatches' => 1, 'pace' => 0]);
        $this->assertSame(refresher::RESULT_MORE, $outcome->result);
        set_config('cancel_tasks', time(), 'local_chronifycompliance');
        $DB->set_field(refresher::TABLE, 'status', 'running', ['dataset' => 'tasks']);
        $outcome = refresher::refresh($dataset, ['batchsize' => 2, 'pace' => 0]);
        $this->assertSame(refresher::RESULT_DONE, $outcome->result, 'A cancel from before this refresh started is ignored');

        // A cancel that arrives while batches are read stops before the next batch.
        $cancelling = new class extends \local_chronifycompliance\data\datasets\tasks {
            /**
             * Read, then an administrator presses Cancel.
             *
             * @param int $after
             * @param int $limit
             * @return array
             */
            public function read(int $after, int $limit): array {
                set_config('cancel_tasks', time(), 'local_chronifycompliance');
                return parent::read($after, $limit);
            }
        };
        refresher::reset($dataset);
        $this->state('tasks', ['highwater' => 0]);
        $outcome = refresher::refresh($cancelling, ['batchsize' => 2, 'pace' => 0]);
        $this->assertSame(refresher::RESULT_CANCELLED, $outcome->result);
        $this->assertSame(1, $outcome->batches);
        $this->assertSame('idle', refresher::get_state('tasks')->status);
        $this->assertFalse(refresher::is_cancel_requested('tasks'));
    }
}
