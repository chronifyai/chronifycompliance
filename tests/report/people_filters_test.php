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

use local_chronifycompliance\data\datasets\people;

#[\PHPUnit\Framework\Attributes\CoversClass(filters::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(profile_fields::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(template_store::class)]
/**
 * Filters of the reports about people, profile fields and filter templates.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\filters
 * @covers \local_chronifycompliance\report\profile_fields
 * @covers \local_chronifycompliance\report\template_store
 */
final class people_filters_test extends \advanced_testcase {
    /**
     * A custom menu field named chapter.
     *
     * @return int Field id.
     */
    private function chapter_field(): int {
        global $DB;
        $category = $DB->insert_record('user_info_category', ['name' => 'Membership', 'sortorder' => 1]);
        $id = $DB->insert_record('user_info_field', ['shortname' => 'chapter', 'name' => 'Chapter', 'datatype' => 'menu',
            'categoryid' => $category, 'param1' => "Germany Chapter\nParis Chapter", 'description' => '']);
        profile_fields::reset();
        return $id;
    }

    /**
     * Profile fields: standard and custom, with fixed choices or the values people have.
     */
    public function test_profile_fields(): void {
        global $DB;
        $this->resetAfterTest();
        $this->chapter_field();
        $fields = profile_fields::get_fields();
        $this->assertSame(['department', 'institution', 'city', 'country', 'profile_field_chapter'], array_keys($fields));
        $this->assertSame(profile_fields::CUSTOM, $fields['profile_field_chapter']['group']);
        $this->assertSame(['Germany Chapter', 'Paris Chapter'], array_keys(profile_fields::get_values('profile_field_chapter', 1)));

        foreach (['Lyon', 'Berlin', 'Berlin'] as $i => $city) {
            $DB->insert_record(people::TABLE_FIELDS, ['pass' => 7, 'userid' => $i + 10, 'field' => 'city', 'value' => $city]);
        }
        $DB->insert_record(people::TABLE_FIELDS, ['pass' => 7, 'userid' => 20, 'field' => 'country', 'value' => 'DE']);
        $this->assertSame(['Berlin' => 'Berlin', 'Lyon' => 'Lyon'], profile_fields::get_values('city', 7));
        $this->assertSame(['DE' => 'Germany'], profile_fields::get_values('country', 7), 'Countries people have, by name');
        $this->assertSame([], profile_fields::get_values('nosuchfield', 7));
        $this->assertSame('France', profile_fields::label_value('country', 'FR'));

        // The report table pages through AJAX, where $PAGE has no context yet.
        global $PAGE;
        $PAGE = new \moodle_page();
        profile_fields::reset();
        $this->assertSame('Chapter', profile_fields::get_fields()['profile_field_chapter']['label']);
    }

    /**
     * Filters from the request and back: unknown fields, bad values and statuses are dropped; links give the same
     * filters back.
     */
    public function test_round_trip(): void {
        $this->resetAfterTest();
        $this->chapter_field();
        $filters = filters::from_array(['search' => ' anna ', 'showby' => 'category', 'courses' => [3, '3', -1, 'x'],
            'categories' => [5], 'status' => 'atrisk', 'profile' => ['profile_field_chapter' => ['Paris Chapter', ''],
            'city' => [], 'nosuchfield' => ['a']]]);
        $this->assertSame('anna', $filters->search);
        $this->assertSame('category', $filters->showby);
        $this->assertSame([3], $filters->courses);
        $this->assertSame(
            ['city' => [], 'profile_field_chapter' => ['Paris Chapter']],
            $filters->profile,
            'A field with no values stays, as a column'
        );
        $this->assertSame('', filters::from_array(['status' => 'other'])->status);

        $_GET = [];
        foreach ($filters->to_params() as $name => $value) {
            if (preg_match('/^(\w+)\[(\d+)\]$/', $name, $m)) {
                $_GET[$m[1]][(int) $m[2]] = $value;
            } else {
                $_GET[$name] = $value;
            }
        }
        $this->assertEquals($filters, filters::from_request());

        $_GET['removefield'] = 'city';
        $_GET['addfield'] = 'country';
        $back = filters::from_request();
        $this->assertSame(['country' => [], 'profile_field_chapter' => ['Paris Chapter']], $back->profile);
        $_GET = [];
    }

