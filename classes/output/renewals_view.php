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
use local_chronifycompliance\data\datasets\people;
use local_chronifycompliance\fix\completion_reset;
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\recert\due;
use local_chronifycompliance\recert\history;
use local_chronifycompliance\report\profile_fields;
use moodle_url;

/**
 * Renewal periods: how long a completion stays valid, and whether the course opens again when a renewal is due.
 * Built from the RenewalReset and RecertConfirm design boards. Reads the plugin's tables only.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renewals_view implements \core\output\named_templatable, \renderable {
    /**
     * Template name.
     *
     * @param \renderer_base $renderer
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_chronifycompliance/renewals';
    }

    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var int Most courses listed. */
    public const MAX_COURSES = 200;
    /** @var int People listed in the confirm dialog. */
    public const CONFIRM_ROWS = 6;

    /**
     * Constructor.
     *
     * @param string $search
     * @param array $confirm Courses waiting to have Reset when due turned on: course id => mode, the first is asked.
     * @param int|null $now
     */
    public function __construct(
        /** @var string Course search. */
        private string $search = '',
        /** @var array Courses waiting to be confirmed. */
        private array $confirm = [],
        /** @var int|null Now. */
        private ?int $now = null
    ) {
        $this->now = $now ?? time();
    }

    /**
     * Address of the page.
     *
     * @param array $params
     * @return moodle_url
     */
    public static function url(array $params = []): moodle_url {
        return new moodle_url('/local/chronifycompliance/renewals.php', array_filter($params, fn($v) => $v !== '' && $v !== null));
    }

    /**
     * Courses waiting for confirmation as a parameter: 12:before,15:day.
     *
     * @param array $confirm course id => mode
     * @return string
     */
    public static function confirm_param(array $confirm): string {
        $parts = [];
        foreach ($confirm as $courseid => $mode) {
            $parts[] = (int) $courseid . ':' . ($mode === renewals::ONDAY ? renewals::ONDAY : renewals::BEFORE);
        }
        return implode(',', $parts);
    }

    /**
     * Read the parameter back.
     *
     * @param string $value
     * @return array course id => mode
     */
    public static function parse_confirm(string $value): array {
        $out = [];
        foreach (explode(',', $value) as $part) {
            [$courseid, $mode] = array_pad(explode(':', $part, 2), 2, '');
            if ((int) $courseid > 0) {
                $out[(int) $courseid] = $mode === renewals::ONDAY ? renewals::ONDAY : renewals::BEFORE;
            }
        }
        return $out;
    }

    /**
     * Courses listed: those matching the search, and without a search every course with a period first.
     *
     * @return \stdClass[]
     */
    public function courses(): array {
        global $DB;
        $periods = renewals::get();
        $where = 'id <> :site AND enablecompletion = 1';
        $params = ['site' => SITEID];
        if ($this->search !== '') {
            $where .= ' AND (' . $DB->sql_like('fullname', ':s1', false) . ' OR ' . $DB->sql_like('shortname', ':s2', false) . ')';
            $params += ['s1' => '%' . $DB->sql_like_escape($this->search) . '%',
                's2' => '%' . $DB->sql_like_escape($this->search) . '%'];
        }
        $courses = $DB->get_records_select('course', $where, $params, 'fullname', 'id, fullname, shortname', 0, self::MAX_COURSES);
        if ($periods && $this->search === '') {
            $courses += $DB->get_records_list('course', 'id', array_keys($periods), 'fullname', 'id, fullname, shortname');
        }
        uasort($courses, fn($a, $b) => [!isset($periods[$a->id]), $a->fullname] <=> [!isset($periods[$b->id]), $b->fullname]);
        return array_values($courses);
    }

    /**
     * Learners of each course, from Course progress.
     *
     * @param int[] $courseids
     * @return array course id => people
     */
    private static function people(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT courseid, COUNT(1) FROM {local_chronifycompliance_progress}
              WHERE pass = :pass AND courseid {$insql}
           GROUP BY courseid",
            $params + ['pass' => dataset::get_complete_pass('progress')]
        ));
    }

    /**
     * The profile field the Certifications and renewals report shows.
     *
     * @return string
     */
    private static function field(): string {
        return (string) get_config(self::C, 'certfield') ?: \local_chronifycompliance\report\reports\certifications::DEFAULT_FIELD;
    }

    /**
     * Template context.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $periods = renewals::get();
        $resets = renewals::resets();
        $courses = $this->courses();
        $ids = array_map(fn($c) => (int) $c->id, $courses);
        $people = self::people($ids);
        // A course without Reset when due counts those whose renewal lapses within 30 days.
        $modes = [];
        foreach ($ids as $id) {
            $modes[$id] = $resets[$id] ?? renewals::ONDAY;
        }
        $due = due::counts(array_values(array_filter($ids, fn($id) => isset($periods[$id]))), $modes, $this->now);
        $last = history::last_resets();
        $wave = \local_chronifycompliance\recert\wave::get($this->now);
        $rows = [];
        foreach ($courses as $course) {
            $id = (int) $course->id;
            $on = isset($resets[$id]) && isset($periods[$id]);
            $mode = $resets[$id] ?? renewals::BEFORE;
            $name = format_string($course->fullname, true, ['context' => \context_course::instance($id)]);
            $rows[] = [
                'id' => $id,
                'name' => $name,
                'url' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $id, 'tab' => 'training']))->out(false),
                'meta' => \core_text::strtoupper(format_string($course->shortname)) . ' · '
                    . get_string('renewals:people', self::C, $people[$id] ?? 0),
                'months' => $periods[$id] ?? '',
                'on' => $on,
                'modes' => [
                    ['value' => renewals::BEFORE, 'label' => get_string('renewals:when:before', self::C, renewals::LEAD_DAYS),
                        'selected' => $mode === renewals::BEFORE],
                    ['value' => renewals::ONDAY, 'label' => get_string('renewals:when:day', self::C),
                        'selected' => $mode === renewals::ONDAY],
                ],
                'hasperiod' => isset($periods[$id]),
                'due' => isset($periods[$id]) ? ($on ? (string) ($due[$id] ?? 0)
                    : get_string('renewals:due', self::C, $due[$id] ?? 0)) : '',
                'wave' => isset($periods[$id]) ? \local_chronifycompliance\recert\wave::mini($wave, $id) : null,
                'last' => isset($last[$id]) ? get_string('renewals:last', self::C, [
                    'date' => userdate($last[$id]['time'], get_string('strftimedate', 'langconfig')),
                    'people' => $last[$id]['people']]) : null,
                'historyurl' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $id, 'tab' => 'fixed']))
                    ->out(false),
            ];
        }
        $renew = count($periods);
        $onfor = count(array_intersect_key($resets, $periods));
        $current = self::field();
        $fields = [];
        foreach (profile_fields::get_fields() as $key => $field) {
            $fields[] = ['key' => $key, 'label' => $field['label'], 'selected' => $key === $current];
        }
        $notification = new \local_chronifycompliance\notify\notifications\certlapse();
        $notifyon = \local_chronifycompliance\notify\registry::rule($notification)->enabled;
        return [
            'heading' => $renew ? get_string('renewals:heading', self::C, ['courses' => $renew, 'on' => $onfor])
                : get_string('renewals:heading:none', self::C),
            'actionurl' => self::url(['search' => $this->search])->out(false),
            'searchurl' => self::url()->out(false),
            'search' => $this->search,
            'sesskey' => sesskey(),
            'fields' => $fields,
            'max' => renewals::MAX_MONTHS,
            'reporturl' => (new moodle_url('/local/chronifycompliance/reports.php', ['report' => 'certifications']))->out(false),
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'tablenote' => get_string('renewals:tablenote', self::C),
            'notifytext' => get_string($notifyon ? 'renewals:told:on' : 'renewals:told:off', self::C),
            'notifyurl' => notifications_view::url(['tab' => 'list'])->out(false),
            'cancelurl' => self::url(['search' => $this->search])->out(false),
            'confirm' => $this->confirm ? $this->export_confirm() : null,
        ];
    }

    /**
     * The confirm dialog for the first course waiting: who would be reset in the next 30 days.
     *
     * @return array|null
     */
    public function export_confirm(): ?array {
        global $DB;
        $mode = reset($this->confirm);
        $courseid = (int) key($this->confirm);
        $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname');
        if (!$course) {
            return null;
        }
        $rest = $this->confirm;
        unset($rest[$courseid]);
        $list = due::preview($courseid, $mode, $this->now);
        $tonight = count(array_filter($list, fn($r) => $r->tonight));
        $shown = array_slice($list, 0, self::CONFIRM_ROWS);
        $userids = array_map(fn($r) => (int) $r->userid, $shown);
        $users = $userids ? $DB->get_records_list(
            'user',
            'id',
            $userids,
            '',
            implode(',', \core_user\fields::get_name_fields()) . ', id'
        ) : [];
        $field = self::field();
        $fieldinfo = profile_fields::get_fields()[$field] ?? null;
        $values = [];
        if ($fieldinfo && $userids) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $values = $DB->get_records_sql_menu(
                "SELECT userid, value FROM {" . people::TABLE_FIELDS . "}
                  WHERE pass = :pass AND field = :field AND userid {$insql}",
                $params + ['pass' => dataset::get_complete_pass('people'), 'field' => $field]
            );
        }
        $date = fn(int $t) => userdate($t, get_string('strftimedate', 'langconfig'));
        $rows = [];
        foreach ($shown as $row) {
            $userid = (int) $row->userid;
            $rows[] = [
                'name' => isset($users[$userid]) ? fullname($users[$userid]) : get_string('unknownuser'),
                'url' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $userid, 'tab' => 'training']))
                    ->out(false),
                'field' => $fieldinfo ? profile_fields::label_value($field, $values[$userid] ?? null) : '',
                'completed' => $date((int) $row->timecompleted),
                'lapses' => $date((int) $row->expires),
                'reset' => $row->tonight ? get_string('renewals:confirm:tonight', self::C) : $date((int) $row->reset),
                'tonight' => $row->tonight,
            ];
        }
        $more = count($list) - count($shown);
        $total = count($list);
        $activities = count(completion_reset::criteria_cmids($courseid));
        $params = ['confirm' => self::confirm_param($this->confirm), 'search' => $this->search];
        return [
            'courseid' => $courseid,
            'mode' => $mode,
            'kicker' => format_string($course->fullname) . ' · ' . get_string('renewals:col:reset', self::C),
            'heading' => $total ? get_string(
                $total === 1 ? 'renewals:confirm:heading:one' : 'renewals:confirm:heading',
                self::C,
                $total
            ) : get_string('renewals:confirm:heading:none', self::C),
            'intro' => get_string('renewals:confirm:intro:' . $mode, self::C, $tonight),
            'hasfield' => (bool) $fieldinfo,
            'fieldlabel' => $fieldinfo ? \core_text::strtoupper($fieldinfo['label']) : '',
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'more' => $more > 0 ? get_string('renewals:confirm:more', self::C, $more) : '',
            'downloadurl' => self::url($params + ['download' => 'csv'])->out(false),
            'resettext' => get_string(
                $activities === 1 ? 'renewals:confirm:reset:one' : 'renewals:confirm:reset',
                self::C,
                $activities
            ),
            'rest' => self::confirm_param($rest),
            'cancelurl' => self::url(['confirm' => self::confirm_param($rest), 'search' => $this->search])->out(false),
        ];
    }

    /**
     * The whole preview list of the first course waiting, as CSV rows.
     *
     * @return array [filename, header, rows]
     */
    public function confirm_csv(): array {
        global $DB;
        $mode = reset($this->confirm);
        $courseid = (int) key($this->confirm);
        $list = due::preview($courseid, $mode, $this->now);
        $userids = array_map(fn($r) => (int) $r->userid, $list);
        $users = [];
        foreach (array_chunk($userids, 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk, '', implode(',', \core_user\fields::get_name_fields()) . ', id');
        }
        $date = fn(int $t) => date('Y-m-d', $t);
        $rows = [];
        foreach ($list as $row) {
            $userid = (int) $row->userid;
            $rows[] = [isset($users[$userid]) ? fullname($users[$userid]) : '', $date((int) $row->timecompleted),
                $date((int) $row->expires), $date((int) $row->reset)];
        }
        return ['renewal-resets-' . $courseid, [get_string('renewals:col:person', self::C),
            get_string('renewals:col:completed', self::C), get_string('renewals:col:lapses', self::C),
            get_string('renewals:col:resetdate', self::C)], $rows];
    }
}
