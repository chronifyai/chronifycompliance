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
use local_chronifycompliance\data\datasets\accessibility as accessibility_dataset;
use local_chronifycompliance\data\datasets\aiusage as aiusage_dataset;
use local_chronifycompliance\data\refresher;
use local_chronifycompliance\output\designed_table;

#[\PHPUnit\Framework\Attributes\CoversClass(reports\aiusage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reports\accessibility::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(aiusage_dataset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(accessibility_dataset::class)]
/**
 * Tests of the Stage M reports AI usage and Accessibility, with their datasets.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\reports\aiusage
 * @covers \local_chronifycompliance\report\reports\accessibility
 * @covers \local_chronifycompliance\data\datasets\aiusage
 * @covers \local_chronifycompliance\data\datasets\accessibility
 */
final class stagem4_test extends \advanced_testcase {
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
     * @param int $first
     * @param int $second
     * @return string[]
     */
    private function table(string $id, int $first, int $second): array {
        $report = report_registry::get_report($id);
        $table = designed_table::export($report, filters::from_array(['period' => 30]), new \moodle_url('/'));
        return array_map(
            fn($r) => strip_tags($r['cells'][$first]['html']) . ': ' . strip_tags($r['cells'][$second]['html']),
            $table['rows']
        );
    }

    /**
     * AI usage: three actions in a course and one on the site, one failed, tokens from the text actions.
     */
    public function test_aiusage(): void {
        global $DB;
        if (!aiusage_dataset::is_installed()) {
            $this->markTestSkipped('No AI subsystem');
        }
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Leadership Foundations']);
        $page = $gen->create_module('page', ['course' => $course->id]);
        $users = [$gen->create_user(), $gen->create_user()];
        $now = time();
        $contexts = [\context_module::instance($page->cmid)->id, \context_course::instance($course->id)->id,
            \context_course::instance($course->id)->id, \context_system::instance()->id];
        foreach ($contexts as $i => $contextid) {
            $actionid = $DB->insert_record('ai_action_generate_text', ['prompt' => 'secret prompt', 'responseid' => 'r' . $i,
                'fingerprint' => '', 'generatedcontent' => 'secret answer', 'finishreason' => 'stop',
                'prompttokens' => 100, 'completiontoken' => 50]);
            $DB->insert_record('ai_action_register', ['actionname' => 'generate_text', 'actionid' => $actionid,
                'success' => $i === 2 ? 0 : 1, 'userid' => $users[$i % 2]->id, 'contextid' => $contextid,
                'provider' => 'aiprovider_openai', 'errorcode' => $i === 2 ? 429 : 0,
                'errormessage' => $i === 2 ? 'Rate limit reached' : null, 'timecreated' => $now - $i * HOURSECS,
                'timecompleted' => $now]);
        }
        $DB->insert_record('ai_policy_register', ['userid' => $users[0]->id, 'contextid' => 1, 'timeaccepted' => $now]);
        $this->refresh(['aiusage']);

        $this->assertSame(0, $DB->count_records_select(aiusage_dataset::TABLE, $DB->sql_like('error', ':p'), ['p' => '%secret%']));
        $report = report_registry::get_report('aiusage');
        $f = filters::from_array(['period' => 30]);
        $numbers = array_column($report->get_numbers($f), 'value');
        $this->assertSame(['4', '2', '600', '25%'], $numbers);
        $cards = $report->get_cards($f);
        $this->assertSame(['Rate limit reached'], array_column($cards[1]['cards'][1]['chart']['hbars']['rows'], 'label'));
        $this->assertSame(['Leadership Foundations: 3'], $this->table('aiusage', 0, 2));
        $this->assertSame('1.9 M', reports\aiusage::tokens(1900000));
        $this->assertSame('512 K', reports\aiusage::tokens(512000));
    }

    /**
     * Accessibility: two checked courses, errors by kind and activity types.
     */
    public function test_accessibility(): void {
        global $CFG, $DB;
        if (!accessibility_dataset::is_installed()) {
            $this->markTestSkipped('No Accessibility toolkit');
        }
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $report = report_registry::get_report('accessibility');
        set_config('enableaccessibilitytools', 0);
        $this->refresh(['accessibility']);
        $this->assertSame(
            get_string('report:accessibility:headline:off', 'local_chronifycompliance'),
            $report->get_headline(filters::from_array([]))
        );

        set_config('enableaccessibilitytools', 1);
        $one = $gen->create_course(['fullname' => 'Leadership Foundations']);
        $two = $gen->create_course(['fullname' => 'Excel for Analysts']);
        $base = ['status' => 1, 'activitiespassed' => 0];
        for ($i = 1; $i <= 7; $i++) {
            $base['errorschecktype' . $i] = 0;
            $base['failedchecktype' . $i] = 0;
            $base['percentchecktype' . $i] = 0;
        }
        $DB->insert_record('tool_brickfield_summary', ['courseid' => $one->id, 'activities' => 10, 'activitiesfailed' => 4,
            'errorschecktype2' => 12, 'errorschecktype4' => 3] + $base);
        $DB->insert_record('tool_brickfield_summary', ['courseid' => $two->id, 'activities' => 10, 'activitiesfailed' => 0]
            + $base);
        foreach ([['mod_page', 8, 4], ['mod_forum', 2, 0]] as [$component, $total, $failed]) {
            $DB->insert_record('tool_brickfield_cache_acts', ['courseid' => $one->id, 'status' => 1, 'component' => $component,
                'totalactivities' => $total, 'failedactivities' => $failed, 'passedactivities' => $total - $failed,
                'errorcount' => 0]);
        }
        $this->refresh(['accessibility']);

        $f = filters::from_array([]);
        $this->assertSame(['2', '1', '15', '20%'], array_column($report->get_numbers($f), 'value'));
        $this->assertSame(get_string(
            'report:accessibility:headline',
            'local_chronifycompliance',
            ['errors' => '15', 'courses' => '1']
        ), $report->get_headline($f));
        $cards = $report->get_cards($f);
        $this->assertSame(['Image', 'Link'], array_column($cards[0]['cards'][0]['chart']['hbars']['rows'], 'label'));
        $this->assertSame(
            get_string('report:accessibility:card:kinds:image', 'local_chronifycompliance'),
            $cards[0]['cards'][0]['note']
        );
        $rows = $this->table('accessibility', 0, 5);
        $this->assertSame(['Leadership Foundations: Image', 'Excel for Analysts: '], $rows);
    }
}
