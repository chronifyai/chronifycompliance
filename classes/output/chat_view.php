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

use local_chronifycompliance\ai\chat;
use local_chronifycompliance\local\scope;
use renderer_base;

/**
 * Ask Chronify: a chat, with report snapshots in the answers. Opening a snapshot shows the full report beside the chat.
 * Built from the AIChat, AIChatReport and AIChatDetail boards.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat_view implements \core\output\named_templatable, \renderable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Bars of a snapshot in the chat. */
    public const SNAPSHOT_BARS = 3;
    /** @var int Figures of a snapshot in the chat. */
    public const SNAPSHOT_FIGURES = 4;
    /** @var string[] Questions offered in a new chat. */
    public const EXAMPLES = ['ai:chat:example:learners', 'ai:chat:example:overdue', 'ai:chat:example:fixfirst',
        'ai:chat:example:stuck'];

    /** @var \stdClass[] Messages of the chat. */
    private array $messages = [];
    /** @var \stdClass|null The chat. */
    private ?\stdClass $conv = null;

    /**
     * Constructor.
     *
     * @param int $userid
     * @param int $convid 0 for a new chat.
     * @param int $reportid Message whose report is open beside the chat, 0 for none.
     * @param int|null $now
     */
    public function __construct(
        /** @var int The person. */
        private int $userid,
        /** @var int The chat. */
        private int $convid = 0,
        /** @var int Message with the open report. */
        private int $reportid = 0,
        /** @var int|null Now. */
        private ?int $now = null
    ) {
        $this->now ??= time();
        if ($convid) {
            $this->conv = chat::conversation($convid, $userid);
            $this->messages = chat::messages($convid);
        }
        $reports = array_map('intval', array_column($this->reports(), 'id'));
        if (!in_array($this->reportid, $reports, true)) {
            $this->reportid = 0;
        }
    }

    /**
     * Whether a report is open beside the chat.
     *
     * @return bool
     */
    public function split(): bool {
        return $this->reportid > 0;
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/ai_chat';
    }

    /**
     * Address of a chat.
     *
     * @param int $convid
     * @param int $reportid
     * @return \moodle_url
     */
    public static function url(int $convid = 0, int $reportid = 0): \moodle_url {
        $params = $convid ? ['conv' => $convid] : [];
        if ($reportid) {
            $params['report'] = $reportid;
        }
        return new \moodle_url('/local/chronifycompliance/chat.php', $params);
    }

    /**
     * Messages of the chat with a report, in order.
     *
     * @return \stdClass[]
     */
    private function reports(): array {
        return array_values(array_filter(
            $this->messages,
            fn($m) => $m->role === 'assistant' && !empty($m->blocks['report'])
        ));
    }

    /**
     * Template data.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $messages = [];
        $reports = $this->reports();
        $last = end($reports);
        foreach ($this->messages as $m) {
            if ($m->role === 'user') {
                $messages[] = ['user' => true, 'text' => (string) $m->text];
                continue;
            }
            $messages[] = $this->assistant($m, $last && (int) $last->id !== (int) $m->id);
        }
        $data = [
            'split' => $this->split(),
            'conversations' => $this->conversations(),
            'newurl' => self::url()->out(false),
            'title' => $this->conv ? format_string($this->conv->title) : get_string('ai:chat:new', self::C),
            'hasmessages' => (bool) $messages,
            'messages' => $messages,
            'examples' => array_map(fn($k) => ['text' => get_string($k, self::C)], self::EXAMPLES),
            'formurl' => self::url()->out(false),
            'sesskey' => sesskey(),
            'conv' => $this->conv ? (int) $this->conv->id : 0,
            'sees' => self::sees(),
            'keep' => get_string('ai:chat:keep', self::C, (int) \local_chronifycompliance\ai\settings::get('aikeepdays')),
            'showmenuurl' => $this->conv ? self::url((int) $this->conv->id)->out(false) : self::url()->out(false),
        ];
        if ($this->split()) {
            $data['panel'] = $this->panel($reports);
        }
        return $data;
    }

    /**
     * One answer.
     *
     * @param \stdClass $m
     * @param bool $earlier Whether a later answer of the chat has a report: this one's snapshot then shrinks to a line.
     * @return array
     */
    private function assistant(\stdClass $m, bool $earlier): array {
        $b = $m->blocks ?? [];
        $names = $this->names($b);
        $text = $names((string) $m->text);
        $out = ['assistant' => true, 'failed' => $m->status !== chat::OK,
            'paragraphs' => self::paragraphs($text)];
        if ($m->toolnames) {
            $out['read'] = get_string('ai:chat:read', self::C, \core_text::strtoupper(implode(', ', array_map(
                fn($t) => str_replace('_', ' ', $t),
                explode(',', (string) $m->toolnames)
            ))));
        }
        if (!empty($b['report'])) {
            $r = $b['report'];
            $open = (int) $m->id === $this->reportid;
            $out['snapshot'] = [
                'title' => $names((string) $r['title']),
                'url' => self::url((int) $m->convid, (int) $m->id)->out(false),
                'open' => $open,
                'small' => $earlier && !$open,
                'figures' => array_slice($r['figures'], 0, self::SNAPSHOT_FIGURES),
                'hasfigures' => (bool) $r['figures'],
                'bars' => array_slice($r['chart'], 0, self::SNAPSHOT_BARS),
                'more' => count($r['chart']) > self::SNAPSHOT_BARS
                    ? get_string('ai:chat:more', self::C, max(0, (int) $r['total'] - self::SNAPSHOT_BARS)) : '',
                'foot' => self::foot($r),
            ];
        }
        if (!empty($b['next'])) {
            $actions = array_values($b['next']['actions']);
            foreach ($actions as $i => $a) {
                $actions[$i]['primary'] = $i === 0;
            }
            $out['next'] = ['paragraphs' => self::paragraphs($names((string) $b['next']['text'])), 'actions' => $actions];
        }
        if (!empty($b['dropped'])) {
            $out['dropped'] = get_string(
                (int) $b['dropped'] === 1 ? 'ai:chat:dropped:one' : 'ai:chat:dropped',
                self::C,
                (int) $b['dropped']
            );
        }
        if (!empty($b['sources'])) {
            $out['sources'] = array_map(
                fn($s) => ['label' => \core_text::strtoupper($s['label']), 'url' => $s['url']],
                array_slice($b['sources'], 0, 4)
            );
        }
        $out['checked'] = !empty($b['sources']) && empty($b['dropped']);
        $out['followups'] = array_map(fn($f) => ['text' => str_replace('**', '', $names($f))], $b['followups'] ?? []);
        $out['hasfollowups'] = (bool) $out['followups'];
        $out['ask'] = str_replace('**', '', $names((string) ($b['ask'] ?? '')));
        return $out;
    }

    /**
     * Text in paragraphs, split at blank lines.
     *
     * @param string $text
     * @return array[] text
     */
    private static function paragraphs(string $text): array {
        return array_map(fn($p) => ['text' => $p, 'html' => self::emphasis($p)], array_values(array_filter(
            array_map('trim', preg_split('/\n\s*\n/', $text)),
            'strlen'
        )));
    }

    /**
     * Escaped text with **words** in bold; stray stars are dropped.
     *
     * @param string $text
     * @return string HTML
     */
    public static function emphasis(string $text): string {
        $html = preg_replace('/\*\*([^*]+)\*\*/', '<b>$1</b>', s($text));
        return str_replace('**', '', $html);
    }

    /**
     * Puts people's names back where they were sent as Person 1, Person 2.
     *
     * @param array $blocks
     * @return callable string => string
     */
    private function names(array $blocks): callable {
        $aliases = (array) ($blocks['aliases'] ?? []);
        if (!$aliases) {
            return fn($text) => $text;
        }
        $map = [];
        foreach ($aliases as $alias => $userid) {
            $user = \core_user::get_user((int) $userid);
            if ($user) {
                $map[(string) $alias] = fullname($user);
            }
        }
        // Longest first, so Person 12 is not read as Person 1.
        uksort($map, fn($a, $b) => strlen($b) <=> strlen($a));
        return fn($text) => strtr($text, $map);
    }

    /**
     * The line under a snapshot: when the data was read and how many rows.
     *
     * @param array $r
     * @param bool $upper In capitals, as under a snapshot.
     * @return string
     */
    private static function foot(array $r, bool $upper = true): string {
        $parts = [];
        if (!empty($r['dataof'])) {
            $when = userdate((int) $r['dataof'], get_string('ai:chat:dataofformat', self::C));
            $parts[] = get_string('ai:chat:dataof', self::C, $when);
        }
        if (!empty($r['total'])) {
            $parts[] = get_string('ai:chat:rows', self::C, \local_chronifycompliance\report\base_report::number((int) $r['total']));
        }
        $text = implode(' · ', $parts);
        return $upper ? \core_text::strtoupper($text) : $text;
    }

    /**
     * The report beside the chat.
     *
     * @param \stdClass[] $reports Messages with a report.
     * @return array
     */
    private function panel(array $reports): array {
        $ids = array_map(fn($m) => (int) $m->id, $reports);
        $i = array_search($this->reportid, $ids, true);
        $m = $reports[$i];
        $r = $m->blocks['report'];
        $names = $this->names($m->blocks);
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = ['cells' => array_map(
                fn($c) => ['value' => $names((string) $c['value']), 'number' => $c['number']],
                $row['cells']
            )];
        }
        $convid = (int) $this->conv->id;
        return [
            'position' => get_string('ai:chat:position', self::C, ['n' => $i + 1, 'of' => count($ids)]),
            'prevurl' => $i > 0 ? self::url($convid, $ids[$i - 1])->out(false) : null,
            'nexturl' => $i < count($ids) - 1 ? self::url($convid, $ids[$i + 1])->out(false) : null,
            'closeurl' => self::url($convid)->out(false),
            'title' => $names((string) $r['title']),
            'sub' => self::foot($r, false),
            'figures' => $r['figures'],
            'hasfigures' => (bool) $r['figures'],
            'tiles' => count($r['figures']) <= 4 ? max(1, count($r['figures'])) : 3,
            'chart' => $r['chart'],
            'chartlabel' => $r['chartlabel'] ?? '',
            'columns' => $r['columns'],
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'more' => (int) $r['total'] > count($rows) ? get_string(
                'ai:chat:shown',
                self::C,
                ['shown' => count($rows), 'total' => \local_chronifycompliance\report\base_report::number((int) $r['total'])]
            ) : '',
            'next' => empty($m->blocks['next']) ? null : ['html' => self::emphasis($names((string) $m->blocks['next']['text'])),
                'actions' => $m->blocks['next']['actions']],
            'sources' => array_map(
                fn($s) => ['label' => \core_text::strtoupper($s['label']), 'url' => $s['url']],
                $r['sources'] ?? []
            ),
        ];
    }

    /**
     * The person's chats, by Today, This week and Earlier.
     *
     * @return array[]
     */
    private function conversations(): array {
        $midnight = usergetmidnight($this->now);
        $groups = ['today' => [], 'week' => [], 'earlier' => []];
        foreach (chat::conversations($this->userid) as $c) {
            $group = (int) $c->timemodified >= $midnight ? 'today'
                : ((int) $c->timemodified >= $midnight - 6 * DAYSECS ? 'week' : 'earlier');
            $groups[$group][] = ['title' => format_string($c->title), 'url' => self::url((int) $c->id)->out(false),
                'active' => $this->conv && (int) $c->id === (int) $this->conv->id];
        }
        $out = [];
        foreach ($groups as $key => $items) {
            if ($items) {
                $out[] = ['label' => get_string('ai:chat:group:' . $key, self::C), 'items' => $items];
            }
        }
        return $out;
    }

    /**
     * What Chronify sees for the person, in words.
     *
     * @return string
     */
    public static function sees(): string {
        $scope = scope::for_user();
        if ($scope->site) {
            return get_string('ai:chat:sees:site', self::C);
        }
        if ($scope->covers_courses()) {
            return get_string('ai:chat:sees:courses', self::C, count($scope->course_ids() ?? []));
        }
        return get_string('ai:chat:sees:people', self::C, count($scope->people));
    }
}
