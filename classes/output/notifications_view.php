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

use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;
use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;
use moodle_url;
use renderer_base;

/**
 * Notifications page: the list with on and off by receiver, and the edit panel with a preview as a real person.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifications_view implements \core\output\named_templatable, \renderable {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var string[] Tabs of the page and the step that brings each; only those with a view are shown. */
    public const TABS = ['dashboard', 'list', 'sequences', 'log', 'coverage'];
    /** @var string Capability to change notifications. */
    public const CAPABILITY = 'local/chronifycompliance:managenotifications';
    /** @var string Capability to turn on notifications that reach learners. */
    public const LEARNER_CAPABILITY = 'moodle/site:config';

    /**
     * Constructor.
     *
     * @param string $filter all, on, or an audience.
     * @param string $edit Notification open in the edit panel, '' for none.
     * @param array $options preview (user id), choose (bool), text (bool), courses (bool).
     */
    public function __construct(
        /** @var string all, on, or an audience. */
        private string $filter = 'all',
        /** @var string Notification open in the edit panel. */
        private string $edit = '',
        /** @var array Panel options. */
        private array $options = []
    ) {
    }

    /**
     * Address of the page.
     *
     * @param array $params
     * @return moodle_url
     */
    public static function url(array $params = []): moodle_url {
        $params += ['tab' => 'list'];
        return new moodle_url('/local/chronifycompliance/notifications.php', array_filter(
            $params,
            fn($v) => $v !== '' && $v !== 0 && $v !== null && $v !== 'all'
        ));
    }

    /**
     * Tabs that exist in this version.
     *
     * @param string $active
     * @return array
     */
    public static function tabs(string $active): array {
        $tabs = [];
        foreach (self::TABS as $key) {
            if ($key === 'sequences' && !\local_chronifycompliance\local\features::on('sequences')) {
                continue;
            }
            if ($key === 'list' || class_exists('\\local_chronifycompliance\\output\\notifications_' . $key)) {
                $tabs[] = ['label' => get_string('notify:tab:' . $key, self::C), 'active' => $key === $active,
                    'url' => self::url(['tab' => $key])->out(false)];
            }
        }
        return $tabs;
    }

    /**
     * Whether the current user may turn a notification on or off.
     *
     * @param notification $n
     * @return bool
     */
    public static function can_switch(notification $n): bool {
        $context = \context_system::instance();
        return has_capability(self::CAPABILITY, $context)
            && ($n->get_audience() !== notification::LEARNER || has_capability(self::LEARNER_CAPABILITY, $context));
    }

    /**
     * Messages sent by each notification in the last 30 days.
     *
     * @return int[] Notification id => count.
     */
    public static function sent_30_days(): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            'SELECT notification, SUM(sent) FROM {' . sender::TABLE_LOG . '} WHERE timecreated >= :since GROUP BY notification',
            ['since' => time() - 30 * DAYSECS]
        ));
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/notifications_view';
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $all = registry::all();
        $rules = array_map(fn($n) => registry::rule($n), $all);
        $sent = self::sent_30_days();
        $on = count(array_filter($rules, fn($r) => $r->enabled));
        $filters = [['key' => 'all', 'label' => get_string('notify:filter:all', self::C, count($all))],
            ['key' => 'on', 'label' => get_string('notify:filter:on', self::C, $on)]];
        foreach (notification::AUDIENCES as $audience) {
            $count = count(array_filter($all, fn($n) => $n->get_audience() === $audience));
            $filters[] = ['key' => $audience, 'label' => get_string('notify:audience:' . $audience, self::C) . ' ' . $count];
        }
        foreach ($filters as &$filter) {
            $filter['active'] = $filter['key'] === $this->filter;
            $filter['url'] = self::url(['f' => $filter['key']])->out(false);
        }
        unset($filter);

        $groups = [];
        foreach (notification::AUDIENCES as $audience) {
            if (!in_array($this->filter, ['all', 'on', $audience], true)) {
                continue;
            }
            $members = array_filter($all, fn($n) => $n->get_audience() === $audience);
            if (!$members) {
                continue;
            }
            $rows = [];
            foreach ($members as $id => $n) {
                if ($this->filter === 'on' && !$rules[$id]->enabled) {
                    continue;
                }
                $settings = $rules[$id]->settings;
                $rows[] = [
                    'id' => $id,
                    'on' => $rules[$id]->enabled,
                    'canswitch' => self::can_switch($n),
                    'name' => $n->get_name(),
                    'defaulton' => $n->is_default_on(),
                    'learnernote' => $audience === notification::LEARNER,
                    'who' => $n->get_who(),
                    'when' => $n->get_when($settings),
                    'limit' => $n->get_limit($settings),
                    'sent' => !empty($sent[$id]) ? \local_chronifycompliance\report\base_report::number($sent[$id]) : '',
                    'editurl' => self::url(['f' => $this->filter, 'edit' => $id])->out(false),
                ];
            }
            if (!$rows) {
                continue;
            }
            $groups[] = [
                'name' => get_string('notify:audience:' . $audience, self::C),
                'ontext' => get_string('notify:ofon', self::C, (object) ['on' => count(array_filter(
                    $members,
                    fn($n) => $rules[$n->get_id()]->enabled
                )), 'total' => count($members)]),
                'rows' => $rows,
            ];
        }
        $kicker = in_array($this->filter, notification::AUDIENCES, true)
            ? get_string('notify:audience:' . $this->filter, self::C)
            : get_string('notify:kicker:' . $this->filter, self::C);
        $edit = $this->edit !== '' ? registry::get($this->edit) : null;
        return [
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . $kicker,
            'heading' => get_string('notify:heading', self::C, (object) ['total' => count($all), 'on' => $on]),
            'tabs' => self::tabs('list'),
            'filters' => $filters,
            'groups' => $groups,
            'hasgroups' => (bool) $groups,
            'note' => get_string('notify:compliancenote', self::C),
            'actionurl' => self::url(['f' => $this->filter])->out(false),
            'sesskey' => sesskey(),
            'drawer' => $edit ? $this->export_drawer($edit, $rules[$edit->get_id()]) : null,
        ];
    }

    /**
     * The person and item the preview shows.
     *
     * @param notification $n
     * @param array $settings
     * @param int $userid Chosen person, 0 for the first one it would go to.
     * @return array [user, item, people (user ids it would go to now, at most 10)]
     */
    public static function preview_for(notification $n, array $settings, int $userid): array {
        global $DB, $USER;
        $people = [];
        $found = null;
        foreach ($n->find($settings, time()) as $item) {
            foreach ($item->userids as $id) {
                if (count($people) < 10) {
                    $people[$id] = true;
                }
                if (!$found && ($userid === 0 || $userid === (int) $id)) {
                    $found = [(int) $id, $item];
                }
            }
        }
        $user = $found ? $DB->get_record('user', ['id' => $found[0], 'deleted' => 0]) : null;
        if (!$user && $userid) {
            $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
        }
        $user = $user ?: $USER;
        $item = $found && (int) $user->id === $found[0] ? $found[1] : $n->sample($user);
        return [$user, $item, array_keys($people)];
    }

    /**
     * The edit panel.
     *
     * @param notification $n
     * @param \stdClass $rule
     * @return array
     */
    private function export_drawer(notification $n, \stdClass $rule): array {
        global $DB;
        $settings = $rule->settings;
        $schedule = $n->get_schedule();
        [$user, $item, $people] = self::preview_for($n, $settings, (int) ($this->options['preview'] ?? 0));
        $words = $n->compose($item, $user, $settings);
        $channels = sender::channels($user, $n->get_provider());
        $channel = $channels ? get_string('notify:channel:' . $channels[count($channels) > 1 && in_array('email', $channels)
            ? array_search('email', $channels) : 0], self::C) : get_string('notify:channel:none', self::C);

        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[] = ['value' => $h, 'selected' => $h === (int) $settings['hour'], 'label' => get_string(
                'notify:edit:timezone',
                self::C,
                userdate(mktime($h, 0, 0, 1, 1, 2026), get_string('strftimetime', 'langconfig'))
            )];
        }
        $days = [];
        for ($d = 1; $d <= 7; $d++) {
            $days[] = ['value' => $d, 'selected' => $d === (int) $settings['weekday'],
                'label' => get_string('notify:edit:everyday', self::C, notification::weekday($d))];
        }
        $limits = [];
        foreach ($n->get_limit_choices() as $limit) {
            $limits[] = ['value' => $limit, 'selected' => $limit === (int) $settings['limit'],
                'label' => $n->get_limit(['limit' => $limit] + $settings)];
        }
        $courses = [];
        $chosen = array_map('intval', (array) $settings['courses']);
        if ($n->uses_courses()) {
            $courses = $chosen ? $DB->get_records_list('course', 'id', $chosen, 'fullname', 'id, fullname') : [];
        }
        $peoplelist = [];
        if (!empty($this->options['choose'])) {
            foreach ($people ? $DB->get_records_list('user', 'id', $people, 'lastname, firstname') : [] as $person) {
                $peoplelist[] = ['name' => fullname($person), 'url' => self::url(['f' => $this->filter,
                    'edit' => $n->get_id(), 'preview' => $person->id])->out(false)];
            }
        }
        $owntext = trim((string) $settings['text']) !== '';
        $tokens = $n->tokens($user);
        $editing = !empty($this->options['text']) || $owntext;
        $text = $n->editor_text($settings);
        // A placeholder the text uses that this notification does not fill goes out as written: say so before saving.
        $unknown = array_diff(\local_chronifycompliance\local\richtext::tokens($text), $tokens);
        if ($editing) {
            editors_get_preferred_editor(FORMAT_HTML)->use_editor('lcc-nt-message', ['context' => \context_system::instance(),
                'maxfiles' => 0, 'noclean' => false, 'trusttext' => false, 'enable_filemanagement' => false, 'autosave' => false]);
        }
        $url = fn(array $extra) => self::url(['f' => $this->filter, 'edit' => $n->get_id(),
            'preview' => (int) ($this->options['preview'] ?? 0)] + $extra)->out(false);
        return [
            'id' => $n->get_id(),
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . get_string('notify:audience:' . $n->get_audience(), self::C),
            'title' => $n->get_name(),
            'on' => $rule->enabled,
            'canswitch' => self::can_switch($n),
            'learnernote' => $n->get_audience() === notification::LEARNER,
            'critical' => $n->is_critical(),
            'who' => $n->get_who_detail(),
            'weekly' => $schedule === notification::WEEKLY,
            'days' => $days,
            'when' => $n->get_when_detail($settings),
            'scheduled' => $schedule !== notification::NOW,
            'hours' => $hours,
            'whennow' => get_string('notify:when:now', self::C),
            'limits' => count($limits) > 1 ? $limits : [],
            'limit' => $n->get_limit($settings),
            'usescourses' => $n->uses_courses(),
            'courses' => $courses ? implode(', ', array_map(fn($c) => format_string($c->fullname), $courses))
                : $n->get_courses_all(),
            'choosecourses' => $n->uses_courses() && !empty($this->options['courses']),
            'coursesurl' => $url(['courses' => 1]),
            'courseoptions' => $n->uses_courses() && !empty($this->options['courses']) ? self::course_options($chosen) : [],
            'weekends' => !$settings['weekends'],
            'options' => array_map(fn($key, $string) => ['key' => $key, 'label' => get_string($string, self::C),
                'checked' => !empty($settings[$key])], array_keys($n->get_options()), $n->get_options()),
            'showstop' => $n->get_audience() === notification::LEARNER,
            'stop' => !empty($settings['stop']),
            'message' => $owntext ? get_string('notify:edit:owntext', self::C)
                : get_string('notify:edit:standardtext', self::C, $n->get_name()),
            'edittext' => $editing,
            'text' => $text,
            'tokens' => array_map(fn($t) => ['token' => '{' . $t . '}', 'label' => notification::token_label($t)], $tokens),
            'unknown' => $unknown ? get_string('notify:edit:unknown', self::C, implode(', ', array_map(
                fn($t) => '{' . $t . '}',
                $unknown
            ))) : '',
            'textopen' => !empty($this->options['text']),
            'texturl' => $url(['text' => 1]),
            'placeholders' => implode(', ', array_map(fn($t) => '{' . $t . '}', $tokens)),
            'previewlabel' => get_string('notify:edit:previewas', self::C, (object) ['name' => fullname($user),
                'channel' => $channel]),
            'subject' => $words['subject'],
            'bodyhtml' => $words['html'] ?? nl2br(s($words['text'])),
            'site' => format_string(get_site()->fullname),
            'chooseurl' => $url(['choose' => 1]),
            'choosing' => !empty($this->options['choose']),
            'people' => $peoplelist,
            'previewuser' => (int) $user->id,
            'how' => get_string('notify:edit:how:' . $n->get_audience(), self::C),
            'cancelurl' => self::url(['f' => $this->filter])->out(false),
        ];
    }

    /**
     * Courses to choose from, chosen ones first.
     *
     * @param int[] $chosen
     * @return array
     */
    public static function course_options(array $chosen): array {
        global $DB;
        $courses = $DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'fullname', 'id, fullname', 0, 2000);
        $out = [];
        foreach ($courses as $course) {
            $out[] = ['value' => $course->id, 'label' => format_string($course->fullname),
                'selected' => in_array((int) $course->id, $chosen, true)];
        }
        return $out;
    }
}
