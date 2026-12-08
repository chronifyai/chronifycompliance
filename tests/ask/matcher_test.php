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

#[\PHPUnit\Framework\Attributes\CoversClass(matcher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(details::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(learned::class)]
/**
 * Tests of matching what was typed to the question pool.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\ask\matcher
 * @covers \local_chronifycompliance\ask\details
 * @covers \local_chronifycompliance\ask\text
 * @covers \local_chronifycompliance\ask\learned
 */
final class matcher_test extends \advanced_testcase {
    /** @var array Words that fill each blank on the demo site. */
    private array $fill = [];

    /**
     * A small site with a course, a category, a cohort, a person and an add-on plugin to name.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category(['name' => 'Health and safety']);
        $gen->create_course(['fullname' => 'Fire safety refresher', 'shortname' => 'FIRE', 'category' => $category->id]);
        $gen->create_course(['fullname' => 'Data protection basics', 'shortname' => 'GDPR1']);
        $gen->create_cohort(['name' => 'Care assistants']);
        $gen->create_user(['firstname' => 'Maria', 'lastname' => 'Lopez']);
        \local_chronifycompliance\plugins\installed::set_demo([
            ['component' => 'block_configurable_reports', 'name' => 'Configurable Reports', 'version' => 2024051300,
                'release' => '4.1.0'],
        ]);
        details::reset();
        matcher::reset();
        $this->fill = [
            'course' => 'Fire safety refresher', 'category' => 'Health and safety', 'person' => 'Maria Lopez',
            'group' => 'Care assistants', 'check' => \local_chronifycompliance\check\check_registry::get_check('scormmultisco')
            ->get_name(), 'report' => 'Time spent',
            'notification' => \local_chronifycompliance\notify\registry::get('overdue')->get_name(),
            'framework' => 'GDPR', 'control' => 'PR.AA-01', 'plugin' => 'Configurable Reports', 'version' => '5.3',
            'period' => 'this week', 'number' => 'over 3 days',
            'dataset' => \local_chronifycompliance\data\dataset_registry::get_dataset('activity')->get_name(),
            'help' => 'Fix it for me',
        ];
    }

    /**
     * A question or phrasing with its blanks filled from the demo site.
     *
     * @param string $value
     * @return string
     */
    private function filled(string $value): string {
        return preg_replace_callback('/\{([a-z]+)\}/', fn($m) => $this->fill[$m[1]] ?? $m[0], $value);
    }

    /**
     * Every question is found first when asked in its own words or one of its phrasings, with its blanks filled.
     */
    public function test_every_question_found(): void {
        $misses = [];
        $asked = 0;
        foreach (pool::questions() as $id => $q) {
            foreach (array_merge([pool::text($id)], pool::phrasings($id)) as $way) {
                $typed = $this->filled($way);
                $asked++;
                $result = matcher::match($typed, 3);
                $first = $result['matches'][0]['id'] ?? '';
                if ($first !== $id) {
                    $misses[] = "{$id}: '{$typed}' found {$first}";
                }
            }
        }
        $this->assertSame([], $misses, count($misses) . " of {$asked} ways missed");
    }

    /**
     * Close spelling, everyday words, details, periods and numbers.
     */
    public function test_ways_of_asking(): void {
        $first = fn(string $typed) => matcher::match($typed, 3)['matches'][0];
        $match = $first('how is fire saftey doing');
        $this->assertSame('coursedoing', $match['id']);
        $this->assertSame('Fire safety refresher', $match['details']['course']['label']);
        $this->assertSame('How is Fire safety refresher doing?', $match['text']);

        $match = $first('which kids havent begun fire safety refresher');
        $this->assertSame('hasntstartedcourse', $match['id']);

        $match = $first('students not logged in since monday');
        $this->assertSame('hasntloggedsinceperiod', $match['id']);
        $this->assertSame('since monday', $match['details']['period']['label']);
        [$from, $to] = array_map('intval', explode('-', $match['details']['period']['value']));
        $this->assertLessThan($to, $from);

        $match = $first('maria lopez');
        $this->assertSame('persondoing', $match['id']);
        $this->assertSame('Maria Lopez', $match['details']['person']['label']);

        $match = $first('are we ready to move to the next version');
        $this->assertSame('readyupgradeversion', $match['id']);
        $this->assertArrayHasKey('version', $match['details']);

        $match = $first('2fa for admins');
        $this->assertSame('alladministratorsusemulti', $match['id']);

        $match = $first('whose certificates expire in 30 days');
        $this->assertSame('whosecertificateslapseperiod', $match['id']);
        $this->assertSame('in 30 day', $match['details']['period']['label']);

        // Nothing fits: the three closest are still offered.
        $result = matcher::match('banana smoothie recipe', 3);
        $this->assertTrue($result['nothing']);
        $this->assertCount(3, $result['matches']);
        $this->assertSame(['matches' => [], 'nothing' => true, 'found' => [], 'understood' => []], matcher::match('  ?! '));
    }

    /**
     * Choices people make for a phrase rank that question higher; the site's own phrasings work like synonyms.
     */
    public function test_learning_and_local_words(): void {
        global $DB;
        $typed = 'drop off';
        $before = matcher::match($typed, 3)['matches'];
        $second = $before[1]['id'];
        $this->assertNotSame($second, $before[0]['id']);
        for ($i = 0; $i < 3; $i++) {
            learned::learn($typed, $second);
        }
        learned::learn($typed, 'notaquestion');
        $this->assertSame([$second => 3], learned::counts(learned::phrase($typed)));
        $this->assertSame($second, matcher::match($typed, 3)['matches'][0]['id']);
        $this->assertSame(0, $DB->count_records_select(learned::TABLE_PAIR, $DB->sql_like('phrase', ':p'), ['p' => '%@%']));

        learned::set_word('Residents', 'learners');
        $this->assertSame(['residents' => 'learners'], learned::local_words());
        $this->assertSame('learners overdue', matcher::canonical('residents late'));
        $this->assertSame('peopleoverdue', matcher::match('how many residents are overdue', 1)['matches'][0]['id']);
        learned::delete_word('residents');
        $this->assertSame([], learned::local_words());

        // Cleanup: pairings of questions gone from the pool, and one off choices older than a year.
        $DB->insert_record(learned::TABLE_PAIR, ['phrase' => 'x', 'question' => 'gone', 'count' => 5, 'timemodified' => time()]);
        $DB->insert_record(learned::TABLE_PAIR, ['phrase' => 'y', 'question' => 'healthscore', 'count' => 1,
            'timemodified' => time() - 2 * YEARSECS]);
        $this->assertSame(2, learned::cleanup(time()));
        $this->assertSame(1, $DB->count_records(learned::TABLE_PAIR));
    }

    /**
     * People see only the questions they may ask.
     */
    public function test_access(): void {
        $user = $this->getDataGenerator()->create_user();
        $result = matcher::match('health score', 3, (int) $user->id);
        $this->assertSame([], $result['matches']);
        $this->assertTrue($result['nothing']);
        $this->assertSame('healthscore', matcher::match('health score', 3)['matches'][0]['id']);
    }
}
