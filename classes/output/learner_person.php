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

use local_chronifycompliance\learner\person;
use local_chronifycompliance\local\timetrack;
use local_chronifycompliance\report\base_report;
use moodle_url;
use renderer_base;

/**
 * The learner report page: the person's header, the tabs, the learner search and the open tab.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_person implements \core\output\named_templatable, \renderable {
    /** @var string Tab: summary. */
    public const TAB_SUMMARY = 'summary';
    /** @var string Tab: required training. */
    public const TAB_TRAINING = 'training';
    /** @var string Tab: time. */
    public const TAB_TIME = 'time';
    /** @var string Tab: assessment. */
    public const TAB_ASSESSMENT = 'assessment';
    /** @var string Tab: engagement. */
    public const TAB_ENGAGEMENT = 'engagement';
    /** @var string Tab: timeline. */
    public const TAB_TIMELINE = 'timeline';
    /** @var string[] Tabs in order. */
    public const TABS = [self::TAB_SUMMARY, self::TAB_TRAINING, self::TAB_TIME, self::TAB_ASSESSMENT, self::TAB_ENGAGEMENT,
        self::TAB_TIMELINE];
    /** @var int Most people listed by the learner search. */
    public const MAX_MATCHES = 20;

    /** @var person|null The person, when one is chosen. */
    private ?person $person = null;
    /** @var string Open tab. */
    private string $tab;

    /**
     * Constructor.
     *
     * @param int $userid 0 to choose a person.
     * @param string $tab
     * @param string $search Learner search text.
     * @param bool $export Show the export choices instead of the tab.
     */
    public function __construct(
        int $userid,
        string $tab,
        /** @var string Learner search text. */
        private string $search = '',
        /** @var bool Show the export choices instead of the tab. */
        private bool $export = false
    ) {
        if ($userid) {
            $this->person = new person($userid);
        }
        $tabs = self::visible_tabs();
        $this->tab = in_array($tab, $tabs, true) ? $tab : self::TAB_SUMMARY;
    }

    /**
     * The open tab.
     *
     * @return string
     */
    public function get_tab(): string {
        return $this->tab;
    }

    /**
     * Tabs shown: Time only while time tracking is on.
     *
     * @return string[]
     */
    public static function visible_tabs(): array {
        return array_values(array_filter(self::TABS, fn($t) => $t !== self::TAB_TIME || timetrack::enabled()));
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/learner_person';
    }

    /**
     * URL of the report for a person.
     *
     * @param int $userid
     * @param string $tab
     * @return moodle_url
     */
    public static function url(int $userid, string $tab = self::TAB_SUMMARY): moodle_url {
        return new moodle_url('/local/chronifycompliance/person.php', ['id' => $userid] + ($tab === self::TAB_SUMMARY ? []
            : ['tab' => $tab]));
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $component = 'local_chronifycompliance';
        $data = [
            'searchaction' => (new moodle_url('/local/chronifycompliance/person.php'))->out(false),
            'search' => $this->search,
            'matches' => $this->search !== '' ? self::matches($this->search) : [],
            'searched' => $this->search !== '',
            'catalogurl' => (new moodle_url('/local/chronifycompliance/reports.php'))->out(false),
            'person' => null,
        ];
        $data['hasmatches'] = (bool) $data['matches'];
        if (!$this->person) {
            return $data;
        }
        $user = $this->person->user;
        $userid = (int) $user->id;
        $profile = $this->person->profile();
        $numbers = $this->person->numbers();
        $tabs = [];
        foreach (self::visible_tabs() as $t) {
            $count = $t === self::TAB_TRAINING && $numbers->overdue ? $numbers->overdue : null;
            $tabs[] = ['label' => get_string('learnerreport:tab:' . $t, $component), 'url' => self::url($userid, $t)->out(false),
                'active' => $t === $this->tab, 'count' => $count];
        }
        $person = [
            'id' => $userid,
            'name' => fullname($user),
            'headline' => $this->person->headline(),
            'email' => $user->email,
            'suspended' => $profile->suspended,
            'lastaccess' => $profile->lastaccess ? get_string(
                'learnerreport:lastaccess',
                $component,
                self::when($profile->lastaccess)
            ) : get_string('learnerreport:neveraccessed', $component),
            'created' => get_string(
                'learnerreport:created',
                $component,
                userdate($profile->timecreated, get_string('strftimedate', 'langconfig'))
            ),
            'fields' => $profile->fields,
            'dataage' => $output->render(new data_age('progress', null, false)),
            'tabs' => $tabs,
            'summarytext' => $this->summary_text(),
            'exporturl' => (new moodle_url('/local/chronifycompliance/person.php', ['id' => $userid, 'tab' => $this->tab,
                'export' => 1]))->out(false),
        ];
        if ($this->export) {
            $person['export'] = $this->export_choices($output);
        } else {
            $person[$this->tab] = (new learner_tabs($this->person, $output))->export($this->tab);
        }
        $data['person'] = $person;
        return $data;
    }

    /**
     * The export choices and a preview of the PDF's first page.
     *
     * @param renderer_base $output
     * @return array
     */
    private function export_choices(renderer_base $output): array {
        $component = 'local_chronifycompliance';
        $formats = [];
        foreach (\local_chronifycompliance\learner\report_export::FORMATS as $i => $format) {
            $formats[] = ['value' => $format, 'checked' => $i === 0,
                'label' => get_string('learnerreport:export:' . $format, $component),
                'desc' => get_string('learnerreport:export:' . $format . 'desc', $component)];
        }
        $tabs = [];
        foreach (self::visible_tabs() as $t) {
            $default = \local_chronifycompliance\learner\report_export::DEFAULT_TABS;
            $tabs[] = ['value' => $t, 'checked' => in_array($t, $default, true),
                'label' => get_string(
                    $t === self::TAB_TIMELINE ? 'learnerreport:export:timeline90' : 'learnerreport:tab:' . $t,
                    $component
                )];
        }
        $exporter = new \local_chronifycompliance\learner\report_export($this->person, $output);
        $chosen = array_values(array_intersect(
            self::visible_tabs(),
            \local_chronifycompliance\learner\report_export::DEFAULT_TABS
        ));
        return [
            'actionurl' => (new moodle_url('/local/chronifycompliance/person.php'))->out(false),
            'sesskey' => sesskey(),
            'userid' => (int) $this->person->user->id,
            'heading' => get_string('learnerreport:export:heading', $component, fullname($this->person->user)),
            'formats' => $formats,
            'tabs' => $tabs,
            'cancelurl' => self::url((int) $this->person->user->id, $this->tab)->out(false),
            'preview' => $exporter->html($chosen, true),
            'footer' => get_string('learnerreport:pdf:footer', $component),
        ];
    }

    /**
     * A time as "today, 9:12 AM", "yesterday, 4:05 PM" or a date.
     *
     * @param int $time
     * @return string
     */
    public static function when(int $time): string {
        $clock = userdate($time, get_string('strftimetime', 'langconfig'));
        $today = usergetmidnight(time());
        if ($time >= $today) {
            return get_string('learnerreport:todayat', 'local_chronifycompliance', $clock);
        }
        if ($time >= $today - DAYSECS) {
            return get_string('learnerreport:yesterdayat', 'local_chronifycompliance', $clock);
        }
        return \local_chronifycompliance\report\designed_report::short_date($time);
    }

    /**
     * People whose name or email matches, for the learner search, with where each person stands: overdue required
     * training, teaching, or up to date.
     *
     * @param string $search
     * @param int $limit
     * @return array[] name, email, url, status (status, label)
     */
    public static function matches(string $search, int $limit = self::MAX_MATCHES): array {
        global $DB;
        $like = '%' . $DB->sql_like_escape($search) . '%';
        $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
        [$scopesql, $scopeparams] = \local_chronifycompliance\local\scope::for_user()->person_sql('u.id');
        $users = $DB->get_records_sql(
            "SELECT u.id, u.email, " . implode(', ', array_map(fn($f) => 'u.' . $f, \core_user\fields::get_name_fields())) . "
               FROM {user} u
              WHERE u.deleted = 0 AND u.id <> :guest
                    AND (" . $DB->sql_like($fullname, ':name', false) . " OR " . $DB->sql_like('u.email', ':email', false)
                    . " OR u.idnumber = :idnumber) AND {$scopesql}
           ORDER BY u.lastname, u.firstname",
            ['guest' => guest_user()->id, 'name' => $like, 'email' => $like, 'idnumber' => $search] + $scopeparams,
            0,
            $limit
        );
        if (!$users) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($users), SQL_PARAMS_NAMED);
        $now = time();
        $overdue = $DB->get_records_sql_menu(
            "SELECT userid, COUNT(1) FROM {" . \local_chronifycompliance\data\datasets\overdue::TABLE . "}
              WHERE pass = :pass AND userid {$insql} AND kind = :kind AND timecompleted = 0 AND due > 0 AND due < :now
           GROUP BY userid",
            $params + ['pass' => \local_chronifycompliance\data\dataset::get_complete_pass('overdue'),
                'kind' => \local_chronifycompliance\data\datasets\overdue::KIND_REQUIRED, 'now' => $now]
        );
        $teachers = $DB->get_records_sql_menu(
            "SELECT teacherid, COUNT(1) FROM {" . \local_chronifycompliance\data\datasets\grading::TABLE_TEACHER . "}
              WHERE pass = :pass AND teacherid {$insql} GROUP BY teacherid",
            $params + ['pass' => \local_chronifycompliance\data\dataset::get_complete_pass('grading')]
        );
        $out = [];
        foreach ($users as $u) {
            $status = isset($overdue[$u->id]) ? 'overdue' : (isset($teachers[$u->id]) ? 'teacher' : 'uptodate');
            $out[] = ['name' => fullname($u), 'email' => $u->email, 'url' => self::url((int) $u->id)->out(false),
                'status' => $status, 'label' => get_string($status === 'teacher' ? 'learnerreport:role:teacher'
                    : 'learnerreport:status:' . $status, 'local_chronifycompliance')];
        }
        return $out;
    }

    /**
     * Plain text to paste in a message to a manager.
     *
     * @return string
     */
    private function summary_text(): string {
        $component = 'local_chronifycompliance';
        $lines = [$this->person->headline(), $this->person->standing(), ''];
        foreach ($this->person->learning() as $c) {
            $lines[] = get_string('learnerreport:summaryline', $component, (object) ['course' => $c->fullname,
                'status' => get_string('learnerreport:status:' . $c->status, $component), 'progress' => $c->progress]);
        }
        foreach ($this->person->teaching() as $c) {
            $lines[] = get_string('learnerreport:summaryteach', $component, (object) ['course' => $c->fullname,
                'waiting' => $c->waiting]);
        }
        return trim(implode("\n", $lines));
    }
}
