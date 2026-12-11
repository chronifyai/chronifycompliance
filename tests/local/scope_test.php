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

namespace local_chronifycompliance\local;

use local_chronifycompliance\ask\details;
use local_chronifycompliance\ask\pool;
use local_chronifycompliance\report\filters;
use local_chronifycompliance\report\report_registry;

#[\PHPUnit\Framework\Attributes\CoversClass(scope::class)]
/**
 * Tests of the limited views: program managers, teachers and advisors.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\local\scope
 */
final class scope_test extends \advanced_testcase {
    /** @var array The site: categories, courses, people and roles. */
    private array $site = [];

    /**
     * Two categories (one with a subcategory), three courses, a leader, a program manager, a teacher and two advisors.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $system = \context_system::instance();
        $a = $gen->create_category(['name' => 'Nursing']);
        $a1 = $gen->create_category(['name' => 'Nursing first year', 'parent' => $a->id]);
        $b = $gen->create_category(['name' => 'Business']);
        $c1 = $gen->create_course(['category' => $a1->id, 'fullname' => 'Anatomy basics']);
        $c2 = $gen->create_course(['category' => $b->id, 'fullname' => 'Marketing 1']);
        $c3 = $gen->create_course(['category' => $b->id, 'fullname' => 'Finance 1']);
        $users = [];
        foreach (['leader', 'manager', 'teacher', 'advisor', 'advisor2', 'l1', 'l2', 'l3'] as $name) {
            $users[$name] = $gen->create_user(['firstname' => ucfirst($name), 'lastname' => 'Person']);
        }
        $cap = 'local/chronifycompliance:';
        $leader = create_role('Leader', 'lccleader', '');
        assign_capability($cap . 'viewsitereport', CAP_ALLOW, $leader, $system->id);
        role_assign($leader, $users['leader']->id, $system->id);
        $manager = create_role('Program manager', 'lccmanager', '');
        assign_capability($cap . 'viewcategoryreport', CAP_ALLOW, $manager, $system->id);
        role_assign($manager, $users['manager']->id, \context_coursecat::instance($a->id)->id);
        $teacher = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability($cap . 'viewcoursereport', CAP_ALLOW, $teacher, $system->id, true);
        $gen->enrol_user($users['teacher']->id, $c2->id, 'editingteacher');
        foreach (['l1' => $c1, 'l2' => $c2, 'l3' => $c3] as $name => $course) {
            $gen->enrol_user($users[$name]->id, $course->id, 'student');
        }
        $advisor = create_role('Advisor', 'lccadvisor', '');
        assign_capability($cap . 'viewadvisees', CAP_ALLOW, $advisor, $system->id);
        role_assign($advisor, $users['advisor']->id, \context_user::instance($users['l1']->id)->id);
        role_assign($advisor, $users['advisor2']->id, $system->id);
        $cohort = $gen->create_cohort(['name' => 'Advisees of advisor2']);
        cohort_add_member($cohort->id, $users['advisor2']->id);
        cohort_add_member($cohort->id, $users['l3']->id);
        set_config(scope::COHORT_SETTING, (string) $cohort->id, 'local_chronifycompliance');
        accesslib_clear_all_caches_for_unit_testing();
        scope::reset();
        $this->site = ['a' => $a, 'a1' => $a1, 'b' => $b, 'c1' => $c1, 'c2' => $c2, 'c3' => $c3, 'users' => $users];
    }

    /**
     * Each role sees what it covers, and nobody else sees anything.
     */
    public function test_scopes(): void {
        $s = $this->site;
        $u = $s['users'];
        $leader = scope::for_user((int) $u['leader']->id);
        $this->assertTrue($leader->site);
        $this->assertNull($leader->course_ids());

        $manager = scope::for_user((int) $u['manager']->id);
        $this->assertFalse($manager->site);
        $this->assertSame([(int) $s['a']->id, (int) $s['a1']->id], $manager->categories);
        $this->assertSame([(int) $s['c1']->id], $manager->course_ids());
        $this->assertTrue($manager->allows_user((int) $u['l1']->id));
        $this->assertFalse($manager->allows_user((int) $u['l2']->id));

        $teacher = scope::for_user((int) $u['teacher']->id);
        $this->assertSame([(int) $s['c2']->id], $teacher->courses);
        $this->assertTrue($teacher->allows_course((int) $s['c2']->id));
        $this->assertFalse($teacher->allows_course((int) $s['c3']->id));
        $this->assertTrue($teacher->allows_user((int) $u['l2']->id));
        $this->assertFalse($teacher->allows_user((int) $u['l3']->id));
        $categories = $teacher->filter_categories(\core_course_category::make_categories_list());
        $this->assertSame([(int) $s['b']->id], array_keys($categories));

        $advisor = scope::for_user((int) $u['advisor']->id);
        $this->assertSame([(int) $u['l1']->id], $advisor->people);
        $this->assertFalse($advisor->covers_courses());
        $this->assertSame([scope::PEOPLE], $advisor->kinds());
        $advisor2 = scope::for_user((int) $u['advisor2']->id);
        $this->assertSame([(int) $u['l3']->id], $advisor2->people);

        $learner = scope::for_user((int) $u['l1']->id);
        $this->assertFalse($learner->any());
    }