    /**
     * People and course conditions select the right rows.
     */
    public function test_sql(): void {
        global $DB;
        $this->resetAfterTest();
        $this->chapter_field();
        $anna = $this->getDataGenerator()->create_user(['firstname' => 'Anna', 'lastname' => 'Becker']);
        $ben = $this->getDataGenerator()->create_user(['firstname' => 'Ben', 'lastname' => 'Adler', 'email' => 'ben@x.example']);
        foreach ([[$anna, 'Germany Chapter', 'Berlin'], [$ben, 'Paris Chapter', 'Berlin']] as [$user, $chapter, $city]) {
            $DB->insert_record(people::TABLE_FIELDS, ['pass' => 9, 'userid' => $user->id, 'field' => 'profile_field_chapter',
                'value' => $chapter]);
            $DB->insert_record(people::TABLE_FIELDS, ['pass' => 9, 'userid' => $user->id, 'field' => 'city', 'value' => $city]);
        }
        $match = function (array $values) use ($DB, $anna, $ben): array {
            [$where, $params] = filters::from_array($values)->people_sql('u.id', 9);
            $ids = $DB->get_fieldset_sql(
                "SELECT u.id FROM {user} u WHERE u.id IN (:a, :b) AND {$where} ORDER BY u.id",
                $params + ['a' => $anna->id, 'b' => $ben->id]
            );
            return array_map('intval', $ids);
        };
        $this->assertSame([(int) $anna->id, (int) $ben->id], $match([]));
        $this->assertSame([(int) $anna->id], $match(['search' => 'anna b']), 'First and last name together');
        $this->assertSame([(int) $ben->id], $match(['search' => 'BEN@X']), 'Email, any case');
        $this->assertSame([(int) $ben->id], $match(['profile' => ['profile_field_chapter' => ['Paris Chapter']]]));
        $this->assertSame(
            [(int) $anna->id, (int) $ben->id],
            $match(['profile' => ['profile_field_chapter' => ['Paris Chapter', 'Germany Chapter'], 'city' => ['Berlin']]]),
            'Any value of a field, every field'
        );
        $this->assertSame([], $match(['profile' => ['city' => ['Lyon']]]));

        $cat = $this->getDataGenerator()->create_category();
        $sub = $this->getDataGenerator()->create_category(['parent' => $cat->id]);
        $in = $this->getDataGenerator()->create_course(['category' => $sub->id]);
        $out = $this->getDataGenerator()->create_course();
        $courses = function (array $values) use ($DB, $in, $out): array {
            [$where, $params] = filters::from_array($values)->courses_sql('c.id');
            return array_map('intval', $DB->get_fieldset_sql(
                "SELECT c.id FROM {course} c WHERE c.id IN (:a, :b) AND {$where} ORDER BY c.id",
                $params + ['a' => $in->id, 'b' => $out->id]
            ));
        };
        $this->assertSame([(int) $in->id], $courses(['showby' => 'category', 'categories' => [$cat->id]]), 'Subcategories');
        $this->assertSame([(int) $out->id], $courses(['courses' => [$out->id]]));
        $this->assertSame(
            [(int) $in->id, (int) $out->id],
            $courses(['showby' => 'category', 'courses' => [$out->id]]),
            'Courses are ignored when showing by category'
        );
    }

