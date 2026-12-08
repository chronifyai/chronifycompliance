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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\notify\notifications\compliance_base;
use local_chronifycompliance\notify\notifications\manager_base;
use local_chronifycompliance\notify\sender;
use renderer_base;

/**
 * Notifications: coverage. Who the notifications can actually reach: administrators, learners on required training,
 * teachers, managers by category and the compliance contact.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifications_coverage implements \core\output\named_templatable, \renderable {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var int People listed under See who. */
    public const SHOWN = 50;

    /**
     * Constructor.
     *
     * @param string $who Group whose people are listed: admins, learners or teachers.
     * @param bool $contacts Whether the compliance contact form is open.
     */
    public function __construct(
        /** @var string Group listed. */
        private string $who = '',
        /** @var bool Contact form open. */
        private bool $contacts = false
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/notifications_coverage';
    }

    /**
     * Who of some people a notification can reach: not suspended and not turned off in their preferences.
     *
     * @param int[] $userids
     * @param string $provider
     * @return array total, reached, missed (user id => off or suspended).
     */
    public static function reach(array $userids, string $provider): array {
        global $DB;
        $userids = array_values(array_unique(array_map('intval', $userids)));
        $missed = [];
        $name = 'message_provider_local_chronifycompliance_' . $provider . '_enabled';
        foreach (array_chunk($userids, 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            foreach ($DB->get_fieldset_select('user', 'id', "id {$insql} AND (suspended = 1 OR deleted = 1)", $params) as $id) {
                $missed[(int) $id] = sender::SUSPENDED;
            }
            $off = $DB->get_fieldset_select(
                'user_preferences',
                'userid',
                "userid {$insql} AND name = :name AND value = :none",
                $params + ['name' => $name, 'none' => 'none']
            );
            foreach ($off as $id) {
                $missed[(int) $id] ??= sender::OFF;
            }
        }
        return ['total' => count($userids), 'reached' => count($userids) - count($missed), 'missed' => $missed];
    }

    /**
     * Learners with required training not finished yet.
     *
     * @return int[]
     */
    public static function required_learners(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT userid FROM {local_chronifycompliance_odue} WHERE pass = :pass AND kind = :kind AND timecompleted = 0',
            ['pass' => dataset::get_complete_pass('overdue'), 'kind' => 'required']
        ));
    }

    /**
     * Teachers of courses with learners.
     *
     * @return int[]
     */
    public static function teachers(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT teacherid FROM {local_chronifycompliance_gteacher} WHERE pass = :pass AND teacherid > 0',
            ['pass' => dataset::get_complete_pass('grading')]
        ));
    }

    /**
     * Top categories with learners, their managers and how many learners.
     *
     * @return array [rows (id, name, managers, learners), system managers (names)]
     */
    public static function categories(): array {
        global $DB;
        $cats = $DB->get_records('course_categories', null, 'sortorder', 'id, name, path, parent');
        $top = [];
        foreach ($cats as $cat) {
            $top[(int) $cat->id] = (int) explode('/', trim($cat->path, '/'))[0];
        }
        $learners = [];
        $rows = $DB->get_records_sql_menu(
            'SELECT c.category, COUNT(DISTINCT p.userid) FROM {local_chronifycompliance_progress} p
               JOIN {course} c ON c.id = p.courseid
              WHERE p.pass = :pass GROUP BY c.category',
            ['pass' => dataset::get_complete_pass('progress')]
        );
        foreach ($rows as $category => $count) {
            $t = $top[(int) $category] ?? 0;
            if ($t) {
                $learners[$t] = ($learners[$t] ?? 0) + (int) $count;
            }
        }
        $roles = array_keys(get_archetype_roles('manager'));
        $managers = [];
        $system = [];
        if ($roles) {
            [$insql, $params] = $DB->get_in_or_equal($roles, SQL_PARAMS_NAMED);
            $fields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
            $assigned = $DB->get_recordset_sql(
                "SELECT ra.id, ctx.contextlevel, ctx.instanceid, u.id AS userid, {$fields}
                   FROM {role_assignments} ra
                   JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel IN (:system, :category)
                   JOIN {user} u ON u.id = ra.userid AND u.deleted = 0
                  WHERE ra.roleid {$insql}",
                $params + ['system' => CONTEXT_SYSTEM, 'category' => CONTEXT_COURSECAT]
            );
            foreach ($assigned as $a) {
                if ((int) $a->contextlevel === CONTEXT_SYSTEM) {
                    $system[(int) $a->userid] = fullname($a);
                } else {
                    $managers[(int) $a->instanceid][(int) $a->userid] = fullname($a);
                }
            }
            $assigned->close();
        }
        $out = [];
        foreach ($learners as $id => $count) {
            $out[] = ['id' => $id, 'name' => format_string($cats[$id]->name), 'managers' => array_values($managers[$id] ?? []),
                'learners' => $count];
        }
        return [$out, array_values($system)];
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $DB;
        $rows = [];

        // Administrators and critical alerts.
        $admins = get_admins();
        $reach = self::reach(array_keys($admins), 'ncritsecurity');
        $webonly = [];
        foreach ($admins as $admin) {
            if (!isset($reach['missed'][(int) $admin->id]) && sender::channels($admin, 'ncritsecurity') === ['popup']) {
                $webonly[(int) $admin->id] = 'webonly';
            }
        }
        $detail = self::ofcount($reach);
        if ($webonly) {
            $detail .= ' ' . (count($webonly) === 1 ? get_string('notify:cov:webonlyone', self::C)
                : get_string('notify:cov:webonly', self::C, count($webonly)));
        }
        $rows[] = $this->row('admins', $reach, get_string('notify:cov:admins', self::C), $detail, $reach['missed'] + $webonly);

        // Learners on required training.
        $reach = self::reach(self::required_learners(), 'nduesoon');
        if ($reach['total']) {
            $detail = self::ofcount($reach);
            if ($reach['missed']) {
                $detail .= ' ' . get_string('notify:cov:missed', self::C, count($reach['missed']));
            }
            $rows[] = $this->row('learners', $reach, get_string('notify:cov:learners', self::C), $detail, $reach['missed']);
        } else {
            // No required training yet: reminders have nobody to go to.
            $rows[] = ['percent' => '', 'title' => get_string('notify:cov:learners', self::C),
                'detail' => get_string('notify:cov:norequired', self::C), 'action' => get_string('notify:cov:setrequired', self::C),
                'actionurl' => (new \moodle_url('/local/chronifycompliance/required.php'))->out(false), 'people' => [],
                'haspeople' => false];
        }

        // Managers by category.
        [$categories, $system] = self::categories();
        $covered = $system ? count($categories) : count(array_filter($categories, fn($c) => $c['managers']));
        $none = array_values(array_filter($categories, fn($c) => !$c['managers']));
        if ($system) {
            $detail = get_string(
                count($system) === 1 ? 'notify:cov:sitewideone' : 'notify:cov:sitewide',
                self::C,
                \local_chronifycompliance\report\base_report::number(count($system))
            );
        } else {
            $detail = get_string(
                count($categories) === 1 ? 'notify:cov:catcountone' : 'notify:cov:catcount',
                self::C,
                (object) ['covered' => $covered, 'total' => count($categories)]
            );
        }
        if ($none && !$system) {
            $names = implode(', ', array_column(array_slice($none, 0, 3), 'name'));
            $detail .= ' ' . get_string('notify:cov:catnone', self::C, $names);
        }
        $managerrole = array_key_first(get_archetype_roles('manager'));
        $rows[] = [
            'percent' => $categories ? round(100 * $covered / count($categories)) . '%' : '',
            'title' => get_string('notify:cov:managers', self::C),
            'detail' => $detail,
            'action' => $none && !$system && $managerrole ? get_string('notify:cov:assign', self::C) : null,
            'actionurl' => $none && $managerrole ? (new \moodle_url('/admin/roles/assign.php', ['roleid' => $managerrole,
                'contextid' => \context_coursecat::instance($none[0]['id'])->id]))->out(false) : null,
            'primary' => true,
        ];

        // Teachers.
        $reach = self::reach(self::teachers(), 'ngradingbacklog');
        $detail = self::ofcount($reach);
        $rows[] = $this->row('teachers', $reach, get_string('notify:cov:teachers', self::C), $detail, $reach['missed']);

        // Compliance contact.
        $contacts = compliance_base::contacts();
        $chosen = trim((string) get_config(self::C, compliance_base::SETTING)) !== '';
        $names = self::names(array_map('fullname', $contacts ? $DB->get_records_list('user', 'id', $contacts) : []));
        $rows[] = [
            'percent' => '',
            'title' => get_string('notify:cov:compliance', self::C),
            'detail' => $names . '. ' . get_string($chosen ? 'notify:cov:chosen' : 'notify:cov:fallback', self::C),
            'action' => get_string('notify:cov:change', self::C),
            'actionurl' => notifications_view::url(['tab' => 'coverage', 'contacts' => 1])->out(false),
            'form' => $this->contacts ? $this->contact_form($contacts) : null,
        ];

        $catrows = [];
        foreach ($categories as $c) {
            $catrows[] = ['name' => $c['name'], 'managers' => $c['managers'] ? self::names($c['managers'])
                : ($system ? get_string('notify:cov:sitelevel', self::C) : ''), 'nobody' => !$c['managers'] && !$system,
                'learners' => \local_chronifycompliance\report\base_report::number($c['learners'])];
        }
        return [
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . get_string('notify:tab:coverage', self::C),
            'heading' => get_string('notify:cov:heading', self::C),
            'tabs' => notifications_view::tabs('coverage'),
            'rows' => $rows,
            'categories' => $catrows,
            'hascategories' => (bool) $catrows,
            'note' => get_string($system ? 'notify:cov:notesystem' : 'notify:cov:note', self::C, (object) [
                'count' => \local_chronifycompliance\report\base_report::number(count($system)), 'names' => self::names($system)]),
            'actionurl' => notifications_view::url(['tab' => 'coverage'])->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * A few names, then how many more: Ana Lopez, Tom Becker, Raj Patel and 412 more.
     *
     * @param string[] $names
     * @param int $shown
     * @return string
     */
    public static function names(array $names, int $shown = 3): string {
        $names = array_values($names);
        if (count($names) <= $shown) {
            return implode(', ', $names);
        }
        return get_string('notify:cov:andmore', self::C, (object) ['names' => implode(', ', array_slice($names, 0, $shown)),
            'more' => \local_chronifycompliance\report\base_report::number(count($names) - $shown)]);
    }

    /**
     * N of M, with thousands separators.
     *
     * @param array $reach
     * @return string
     */
    private static function ofcount(array $reach): string {
        return get_string('notify:cov:ofcount', self::C, (object) [
            'reached' => \local_chronifycompliance\report\base_report::number($reach['reached']),
            'total' => \local_chronifycompliance\report\base_report::number($reach['total'])]);
    }

    /**
     * A row with See who.
     *
     * @param string $key
     * @param array $reach
     * @param string $title
     * @param string $detail
     * @param array $listed User id => reason, shown under See who.
     * @return array
     */
    private function row(string $key, array $reach, string $title, string $detail, array $listed): array {
        global $DB;
        $people = [];
        if ($this->who === $key && $listed) {
            $users = $DB->get_records_list('user', 'id', array_slice(array_keys($listed), 0, self::SHOWN));
            foreach ($users as $user) {
                $reason = get_string('notify:cov:why:' . $listed[(int) $user->id], self::C);
                $people[] = ['name' => fullname($user), 'reason' => $reason,
                    'url' => (new \moodle_url('/message/notificationpreferences.php', ['userid' => $user->id]))->out(false)];
            }
        }
        return [
            'percent' => $reach['total'] ? floor(100 * $reach['reached'] / $reach['total']) . '%' : '',
            'title' => $title,
            'detail' => $detail,
            'action' => $listed ? get_string('notify:cov:seewho', self::C) : null,
            'actionurl' => notifications_view::url(['tab' => 'coverage', 'who' => $key])->out(false),
            'people' => $people,
            'haspeople' => (bool) $people,
        ];
    }

    /**
     * The form to choose the compliance contact.
     *
     * @param int[] $current
     * @return array
     */
    private function contact_form(array $current): array {
        global $DB;
        $candidates = array_map('intval', array_keys(get_admins()));
        if (class_exists('\\tool_dataprivacy\\api')) {
            $candidates = array_merge($candidates, array_map('intval', array_keys(\tool_dataprivacy\api::get_site_dpos())));
        }
        $candidates = array_merge($candidates, array_keys(array_filter(
            manager_base::managers(),
            fn($paths) => in_array('/' . SYSCONTEXTID, $paths, true)
        )), $current);
        $options = [];
        foreach ($DB->get_records_list('user', 'id', array_unique($candidates), 'lastname, firstname') as $user) {
            $options[] = ['value' => $user->id, 'label' => fullname($user) . ' (' . $user->email . ')',
                'selected' => in_array((int) $user->id, $current, true)];
        }
        return ['options' => $options];
    }

    /**
     * Save the compliance contact: chosen people and one more by email.
     *
     * @param int[] $userids
     * @param string $email
     * @return bool Whether the email matched an account (or none was given).
     */
    public static function save_contacts(array $userids, string $email): bool {
        global $DB;
        $found = true;
        if (trim($email) !== '') {
            $user = $DB->get_record_select(
                'user',
                'deleted = 0 AND ' . $DB->sql_equal('email', ':email', false),
                ['email' => trim($email)],
                'id',
                IGNORE_MULTIPLE
            );
            $found = (bool) $user;
            if ($user) {
                $userids[] = (int) $user->id;
            }
        }
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        set_config(compliance_base::SETTING, implode(',', $userids), self::C);
        return $found;
    }
}
