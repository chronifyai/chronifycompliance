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

use local_chronifycompliance\local\scope;
use local_chronifycompliance\plan\tasks;
use renderer_base;

/**
 * My plan, from the AIPlan board: the person's tasks in tabs (Open, Done, My team), each with where it applies, where it
 * came from, its owner, due date and status.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plan_view implements \core\output\named_templatable, \renderable {
    /** @var string[] Tabs. */
    public const TABS = ['open', 'done', 'team'];
    /** @var int Most courses offered when adding a task by hand. */
    public const MAX_COURSES = 300;
    /** @var int Most people offered as owner. */
    public const MAX_OWNERS = 200;
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param int $userid
     * @param string $tab
     * @param scope $scope
     * @param int|null $now
     */
    public function __construct(
        /** @var int The person. */
        private int $userid,
        /** @var string Tab shown. */
        private string $tab,
        /** @var scope What they see. */
        private scope $scope,
        /** @var int|null Now. */
        private ?int $now = null
    ) {
        $this->now ??= time();
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/plan_view';
    }

    /**
     * Address of a tab.
     *
     * @param string $tab
     * @return \moodle_url
     */
    public static function url(string $tab = 'open'): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/plan.php', $tab === 'open' ? [] : ['tab' => $tab]);
    }

    /**
     * The form of Add to my plan, for a button anywhere: context of the template plan_add.
     *
     * @param string $from message or finding
     * @param int $id
     * @param string $label Button words.
     * @param string $classes Button classes.
     * @return array
     */
    public static function add_button(string $from, int $id, string $label, string $classes): array {
        global $PAGE;
        return ['action' => self::url()->out(false), 'sesskey' => sesskey(), 'from' => $from, 'id' => $id,
            'label' => $label, 'classes' => $classes, 'back' => $PAGE->has_set_url() ? $PAGE->url->out_as_local_url(false) : ''];
    }

    /**
     * Template data.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $counts = tasks::counts($this->userid, $this->scope, $this->now);
        $tabs = [];
        foreach (self::TABS as $tab) {
            $tabs[] = ['label' => get_string('plan:tab:' . $tab, self::C, $counts[$tab]),
                'url' => self::url($tab)->out(false), 'active' => $tab === $this->tab];
        }
        $rows = array_map(fn($t) => $this->row($t), tasks::list($this->tab, $this->userid, $this->scope, $this->now));
        return [
            'heading' => $counts['week'] ? get_string(
                $counts['week'] === 1 ? 'plan:heading:one' : 'plan:heading',
                self::C,
                $counts['week']
            ) : get_string('plan:heading:none', self::C),
            'tabs' => $tabs,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'empty' => get_string('plan:empty:' . $this->tab, self::C),
            'add' => ['action' => self::url($this->tab)->out(false), 'sesskey' => sesskey(),
                'courses' => $this->courses(), 'owners' => array_values(self::owners($this->userid, $this->scope)),
                'due' => date('Y-m-d', $this->now + tasks::DUE_DAYS * DAYSECS)],
        ];
    }

    /**
     * One task as a row.
     *
     * @param \stdClass $t
     * @return array
     */
    private function row(\stdClass $t): array {
        global $DB;
        $where = '';
        if ((int) $t->courseid === (int) SITEID) {
            $where = get_string('plan:site', self::C);
        } else if ((int) $t->courseid) {
            $name = $DB->get_field('course', 'fullname', ['id' => $t->courseid]);
            $where = $name !== false ? format_string($name) : '';
        } else if ((int) $t->courses > 1) {
            $where = get_string('plan:courses', self::C, (int) $t->courses);
        } else if ((int) $t->personid) {
            $person = \core_user::get_user((int) $t->personid);
            $where = $person ? fullname($person) : '';
        }
        $owner = (int) $t->userid === $this->userid ? get_string('plan:you', self::C)
            : (($u = \core_user::get_user((int) $t->userid)) ? fullname($u) : '');
        $closed = in_array($t->status, [tasks::DONE, tasks::DROPPED], true);
        $statuses = [];
        if (tasks::can_edit($t, $this->userid, $this->scope)) {
            foreach (tasks::STATUSES as $status) {
                if ($status !== $t->status) {
                    $statuses[] = ['value' => $status, 'label' => get_string('plan:status:' . $status, self::C)];
                }
            }
        }
        return [
            'id' => (int) $t->id,
            'title' => format_string($t->title),
            'url' => $this->link($t),
            'where' => $where,
            'from' => $this->from($t),
            'owner' => $owner,
            'due' => $t->duedate ? trim(userdate((int) $t->duedate, get_string('plan:dateformat', self::C))) : '',
            'late' => !$closed && $t->duedate && (int) $t->duedate < $this->now,
            'status' => $t->status,
            'statuslabel' => get_string('plan:status:' . $t->status, self::C),
            'closednote' => $t->status === tasks::DONE && $t->closedhow && $t->closedhow !== tasks::BY_PERSON
                ? get_string('plan:closedhow:' . $t->closedhow, self::C) : '',
            'statuses' => $statuses,
            'canedit' => (bool) $statuses,
            'back' => self::url($this->tab)->out_as_local_url(false),
            'sesskey' => sesskey(),
            'action' => self::url($this->tab)->out(false),
        ];
    }

    /**
     * Where a task came from, in words.
     *
     * @param \stdClass $t
     * @return string
     */
    private function from(\stdClass $t): string {
        $day = trim(userdate((int) $t->timecreated, get_string('plan:dateformat', self::C)));
        switch ($t->source) {
            case tasks::FROM_ANSWER:
                return get_string('plan:from:answer', self::C, $day);
            case tasks::FROM_PLAN:
                return get_string('plan:from:plan', self::C, $day);
            case tasks::FROM_FINDING:
                $name = (string) $t->sourcename;
                return get_string('plan:from:finding', self::C, \core_text::strtolower(\core_text::substr($name, 0, 1))
                    . \core_text::substr($name, 1));
        }
        if ((int) $t->createdby === $this->userid) {
            return get_string('plan:from:you', self::C);
        }
        $by = \core_user::get_user((int) $t->createdby);
        return $by ? get_string('plan:from:person', self::C, fullname($by)) : '';
    }

    /**
     * Where a task's title leads: the chat it came from (for its owner), the problem, or the course.
     *
     * @param \stdClass $t
     * @return string|null
     */
    private function link(\stdClass $t): ?string {
        global $DB;
        if (in_array($t->source, [tasks::FROM_ANSWER, tasks::FROM_PLAN], true)) {
            $m = $DB->get_record(
                \local_chronifycompliance\ai\chat::MSG,
                ['id' => $t->sourceid, 'userid' => $this->userid],
                'id, convid'
            );
            return $m ? chat_view::url((int) $m->convid, (int) $m->id)->out(false) : null;
        }
        if ((int) $t->courseid === (int) SITEID) {
            return (new \moodle_url('/local/chronifycompliance/security.php', ['tab' => 'checks']))->out(false);
        }
        if ((int) $t->courseid && $this->scope->allows_course((int) $t->courseid)) {
            $params = ['id' => $t->courseid] + ($t->source === tasks::FROM_FINDING ? ['tab' => 'problems'] : []);
            return (new \moodle_url('/local/chronifycompliance/course.php', $params))->out(false);
        }
        return null;
    }

    /**
     * People a task can be given to besides oneself: for someone who sees the whole site, site administrators and
     * managers; otherwise the teachers of their courses. At most MAX_OWNERS, by name.
     *
     * @param int $userid
     * @param scope $scope
     * @return array User id => id, name
     */
    public static function owners(int $userid, scope $scope): array {
        global $DB;
        if ($scope->site) {
            $ids = array_map('intval', array_keys(get_admins()));
            $sql = "SELECT DISTINCT ra.userid FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                     WHERE r.archetype = :manager";
            $ids = array_merge($ids, array_map('intval', $DB->get_fieldset_sql($sql, ['manager' => 'manager'])));
        } else {
            $courses = array_slice(array_values($scope->course_ids() ?? []), 0, self::MAX_COURSES);
            $ids = [];
            if ($courses) {
                [$insql, $params] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED);
                $sql = "SELECT DISTINCT ra.userid FROM {role_assignments} ra
                          JOIN {role} r ON r.id = ra.roleid
                          JOIN {context} ctx ON ctx.id = ra.contextid AND ctx.contextlevel = :level
                         WHERE r.archetype IN ('editingteacher', 'teacher') AND ctx.instanceid {$insql}";
                $ids = array_map('intval', $DB->get_fieldset_sql($sql, $params + ['level' => CONTEXT_COURSE]));
            }
        }
        $ids = array_values(array_diff(array_unique($ids), [$userid]));
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $users = $DB->get_records_select(
            'user',
            "id {$insql} AND deleted = 0 AND suspended = 0",
            $params,
            'lastname, firstname',
            '*',
            0,
            self::MAX_OWNERS
        );
        $out = [];
        foreach ($users as $u) {
            $out[(int) $u->id] = ['id' => (int) $u->id, 'name' => fullname($u)];
        }
        return $out;
    }

    /**
     * Courses offered when adding a task by hand: those the person sees, by name, at most MAX_COURSES.
     *
     * @return array[] id, name
     */
    private function courses(): array {
        global $DB;
        $ids = $this->scope->course_ids();
        if ($ids === null) {
            $records = $DB->get_records_select(
                'course',
                'id <> :siteid',
                ['siteid' => SITEID],
                'fullname',
                'id, fullname',
                0,
                self::MAX_COURSES
            );
        } else if ($ids) {
            [$insql, $params] = $DB->get_in_or_equal(array_slice(array_values($ids), 0, self::MAX_COURSES));
            $records = $DB->get_records_select('course', "id {$insql}", $params, 'fullname', 'id, fullname');
        } else {
            $records = [];
        }
        return array_values(array_map(fn($c) => ['id' => (int) $c->id, 'name' => format_string($c->fullname)], $records));
    }
}