    /**
     * Templates: private to each person, replaced by name, limited, matched to the current filters, deleted.
     */
    public function test_templates(): void {
        $this->resetAfterTest();
        $this->chapter_field();
        $admin = get_admin();
        $other = $this->getDataGenerator()->create_user();
        $paris = filters::from_array(['profile' => ['profile_field_chapter' => ['Paris Chapter']], 'period' => 7]);
        $id = template_store::save((int) $admin->id, 'courseprogress', ' Paris ', $paris);
        template_store::save((int) $other->id, 'courseprogress', 'Mine', $paris);
        template_store::save((int) $admin->id, 'useraccess', 'Other report', $paris);

        $mine = template_store::get_templates((int) $admin->id, 'courseprogress');
        $this->assertCount(1, $mine);
        $this->assertSame('Paris', $mine[0]->name);
        $this->assertArrayNotHasKey('period', $mine[0]->filters, 'The period is not part of a template');
        $this->assertTrue(template_store::matches($mine[0], $paris));
        $this->assertFalse(template_store::matches($mine[0], filters::from_array([])));

        $again = template_store::save((int) $admin->id, 'courseprogress', 'Paris', filters::from_array(['search' => 'x']));
        $this->assertSame($id, $again, 'Same name: replaced');
        $this->assertSame('x', template_store::get_template($id, (int) $admin->id)->filters['search']);
        $this->assertNull(template_store::get_template($id, (int) $other->id), 'Private to the person who saved it');
        $this->assertFalse(template_store::delete($id, (int) $other->id));
        $this->assertTrue(template_store::delete($id, (int) $admin->id));

        try {
            template_store::save((int) $admin->id, 'courseprogress', '  ', $paris);
            $this->fail('An empty name is refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('template:noname', $e->errorcode);
        }
        for ($i = 0; $i < template_store::MAX_PER_REPORT; $i++) {
            template_store::save((int) $admin->id, 'courseprogress', 'T' . $i, $paris);
        }
        $this->expectException(\moodle_exception::class);
        template_store::save((int) $admin->id, 'courseprogress', 'One more', $paris);
    }

    /**
     * Course progress: headlines, headline sentence and the table definition follow the filters.
     */
    public function test_course_progress_report(): void {
        global $DB;
        $this->resetAfterTest();
        $this->chapter_field();
        $course = $this->getDataGenerator()->create_course();
        $anna = $this->getDataGenerator()->create_user();
        $ben = $this->getDataGenerator()->create_user();
        set_config('pass_progress', 5, 'local_chronifycompliance');
        set_config('pass_people', 6, 'local_chronifycompliance');
        foreach ([[$anna, 0, 80], [$ben, time(), null]] as [$user, $completed, $risk]) {
            $DB->insert_record('local_chronifycompliance_progress', ['pass' => 5, 'userid' => $user->id,
                'courseid' => $course->id, 'timeenrolled' => 1, 'timecompleted' => $completed,
                'progress' => $completed ? 100 : 0, 'risk' => $risk]);
        }
        $DB->insert_record(people::TABLE_FIELDS, ['pass' => 6, 'userid' => $anna->id, 'field' => 'profile_field_chapter',
            'value' => 'Paris Chapter']);

        $report = new reports\courseprogress();
        $all = filters::from_array([]);
        $this->assertSame(['1', '0', '1', '1'], array_column($report->get_headlines($all), 'value'));
        $this->assertSame('1 of 2 enrolments are at high risk', $report->get_headline($all));
        $paris = filters::from_array(['profile' => ['profile_field_chapter' => ['Paris Chapter']]]);
        $this->assertSame('1 of 1 enrolments are at high risk', $report->get_headline($paris));
        $table = $report->get_table($paris);
        $this->assertSame(
            ['person', 'pf0', 'course', 'progress', 'risk', 'reasons', 'finishby', 'time', 'enrolled', 'completed'],
            array_column($table['columns'], 'name')
        );
        $this->assertNull($report->get_headline(filters::from_array(['search' => 'nobody'])));
    }

    /**
     * User access: at risk from the setting, status filter, headline.
     */
    public function test_user_access_report(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('pass_people', 6, 'local_chronifycompliance');
        $now = time();
        foreach ([0, $now - 40 * DAYSECS, $now - DAYSECS] as $i => $lastaccess) {
            $user = $this->getDataGenerator()->create_user();
            $DB->insert_record(people::TABLE, ['pass' => 6, 'userid' => $user->id, 'timecreated' => 1,
                'lastaccess' => $lastaccess, 'courses' => $i]);
        }
        $report = new reports\useraccess();
        $this->assertSame(['2', '1', '1'], array_column($report->get_headlines(filters::from_array([])), 'value'));
        $this->assertSame('2 of 3 people are at risk', $report->get_headline(filters::from_array([])));
        $this->assertSame('2 of 2 people are at risk', $report->get_headline(filters::from_array(['status' => 'atrisk'])));
        $this->assertSame('0 of 1 people are at risk', $report->get_headline(filters::from_array(['status' => 'notatrisk'])));

        set_config('access_risk_days', 60, 'local_chronifycompliance');
        $this->assertSame('1 of 3 people are at risk', $report->get_headline(filters::from_array([])), 'Setting followed');
    }
}
