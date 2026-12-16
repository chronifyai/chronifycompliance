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

use local_chronifycompliance\notify\registry;
use local_chronifycompliance\notify\sender;
use local_chronifycompliance\notify\sequences\membership;
use local_chronifycompliance\notify\sequences\sequence;
use renderer_base;

/**
 * Notifications: sequences. Not started, Stuck and Due soon: the site switch, what they did this month, each sequence's
 * steps and who moved after each step, and the editor of one sequence.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifications_sequences implements \core\output\named_templatable, \renderable {
    /** @var string */
    private const C = 'local_chronifycompliance';
    /** @var int Most steps a sequence can have. */
    public const MAX_STEPS = 6;

    /**
     * Constructor.
     *
     * @param string $edit Sequence open in the editor, '' for none.
     * @param array $options step (open step from 1), preview (user id), text (bool), courses (bool).
     * @param int|null $now
     */
    public function __construct(
        /** @var string Sequence in the editor. */
        private string $edit = '',
        /** @var array Editor options. */
        private array $options = [],
        /** @var int|null Time. */
        private ?int $now = null
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/notifications_sequences';
    }

    /**
     * Address of the tab.
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function url(array $params = []): \moodle_url {
        return notifications_view::url(['tab' => 'sequences'] + array_filter($params));
    }

    /**
     * When a step goes, as a chip: DAY 3 or 14 DAYS (before the due date).
     *
     * @param array $step
     * @return string
     */
    public static function chip(array $step): string {
        $wait = (int) $step['wait'];
        return $wait < 0 ? get_string('seq:daysbefore', self::C, -$wait) : get_string('seq:day', self::C, $wait);
    }

    /**
     * Whether the current user may turn sequences on (they reach learners).
     *
     * @return bool
     */
    public static function can_switch(): bool {
        return has_capability(notifications_view::LEARNER_CAPABILITY, \context_system::instance());
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $now = $this->now ?? time();
        $stats = membership::stats($now);
        $rows = [];
        $courses = [];
        $on = 0;
        $totals = ['in' => 0, 'sent' => 0, 'moved' => 0, 'ended' => 0, 'reached' => 0];
        $bystep = [];
        $reachedstep = [];
        foreach (membership::listed() as $key => $s) {
            $rule = registry::rule($s);
            $steps = array_values($rule->settings['steps']);
            $st = $stats[$key];
            foreach (array_keys($totals) as $k) {
                $totals[$k] += $st[$k];
            }
            $on += (int) $rule->enabled;
            foreach (membership::courses($s) as $courseid) {
                $courses[$courseid] = true;
            }
            $chips = [];
            foreach ($steps as $i => $step) {
                $chips[] = ['when' => self::chip($step), 'title' => $s->step_title($step), 'first' => $i === 0];
            }
            // Moved after each step: of those who reached at least that step, how many moved there.
            $count = count($steps);
            for ($n = 1; $n <= $count; $n++) {
                $position = $n === $count ? 'last' : ($n === 1 ? 'first' : 'second');
                $bystep[$position] = ($bystep[$position] ?? 0) + ($st['bystep'][$n] ?? 0);
                $reachedstep[$position] = ($reachedstep[$position] ?? 0) + array_sum(array_filter(
                    $st['bystep'],
                    fn($k) => $k >= $n,
                    ARRAY_FILTER_USE_KEY
                )) + ($st['ended'] ?? 0);
            }
            $active = $rule->enabled && ($st['in'] || $st['sent'] || $st['reached']);
            $rows[] = [
                'id' => $s->get_id(),
                'name' => $s->get_name(),
                'who' => $s->get_who(),
                'on' => $rule->enabled,
                'chips' => $chips,
                'in' => $active ? number_format($st['in']) : '',
                'sent' => $active ? number_format($st['sent']) : '',
                'moved' => $active ? number_format($st['moved']) : '',
                'movedpercent' => $active && $st['reached'] ? round(100 * $st['moved'] / $st['reached']) . '%' : '',
                'editurl' => self::url(['edit' => $key])->out(false),
            ];
        }
        $bars = [];
        foreach (['first', 'second', 'last'] as $position) {
            if (!isset($bystep[$position])) {
                continue;
            }
            $percent = $reachedstep[$position] ? (int) round(100 * $bystep[$position] / $reachedstep[$position]) : 0;
            $bars[] = ['label' => get_string('seq:step:' . $position, self::C), 'width' => $percent,
                'value' => get_string('seq:barvalue', self::C, (object) ['percent' => $percent,
                    'count' => number_format($bystep[$position])])];
        }
        $siteon = sequence::site_on();
        $total = count($rows);
        return [
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . get_string('notify:tab:sequences', self::C),
            'heading' => get_string($totals['moved'] ? 'seq:heading' : 'seq:headingnone', self::C, (object) ['total' => $total,
                'on' => $on, 'moved' => number_format($totals['moved'])]),
            'tabs' => notifications_view::tabs('sequences'),
            'siteon' => $siteon,
            'canswitch' => self::can_switch(),
            'sitetitle' => get_string($siteon ? 'seq:siteon' : 'seq:siteoff', self::C),
            'sitedetail' => get_string('seq:sitedetail', self::C, count($courses)),
            'tiles' => [
                ['label' => get_string('seq:tile:in', self::C), 'value' => number_format($totals['in']),
                    'note' => get_string('seq:tile:incourses', self::C, count($courses)), 'tone' => ''],
                ['label' => get_string('seq:tile:sent', self::C), 'value' => number_format($totals['sent']),
                    'note' => get_string('seq:tile:cap', self::C), 'tone' => ''],
                ['label' => get_string('seq:tile:moved', self::C), 'value' => number_format($totals['moved']),
                    'note' => get_string('seq:tile:movedpercent', self::C, $totals['reached']
                        ? round(100 * $totals['moved'] / $totals['reached']) : 0), 'tone' => 'good'],
                ['label' => get_string('seq:tile:ended', self::C), 'value' => number_format($totals['ended']),
                    'note' => get_string('seq:tile:teachertold', self::C), 'tone' => 'warn'],
            ],
            'rows' => $rows,
            'bars' => $bars,
            'hasbars' => (bool) $bars,
            'actionurl' => self::url()->out(false),
            'sesskey' => sesskey(),
            'drawer' => $this->edit !== '' && membership::get($this->edit) ? $this->export_drawer(membership::get($this->edit))
                : null,
        ];
    }

    /**
     * The editor of one sequence.
     *
     * @param sequence $s
     * @return array
     */
    private function export_drawer(sequence $s): array {
        global $DB, $USER;
        $rule = registry::rule($s);
        $settings = $rule->settings;
        $steps = array_values($settings['steps']);
        $asked = (int) ($this->options['step'] ?? 1);
        $open = $asked === -1 ? 0 : min(count($steps), max(1, $asked));
        $key = $s->get_key();
        $url = fn(array $extra) => self::url(['edit' => $key, 'step' => $open,
            'preview' => (int) ($this->options['preview'] ?? 0)] + $extra)->out(false);
        $user = !empty($this->options['preview']) ? $DB->get_record('user', ['id' => $this->options['preview'],
            'deleted' => 0]) : null;
        $user = $user ?: $USER;
        $list = [];
        foreach ($steps as $i => $step) {
            $n = $i + 1;
            $row = ['n' => $n, 'when' => self::chip($step), 'title' => $s->step_title($step),
                'to' => get_string('seq:to:' . $step['to'], self::C), 'open' => $n === $open,
                'editurl' => $url(['step' => $n]), 'closeurl' => $url(['step' => -1])];
            if ($n === $open) {
                $item = $s->sample($user);
                $item->a['step'] = $n;
                $item->level = $n;
                $words = $s->compose($item, $user, $settings);
                $channels = sender::channels($user, $s->get_provider());
                $channel = get_string('notify:channel:' . ($channels ? (in_array('email', $channels) ? 'email' : $channels[0])
                    : 'none'), self::C);
                $own = trim((string) $step['subject']) !== '' || trim((string) $step['text']) !== '';
                $standard = $s->standard_step($step);
                $tokens = sequence::step_tokens($key);
                $bodytext = $s->step_editor_text($step);
                $unknown = array_diff(\local_chronifycompliance\local\richtext::tokens($bodytext), $tokens);
                $editing = !empty($this->options['text']) || $own;
                if ($editing) {
                    editors_get_preferred_editor(FORMAT_HTML)->use_editor('lcc-nt-message-' . $n, ['context' =>
                        \context_system::instance(), 'maxfiles' => 0, 'noclean' => false, 'trusttext' => false,
                        'enable_filemanagement' => false, 'autosave' => false]);
                }
                $row += [
                    'wait' => abs((int) $step['wait']),
                    'before' => (int) $step['wait'] < 0,
                    'waitlabel' => get_string('seq:wait:' . $key, self::C),
                    'learner' => $step['to'] === sequence::TO_LEARNER,
                    'edittext' => $editing,
                    'subjecttext' => $own && trim((string) $step['subject']) !== '' ? $step['subject'] : $standard['subject'],
                    'bodytext' => $bodytext,
                    'editorid' => 'lcc-nt-message-' . $n,
                    'tokens' => array_map(fn($t) => ['token' => '{' . $t . '}',
                        'label' => \local_chronifycompliance\notify\notification::token_label($t)], $tokens),
                    'unknown' => $unknown ? get_string('notify:edit:unknown', self::C, implode(', ', array_map(
                        fn($t) => '{' . $t . '}',
                        $unknown
                    ))) : '',
                    'message' => $own ? get_string('notify:edit:owntext', self::C)
                        : get_string('seq:standardtext', self::C, (object) ['name' => $s->get_name(),
                            'step' => \core_text::strtolower($row['title'])]),
                    'texturl' => $url(['text' => 1]),
                    'placeholders' => get_string('notify:edit:placeholders', self::C, implode(', ', array_map(
                        fn($t) => '{' . $t . '}',
                        $tokens
                    ))),
                    'previewlabel' => get_string('notify:edit:previewas', self::C, (object) ['name' => fullname($user),
                        'channel' => $channel]),
                    'subject' => $words['subject'],
                    'bodyhtml' => $words['html'] ?? nl2br(s($words['text'])),
                ];
            }
            $list[] = $row;
        }
        $chosen = array_map('intval', (array) $settings['courses']);
        $names = $chosen ? $DB->get_records_list('course', 'id', $chosen, 'fullname', 'id, fullname') : [];
        $choose = !empty($this->options['courses']);
        return [
            'id' => $s->get_id(),
            'key' => $key,
            'kicker' => get_string('notify:kicker', self::C) . ' · ' . get_string('notify:tab:sequences', self::C),
            'title' => $s->get_name(),
            'on' => $rule->enabled,
            'canswitch' => self::can_switch(),
            'incourses' => get_string('seq:incourses', self::C, count($chosen)),
            'who' => $s->get_who(),
            'courses' => $names ? implode(', ', array_map(fn($c) => format_string($c->fullname), $names))
                : get_string('seq:nocourses', self::C),
            'choosecourses' => $choose,
            'coursesurl' => $url(['courses' => 1]),
            'courseoptions' => $choose ? notifications_view::course_options($chosen) : [],
            'steps' => $list,
            'openstep' => $open,
            'canadd' => count($steps) < self::MAX_STEPS,
            'stops' => [get_string('seq:stop:open', self::C), get_string('seq:stop:' . $key, self::C),
                get_string('seq:stop:complete', self::C)],
            'usual' => !empty($settings['usual']),
            'weekends' => empty($settings['weekends']),
            'previewuser' => (int) $user->id,
            'chooseurl' => $url(['choose' => 1]),
            'choosing' => !empty($this->options['choose']),
            'people' => !empty($this->options['choose']) ? $this->people($key, $url) : [],
            'cancelurl' => self::url()->out(false),
        ];
    }

    /**
     * People in the sequence now, to preview as.
     *
     * @param string $key
     * @param callable $url
     * @return array name, url
     */
    private function people(string $key, callable $url): array {
        global $DB;
        $ids = array_slice(array_unique(array_map(fn($m) => (int) $m->userid, membership::active($key))), 0, 20);
        $out = [];
        foreach ($ids ? $DB->get_records_list('user', 'id', $ids, 'lastname, firstname') : [] as $person) {
            $out[] = ['name' => fullname($person), 'url' => $url(['preview' => $person->id])];
        }
        return $out;
    }

    /**
     * Save the editor: on or off, courses, the open step and when to send.
     *
     * @param sequence $s
     * @param int $step Open step.
     * @param array $posted wait, to, subject, message, usual, noweekends, enabled, courseids (null when not chosen).
     * @return array The settings saved.
     */
    public static function save(sequence $s, int $step, array $posted): array {
        $rule = registry::rule($s);
        $settings = $rule->settings;
        $steps = array_values($settings['steps']);
        if (isset($steps[$step - 1])) {
            $current = $steps[$step - 1];
            $wait = max(0, min(365, (int) ($posted['wait'] ?? abs((int) $current['wait']))));
            $current['wait'] = (int) $current['wait'] < 0 ? -$wait : $wait;
            if (in_array($posted['to'] ?? '', [sequence::TO_LEARNER, sequence::TO_TEACHER], true)) {
                $current['to'] = $posted['to'];
            }
            if (isset($posted['message'])) {
                $standard = $s->standard_step($current);
                $subject = trim((string) ($posted['subject'] ?? ''));
                // From the rich text editor: cleaned before it is kept, and again whenever it is sent or previewed.
                $text = \local_chronifycompliance\local\richtext::clean(\core_text::substr((string) $posted['message'], 0, 20000));
                $plain = \local_chronifycompliance\local\richtext::from_plain($standard['text']);
                $current['subject'] = $subject === $standard['subject'] ? ''
                    : \core_text::substr(\local_chronifycompliance\local\richtext::subject($subject), 0, 255);
                $current['text'] = $text === $plain ? '' : $text;
                $current['textformat'] = 'html';
            }
            $steps[$step - 1] = $current;
            usort($steps, fn($a, $b) => (int) $a['wait'] <=> (int) $b['wait']);
        }
        $settings['steps'] = $steps;
        $settings['limit'] = count($steps);
        $settings['usual'] = !empty($posted['usual']);
        $settings['weekends'] = empty($posted['noweekends']);
        if (isset($posted['courseids'])) {
            $settings['courses'] = array_values(array_unique(array_filter(array_map('intval', $posted['courseids']))));
        }
        $changes = ['settings' => $settings];
        if (self::can_switch() && array_key_exists('enabled', $posted)) {
            $changes['enabled'] = (bool) $posted['enabled'];
        }
        registry::save($s, $changes);
        return $settings;
    }

    /**
     * Add a step to the learner a week after the last one (a day after it before a due date).
     *
     * @param sequence $s
     * @return int The new step's number.
     */
    public static function add_step(sequence $s): int {
        $settings = registry::rule($s)->settings;
        $steps = array_values($settings['steps']);
        if (count($steps) >= self::MAX_STEPS) {
            return count($steps);
        }
        $last = end($steps);
        $wait = $last ? (int) $last['wait'] + 7 : 7;
        if ($last && (int) $last['wait'] < 0) {
            $wait = min(-1, (int) $last['wait'] + 1);
        }
        $steps[] = ['wait' => $wait, 'to' => sequence::TO_LEARNER, 'kind' => 'extra', 'subject' => '', 'text' => ''];
        usort($steps, fn($a, $b) => (int) $a['wait'] <=> (int) $b['wait']);
        registry::save($s, ['settings' => ['steps' => $steps, 'limit' => count($steps)] + $settings]);
        return count($steps);
    }
}
