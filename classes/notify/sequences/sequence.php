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

namespace local_chronifycompliance\notify\sequences;

use local_chronifycompliance\local\activehours;
use local_chronifycompliance\notify\item;
use local_chronifycompliance\notify\notification;

/**
 * A sequence of nudges: steps a set number of days apart, to the learner and at the end to the teachers, for as long
 * as the person stays in it. Each step is a level of one notification, so the sender's rules apply as they are: once per
 * step, within the daily cap, never at the weekend, nothing while Pause all is on. Who is in it is kept by membership
 * (table seqin); steps go out at the person's usual time when it is known.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class sequence extends notification {
    /** @var string Component. */
    protected const C = 'local_chronifycompliance';
    /** @var string Step to the learner. */
    public const TO_LEARNER = 'learner';
    /** @var string Step to the teachers of the course. */
    public const TO_TEACHER = 'teacher';
    /** @var int Hour a step goes out when the person's usual time is not known. */
    public const DEFAULT_HOUR = 8;
    /** @var string Site switch. */
    public const SITE_SETTING = 'sequences';

    /** @var string[] Course names kept for the run. */
    private array $coursenames = [];
    /** @var array Names of people kept for the run. */
    private array $users = [];
    /** @var array Teachers by course kept for the run. */
    private array $teacherlist = [];

    /**
     * Short key: notstarted, stuck or duesoon.
     *
     * @return string
     */
    abstract public function get_key(): string;

    /**
     * Default steps: wait (days after the anchor, negative before it) and who it is to.
     *
     * @return array[]
     */
    abstract protected function default_steps(): array;

    /**
     * Who belongs in the sequence now, in these courses.
     *
     * @param int[] $courseids
     * @param int $now
     * @return array "userid-courseid" => userid, courseid, anchor (the time steps count from), facts
     */
    abstract public function candidates(array $courseids, int $now): array;

    /**
     * Notification id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'seq' . $this->get_key();
    }

    /**
     * Learners (and teachers at the end).
     *
     * @return string
     */
    public function get_audience(): string {
        return self::LEARNER;
    }

    /**
     * Steps go out as they fall due.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::NOW;
    }

    /**
     * One message provider for every sequence.
     *
     * @return string
     */
    public function get_provider(): string {
        return 'sequence';
    }

    /**
     * Name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('seq:' . $this->get_key(), self::C);
    }

    /**
     * Who joins, in words.
     *
     * @return string
     */
    public function get_who(): string {
        return get_string('seq:' . $this->get_key() . ':who', self::C);
    }

    /**
     * Settings: the steps, the courses it is on in, at the usual time, never at the weekend.
     *
     * @return array
     */
    public function default_settings(): array {
        $steps = [];
        foreach ($this->default_steps() as $i => [$wait, $to]) {
            $steps[] = ['wait' => $wait, 'to' => $to, 'kind' => (string) ($i + 1), 'subject' => '', 'text' => ''];
        }
        return ['steps' => $steps, 'courses' => [], 'usual' => true, 'weekends' => false, 'limit' => count($steps),
            'hour' => self::DEFAULT_HOUR, 'weekday' => 1, 'stop' => true, 'text' => '', 'skip' => 0];
    }

    /**
     * Whether sequences are on for the site.
     *
     * @return bool
     */
    public static function site_on(): bool {
        return (bool) get_config(self::C, self::SITE_SETTING);
    }

    /**
     * Which standard text a step uses: its place in the ready sequence, or extra for a step added later.
     *
     * @param array $step
     * @return string
     */
    protected function kind(array $step): string {
        $kind = (string) ($step['kind'] ?? 'extra');
        return in_array($kind, ['1', '2', '3'], true) ? $this->get_key() . ':' . $kind
            : 'extra' . ($step['to'] === self::TO_TEACHER ? 'teacher' : '');
    }

    /**
     * A step's title (Reminder, Note to the teacher).
     *
     * @param array $step
     * @return string
     */
    public function step_title(array $step): string {
        return get_string('seq:' . $this->kind($step), self::C);
    }

    /**
     * Whether a person who joins late starts at the first step (Not started, Stuck) rather than where the dates put them.
     * Due soon keeps its dates, since the due date does not move.
     *
     * @return bool
     */
    public function starts_late(): bool {
        return true;
    }

    /**
     * The time steps count from for a person: the anchor, moved on for someone who joined after the first step's time
     * so they start at the first step.
     *
     * @param array $steps
     * @param int $anchor
     * @param int $joined
     * @return int
     */
    public function start(array $steps, int $anchor, int $joined): int {
        $first = $steps ? (int) reset($steps)['wait'] : 0;
        return $this->starts_late() && $joined ? max($anchor, $joined - $first * DAYSECS) : $anchor;
    }

    /**
     * When a step falls due for a person.
     *
     * @param array $step
     * @param int $anchor
     * @return int
     */
    public function step_time(array $step, int $anchor): int {
        return $anchor + (int) $step['wait'] * DAYSECS;
    }

    /**
     * The step a person has reached by now: the last step whose time and their usual hour have come.
     *
     * @param array $steps
     * @param int $anchor
     * @param int $hour
     * @param int $now
     * @param string|null $to Only steps to this audience, null for any.
     * @return int Step number from 1, 0 for none yet.
     */
    public function reached(array $steps, int $anchor, int $hour, int $now, ?string $to = null): int {
        $reached = 0;
        foreach (array_values($steps) as $i => $step) {
            if ($to !== null && $step['to'] !== $to) {
                continue;
            }
            $due = $this->step_time($step, $anchor);
            if ($due <= $now && activehours::next_at($hour, $due - 1) <= $now) {
                $reached = $i + 1;
            }
        }
        return $reached;
    }

    /**
     * Items for the people in the sequence whose step has come: one for the learner and, at a teacher step, one for
     * the course's teachers. The level is the step, so each step is told once.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        if (!self::site_on()) {
            return [];
        }
        $steps = array_values($settings['steps']);
        $members = membership::active($this->get_key());
        if (!$members || !$steps) {
            return [];
        }
        $hours = !empty($settings['usual']) ? activehours::usual_hours(array_map(fn($m) => (int) $m->userid, $members)) : [];
        $due = [];
        foreach ($members as $m) {
            $hour = $hours[(int) $m->userid] ?? (int) ($settings['hour'] ?? self::DEFAULT_HOUR);
            $start = $this->start($steps, (int) $m->anchor, (int) $m->timejoined);
            $learner = $this->reached($steps, $start, $hour, $now, self::TO_LEARNER);
            $teacher = $this->reached($steps, $start, $hour, $now, self::TO_TEACHER);
            if ($learner || $teacher) {
                $due[] = [$m, $learner, $teacher];
            }
        }
        $fields = 'id, firstname, lastname, firstnamephonetic, lastnamephonetic, middlename, alternatename';
        foreach (array_chunk(array_unique(array_map(fn($d) => (int) $d[0]->userid, $due)), 1000) as $chunk) {
            global $DB;
            $this->users += $DB->get_records_list('user', 'id', $chunk, '', $fields);
        }
        $items = [];
        foreach ($due as [$m, $learner, $teacher]) {
            $a = $this->words((int) $m->courseid, (int) $m->userid, (array) json_decode((string) $m->facts, true));
            $id = $m->userid . '-c' . $m->courseid;
            if ($learner) {
                $url = new \moodle_url('/course/view.php', ['id' => $m->courseid]);
                $items[] = new item('u' . $id, [(int) $m->userid], $a + ['step' => $learner], $url, $learner, (int) $m->courseid);
            }
            $teachers = $teacher ? $this->teachers((int) $m->courseid) : [];
            if ($teachers) {
                $url = new \moodle_url('/local/chronifycompliance/person.php', ['id' => $m->userid]);
                $a['step'] = $teacher;
                $items[] = new item('t' . $id, array_keys($teachers), $a, $url, $teacher, (int) $m->courseid);
            }
        }
        return $items;
    }

    /**
     * The teachers of a course (people who can update it), kept for the run.
     *
     * @param int $courseid
     * @return \stdClass[]
     */
    protected function teachers(int $courseid): array {
        $this->teacherlist[$courseid] ??= get_enrolled_users(
            \context_course::instance($courseid),
            'moodle/course:update',
            0,
            'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename',
            'u.id'
        );
        return $this->teacherlist[$courseid];
    }

    /**
     * Words for the placeholders: course, learner, activity, next step, reasons, teacher, due date and time left.
     *
     * @param int $courseid
     * @param int $userid
     * @param array $facts
     * @return array
     */
    protected function words(int $courseid, int $userid, array $facts): array {
        global $DB;
        $this->coursenames[$courseid] ??= format_string(
            (string) $DB->get_field('course', 'fullname', ['id' => $courseid]),
            true,
            ['context' => \context_course::instance($courseid)]
        );
        $this->users[$userid] ??= $DB->get_record('user', ['id' => $userid], 'id, firstname, lastname, firstnamephonetic,
            lastnamephonetic, middlename, alternatename');
        $user = $this->users[$userid];
        $teachers = $this->teachers($courseid);
        return [
            'course' => $this->coursenames[$courseid],
            'learner' => $user ? fullname($user) : '',
            'activity' => (string) ($facts['activity'] ?? ''),
            'nextstep' => (string) ($facts['next'] ?? ''),
            'reasons' => (string) ($facts['reasons'] ?? ''),
            'teacher' => $teachers ? fullname(reset($teachers)) : get_string('seq:yourteacher', self::C),
            'due' => !empty($facts['due']) ? userdate((int) $facts['due'], get_string('strftimedate', 'langconfig')) : '',
            'timeleft' => !empty($facts['left']) ? ((int) $facts['left'] < HOURSECS ? get_string(
                'numminutes',
                'moodle',
                (int) round($facts['left'] / MINSECS)
            ) : format_time((int) $facts['left'])) : '',
        ];
    }

    /** @var string[] Placeholders a step's message can use. */
    public const STEP_TOKENS = ['firstname', 'course', 'learner', 'activity', 'nextstep', 'reasons', 'teacher', 'due',
        'timeleft', 'link'];

    /** @var string[][] Placeholders each sequence fills, by its key. */
    private const KIND_TOKENS = [
        'duesoon' => ['firstname', 'course', 'due', 'teacher', 'learner', 'link'],
        'notstarted' => ['firstname', 'course', 'nextstep', 'teacher', 'learner', 'link'],
        'stuck' => ['firstname', 'course', 'activity', 'timeleft', 'teacher', 'learner', 'link'],
    ];

    /**
     * The placeholders a step's message can use, with the two every notification has.
     *
     * @param string $key A sequence's key, '' for every placeholder any step can use.
     * @return string[]
     */
    public static function step_tokens(string $key = ''): array {
        return array_values(array_unique(array_merge(self::KIND_TOKENS[$key] ?? self::STEP_TOKENS, ['fullname', 'site'])));
    }

    /**
     * The text the editor opens with for a step: its own, or its standard one, as HTML.
     *
     * @param array $step
     * @return string
     */
    public function step_editor_text(array $step): string {
        $own = trim((string) ($step['text'] ?? ''));
        if ($own === '') {
            return \local_chronifycompliance\local\richtext::from_plain($this->standard_step($step)['text']);
        }
        return ($step['textformat'] ?? '') === 'html' ? \local_chronifycompliance\local\richtext::clean($own)
            : \local_chronifycompliance\local\richtext::from_plain($own);
    }

    /**
     * The subject and text of the step an item is at: the edited text, or the standard one.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @return array subject, text, url, html
     */
    public function compose(item $item, \stdClass $user, array $settings): array {
        global $SITE;
        $n = max(1, (int) ($item->a['step'] ?? $item->level));
        $step = array_values($settings['steps'])[$n - 1] ?? ['subject' => '', 'text' => '', 'to' => self::TO_LEARNER];
        $a = $item->a + ['firstname' => $user->firstname, 'fullname' => fullname($user), 'link' => $item->url->out(false),
            'site' => format_string($SITE->fullname)];
        $object = (object) array_map(fn($v) => is_scalar($v) ? $v : '', $a);
        $pairs = [];
        foreach ($a as $key => $value) {
            if (is_scalar($value)) {
                $pairs['{' . $key . '}'] = (string) $value;
            }
        }
        $subject = \local_chronifycompliance\local\richtext::subject(trim((string) $step['subject']) !== ''
            ? strtr((string) $step['subject'], $pairs) : get_string('seq:' . $this->kind($step) . ':subject', self::C, $object));
        if (trim((string) $step['text']) !== '' && ($step['textformat'] ?? '') === 'html') {
            // Written in the editor: cleaned, its placeholders filled as words, links only to this site, cleaned again.
            $values = array_filter($a, fn($v) => is_scalar($v));
            $html = \local_chronifycompliance\local\richtext::fill((string) $step['text'], $values, ['link']);
            return ['subject' => $subject, 'text' => \local_chronifycompliance\local\richtext::to_text($html),
                'url' => $item->url, 'html' => $html];
        }
        $text = trim((string) $step['text']) !== '' ? strtr((string) $step['text'], $pairs)
            : get_string('seq:' . $this->kind($step) . ':text', self::C, $object);
        return ['subject' => $subject, 'text' => $text, 'url' => $item->url, 'html' => null];
    }

    /**
     * The standard text of a step with its placeholders, as Edit the text starts from.
     *
     * @param array $step
     * @return array subject, text
     */
    public function standard_step(array $step): array {
        $a = new \stdClass();
        $keys = self::STEP_TOKENS;
        foreach ($keys as $key) {
            $a->{$key} = '{' . $key . '}';
        }
        return ['subject' => get_string('seq:' . $this->kind($step) . ':subject', self::C, $a),
            'text' => get_string('seq:' . $this->kind($step) . ':text', self::C, $a)];
    }

    /**
     * A made up item for the preview: the person, in a course they learn in, at the first step.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        global $SITE;
        $courses = enrol_get_all_users_courses((int) $user->id, true, 'id', 'id DESC');
        $courseid = $courses ? (int) reset($courses)->id : (int) $SITE->id;
        $facts = ['activity' => get_string('seq:sampleactivity', self::C), 'next' => get_string('seq:samplenext', self::C),
            'reasons' => get_string('seq:samplereasons', self::C), 'due' => time() + 7 * DAYSECS, 'left' => 25 * MINSECS];
        $a = $courseid !== (int) $SITE->id ? $this->words($courseid, (int) $user->id, $facts)
            : ['course' => format_string($SITE->fullname)];
        $url = new \moodle_url('/course/view.php', ['id' => $courseid]);
        return new item('sample', [(int) $user->id], $a + ['step' => 1], $url, 1, $courseid);
    }
}