    /**
     * Report conditions are cut to the person's courses and people.
     */
    public function test_sql(): void {
        global $DB;
        $s = $this->site;
        $u = $s['users'];
        $count = function (array $where) use ($DB): int {
            $sql = "SELECT COUNT(1) FROM {course} c WHERE c.id <> " . SITEID . " AND {$where[0]}";
            return $DB->count_records_sql($sql, $where[1]);
        };
        $this->setUser($u['leader']);
        $this->assertSame(3, $count((new filters())->course_sql('c.id')));
        $this->setUser($u['manager']);
        $this->assertSame(1, $count((new filters())->course_sql('c.id')));
        $this->setUser($u['teacher']);
        $this->assertSame(1, $count((new filters())->courses_sql('c.id')));
        $this->assertSame(0, $count((new filters(30, 0, (int) $s['c3']->id))->course_sql('c.id')));
        $this->setUser($u['advisor']);
        // Advisors are limited by people, not courses.
        $this->assertSame(3, $count((new filters())->course_sql('c.id')));
        [$sql, $params] = (new filters())->people_sql('u.id', 0);
        $this->assertSame(1, $DB->count_records_sql("SELECT COUNT(1) FROM {user} u WHERE {$sql}", $params));
    }

    /**
     * Reports and questions about the whole site stay with leaders.
     */
    public function test_reports_and_questions(): void {
        $u = $this->site['users'];
        $this->setUser($u['teacher']);
        $reports = report_registry::get_allowed_reports();
        $this->assertArrayHasKey('assignments', $reports);
        $this->assertArrayHasKey('courseprogress', $reports);
        $this->assertArrayNotHasKey('siteload', $reports);
        $this->assertTrue(pool::allowed('assignmentscomelate'));
        $this->assertFalse(pool::allowed('healthscore'));
        $this->assertFalse(pool::allowed('busysite'));

        $this->setUser($u['advisor']);
        $reports = report_registry::get_allowed_reports();
        $this->assertArrayHasKey('courseprogress', $reports);
        $this->assertArrayNotHasKey('assignments', $reports);
        $this->assertTrue(pool::allowed('hasntstartedcourse'));
        $this->assertFalse(pool::allowed('assignmentscomelate'));

        $this->setUser($u['leader']);
        $this->assertTrue(pool::allowed('healthscore'));
        $this->assertCount(count(report_registry::get_reports()), report_registry::get_allowed_reports());
    }

    /**
     * Ask offers only the courses and people in view.
     */
    public function test_details(): void {
        $s = $this->site;
        $candidates = [
            ['blank' => 'course', 'value' => (string) $s['c2']->id, 'label' => 'Marketing 1'],
            ['blank' => 'course', 'value' => (string) $s['c3']->id, 'label' => 'Finance 1'],
            ['blank' => 'person', 'value' => (string) $s['users']['l2']->id, 'label' => 'L2'],
            ['blank' => 'person', 'value' => (string) $s['users']['l3']->id, 'label' => 'L3'],
            ['blank' => 'check', 'value' => 'adminmfa', 'label' => 'MFA'],
            ['blank' => 'period', 'value' => '1-2', 'label' => 'this week'],
        ];
        $this->setUser($s['users']['teacher']);
        $kept = array_column(details::in_view($candidates), 'label');
        $this->assertSame(['Marketing 1', 'L2', 'this week'], $kept);
        $this->setUser($s['users']['leader']);
        $this->assertCount(6, details::in_view($candidates));
    }

    /**
     * Pages for every view open for a teacher; the learner report of someone outside their courses does not.
     */
    public function test_pages(): void {
        $s = $this->site;
        $this->setUser($s['users']['teacher']);
        $this->assertTrue(page::show_primary_item());
        $pages = \local_chronifycompliance\output\workspace_nav::get_pages();
        $this->assertSame(['plan', 'reports', 'help'], array_keys($pages));
        $person = new \local_chronifycompliance\learner\person((int) $s['users']['l2']->id);
        $rows = [(object) ['courseid' => (int) $s['c2']->id], (object) ['courseid' => (int) $s['c3']->id],
            (object) ['courseid' => 0]];
        $this->assertCount(2, $person->mine($rows));
        $this->setUser($s['users']['l1']);
        $this->assertFalse(page::show_primary_item());
        $this->expectException(\required_capability_exception::class);
        scope::require_any();
    }
}
