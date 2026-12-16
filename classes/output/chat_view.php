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
    /** @var int Seconds after which a waiting question is no longer answered on its own when the chat opens. */
    public const RUN_AGAIN_AFTER = 600;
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
     * Address of Explain and fix for a problem, or for a section's critical problems, when the person may ask Chronify;
     * null otherwise.
     *
     * @param int $findingid
     * @param string $section
     * @return string|null
     */
    public static function explain_url(int $findingid, string $section = ''): ?string {
        global $USER;
        // Asked once per page: a list of problems asks for every card.
        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'local_chronifycompliance', 'explain');
        $can = $cache->get((int) $USER->id);
        if ($can === false) {
            $can = \local_chronifycompliance\ai\settings::can_ask() ? 1 : 0;
            $cache->set((int) $USER->id, $can);
        }
        if (!$can || (!$findingid && $section === '')) {
            return null;
        }
        $params = $findingid ? ['explain' => $findingid] : ['section' => $section];
        return (new \moodle_url('/local/chronifycompliance/chat.php', $params + ['sesskey' => sesskey()]))->out(false);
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
            fn($m) => $m->role === 'assistant' && (!empty($m->blocks['report']) || !empty($m->blocks['plan']))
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
                $messages[] = ['user' => true, 'text' => (string) $m->text,
                    'origin' => (string) ($m->blocks['origin'] ?? '')];
                continue;
            }
            $messages[] = $this->assistant($m, $last && (int) $last->id !== (int) $m->id);
        }
        $final = end($this->messages);
        if ($final && $final->role === 'user') {
            // A question waiting for its answer: the page asks for it at once when the question is new, and offers to
            // ask again when it is older (a request that stopped on the way).
            $messages[] = ['pending' => ['conv' => (int) $this->conv->id,
                'token' => chat::run_token($this->userid, (int) $this->conv->id, $this->now),
                'auto' => $this->now - (int) $final->timecreated < self::RUN_AGAIN_AFTER]];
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
            'waiting' => (bool) array_filter($this->messages, fn($m) => $m->status === chat::PERMISSION),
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
        $card = in_array($m->status, [chat::PERMISSION, chat::ALLOWED, chat::DECLINED, chat::SKIPPED], true)
            ? $this->permission($m) : null;
        $out = ['assistant' => true, 'failed' => !$card && $m->status !== chat::OK, 'permissions' => $card ? [$card] : [],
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
                'target' => $r['target'] ?? null,
            ];
        }
        if (!empty($b['plan'])) {
            $p = $b['plan'];
            $open = (int) $m->id === $this->reportid;
            $fix = $this->fix($p);
            $out['plan'] = [
                'title' => get_string(
                    count($p['steps']) === 1 ? 'ai:plan:cardtitle:one' : 'ai:plan:cardtitle',
                    self::C,
                    ['title' => $names((string) ($p['name'] ?? $p['title'])), 'steps' => count($p['steps'])]
                ),
                'url' => self::url((int) $m->convid, (int) $m->id)->out(false),
                'open' => $open,
                'small' => $earlier && !$open,
                'figures' => array_map(fn($f) => $f + ['cardtone' => $f['tone'] === 'good' ? 'green' : 'red'], $p['figures']),
                'hasfigures' => (bool) $p['figures'],
                'tiles' => max(1, count($p['figures'])),
                'first' => $p['first'] !== '' ? self::emphasis($names($p['first'])) : '',
                'fix' => $fix,
                'addplan' => plan_view::add_button(
                    'message',
                    (int) $m->id,
                    get_string('plan:addplan', self::C),
                    'lcc-tp-btn lcc-chat-sbtn'
                ),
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
        if (!empty($b['refused'])) {
            $out['refused'] = ['text' => get_string('ai:query:refused', self::C, $b['refused'][0])];
        }
        $out['followups'] = array_map(fn($f) => ['text' => str_replace('**', '', $names($f))], $b['followups'] ?? []);
        $out['hasfollowups'] = (bool) $out['followups'];
        $out['ask'] = str_replace('**', '', $names((string) ($b['ask'] ?? '')));
        return $out;
    }

    /**
     * A prepared read card: waiting for the person, or what they chose.
     *
     * @param \stdClass $m
     * @return array
     */
    private function permission(\stdClass $m): array {
        $p = (array) ($m->blocks['permission'] ?? []);
        $waiting = $m->status === chat::PERMISSION;
        $rows = \local_chronifycompliance\report\base_report::number((int) ($p['rows'] ?? 0));
        if (($p['kind'] ?? 'read') === 'query') {
            return [
                'kicker' => get_string('ai:query:kicker', self::C),
                'title' => (string) ($p['title'] ?? ''),
                'text' => (string) ($p['why'] ?? ''),
                'query' => (string) ($p['query'] ?? ''),
                'checkedlabel' => get_string('ai:query:checked', self::C),
                'checks' => [
                    ['text' => get_string('ai:query:check:one', self::C)],
                    ['text' => get_string('ai:query:check:tables', self::C, implode(', ', (array) ($p['tables'] ?? [])))],
                    ['text' => get_string('ai:query:check:scope', self::C)],
                    ['text' => get_string('ai:query:check:limit', self::C, (object) [
                        'rows' => \local_chronifycompliance\report\base_report::number(
                            \local_chronifycompliance\ai\query::MAX_ROWS
                        ),
                        'seconds' => \local_chronifycompliance\ai\query::TIMEOUT,
                    ])],
                ],
                'waiting' => $waiting,
                'msg' => (int) $m->id,
                'done' => $waiting ? '' : get_string('ai:read:done:' . $m->status, self::C, $rows),
            ];
        }
        return [
            'kicker' => get_string('ai:read:kicker', self::C),
            'title' => (string) ($p['title'] ?? ''),
            'text' => trim((string) ($p['why'] ?? '') . ' ' . get_string('ai:read:about', self::C, $rows)),
            'checks' => array_map(
                fn($k) => ['text' => get_string('ai:read:check:' . $k, self::C)],
                ['scope', 'nochange', 'logged']
            ),
            'waiting' => $waiting,
            'msg' => (int) $m->id,
            'done' => $waiting ? '' : get_string('ai:read:done:' . $m->status, self::C, $rows),
        ];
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
        $names = $this->names($m->blocks);
        $convid = (int) $this->conv->id;
        $pager = [
            'position' => get_string('ai:chat:position', self::C, ['n' => $i + 1, 'of' => count($ids)]),
            'prevurl' => $i > 0 ? self::url($convid, $ids[$i - 1])->out(false) : null,
            'nexturl' => $i < count($ids) - 1 ? self::url($convid, $ids[$i + 1])->out(false) : null,
            'closeurl' => self::url($convid)->out(false),
        ];
        $pager['add'] = plan_view::add_button(
            'message',
            (int) $m->id,
            get_string('plan:addto', self::C),
            'lcc-tp-btn lcc-chat-sbtn'
        );
        if (!empty($m->blocks['plan'])) {
            return $pager + $this->plan_panel($m->blocks['plan'], $m->blocks['sources'] ?? [], $names);
        }
        $r = $m->blocks['report'];
        if (!empty($r['call']['name'])) {
            // Save as dashboard and PDF read its tool again; a course's report can lead to a prepared message.
            $pager['saveform'] = ['action' => (new \moodle_url('/local/chronifycompliance/dashboards.php'))->out(false),
                'msg' => (int) $m->id, 'sesskey' => sesskey()];
            $pager['pdfurl'] = (new \moodle_url('/local/chronifycompliance/dashboards.php', ['action' => 'aipdf',
                'msg' => $m->id, 'sesskey' => sesskey()]))->out(false);
            $pager['messageurl'] = self::message_url($r);
        }
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = ['cells' => array_map(
                fn($c) => ['value' => $names((string) $c['value']), 'number' => $c['number']],
                $row['cells']
            )];
        }
        return $pager + [
            'isreport' => true,
            'kicker' => get_string('ai:chat:panelkicker', self::C),
            'title' => $names((string) $r['title']),
            'sub' => self::foot($r, false),
            'figures' => $r['figures'],
            'hasfigures' => (bool) $r['figures'],
            'tiles' => count($r['figures']) <= 4 ? max(1, count($r['figures'])) : 3,
            'chart' => $r['chart'],
            'chartlabel' => $r['chartlabel'] ?? '',
            'target' => $r['target'] ?? null,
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
     * A prepared message for the course a report is about, when the person may send them there: overdue, stuck or at
     * risk learners, as the report's figures speak of.
     *
     * @param array $r The report.
     * @return string|null
     */
    private static function message_url(array $r): ?string {
        global $DB;
        $courseid = (int) ($r['call']['args']['course'] ?? 0);
        if (!$courseid || !$DB->record_exists('course', ['id' => $courseid])) {
            return null;
        }
        $context = \context_course::instance($courseid);
        if (
            !\local_chronifycompliance\local\features::on('messages')
            || !has_capability('local/chronifycompliance:sendcoursemessage', $context)
        ) {
            return null;
        }
        $words = implode(' ', array_merge((array) ($r['spec']['figures'] ?? []), (array) ($r['spec']['columns'] ?? [])));
        $kind = str_contains($words, 'overdue') ? \local_chronifycompliance\course\message::OVERDUE
            : (str_contains($words, 'stuck') ? \local_chronifycompliance\course\message::STUCK
            : \local_chronifycompliance\course\message::AT_RISK);
        return (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $courseid, 'tab' => 'learners',
            'f' => $kind, 'message' => $kind]))->out(false);
    }

    /**
     * A fix plan beside the chat.
     *
     * @param array $p The plan.
     * @param array[] $sources
     * @param callable $names
     * @return array
     */
    private function plan_panel(array $p, array $sources, callable $names): array {
        $check = $p['check'] ? \local_chronifycompliance\check\check_registry::get_check($p['check']) : null;
        $from = $check ? [['label' => \core_text::strtoupper(get_string('ai:plan:check', self::C, $check->get_name())),
            'url' => (new \moodle_url('/local/chronifycompliance/help.php', [], 'check-' . $p['check']))->out(false)]] : [];
        foreach ($sources as $source) {
            if (!$check || $source['label'] !== $check->get_name()) {
                $from[] = ['label' => \core_text::strtoupper($source['label']), 'url' => $source['url']];
            }
        }
        return [
            'isplan' => true,
            'kicker' => get_string('ai:plan:kicker', self::C),
            'title' => $names((string) $p['title']),
            'sub' => get_string('ai:plan:sub', self::C),
            'wrong' => self::emphasis($names($p['wrong'])),
            'why' => self::emphasis($names($p['why'])),
            'figures' => array_map(fn($f) => ['label' => $f['label'], 'value' => $f['value'],
                'note' => \core_text::strtoupper($f['note']), 'tone' => $f['tone']], $p['figures']),
            'hasfigures' => (bool) $p['figures'],
            'tiles' => max(1, count($p['figures'])),
            'steps' => array_map(fn($t) => ['html' => self::emphasis($names($t))], $p['steps']),
            'fix' => $this->fix($p),
            'guidedurl' => $this->guided($p),
            'expert' => $this->expert($p),
            'sources' => $from,
        ];
    }

    /**
     * Fix it for me of a plan: the problems it names that are still open and fixable now. Problems in courses go through
     * the bulk preview; one problem elsewhere through its own preview. Both preview, confirm and keep an undo.
     *
     * @param array $p The plan.
     * @return array|null label, bulk, courses, findings, findingid
     */
    private function fix(array $p): ?array {
        global $DB;
        if (empty($p['fix']) || !has_capability('local/chronifycompliance:applyfix', \context_system::instance())) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $p['fix']), SQL_PARAMS_NAMED);
        $records = $DB->get_records_select(
            \local_chronifycompliance\local\finding_store::TABLE,
            "id {$insql} AND status = :open AND fixable = 1",
            $params + ['open' => \local_chronifycompliance\check\finding::STATUS_OPEN],
            'id',
            'id, courseid, checkid'
        );
        $scope = scope::for_user();
        $bulk = true;
        $courses = [];
        foreach ($records as $id => $r) {
            $r->courseid = (int) $r->courseid;
            $check = \local_chronifycompliance\check\check_registry::get_check($r->checkid);
            $mine = $r->courseid === (int) SITEID ? $scope->site : $scope->allows_course($r->courseid);
            if (!$check || !$mine) {
                unset($records[$id]);
                continue;
            }
            $packs = \local_chronifycompliance\fix\bulk_fixer::PACKS;
            if ($r->courseid === (int) SITEID || !in_array($check->get_pack(), $packs, true)) {
                $bulk = false;
            }
            $courses[$r->courseid] = true;
        }
        if (!$records || (!$bulk && count($records) > 1)) {
            return null;
        }
        $n = count($courses);
        return [
            'label' => $bulk ? get_string($n === 1 ? 'ai:plan:fix:one' : 'ai:plan:fix', self::C, $n)
                : get_string('dashboard:fixforme', self::C),
            'bulk' => $bulk,
            'courses' => implode(',', array_keys($courses)),
            'findings' => implode(',', array_keys($records)),
            'findingid' => (int) array_key_first($records),
        ];
    }

    /**
     * Guided fix of the plan's problem, when it has one and it is still open.
     *
     * @param array $p
     * @return string|null
     */
    private function guided(array $p): ?string {
        if (empty($p['finding']) || !has_capability('local/chronifycompliance:applyfix', \context_system::instance())) {
            return null;
        }
        $f = \local_chronifycompliance\local\finding_store::get((int) $p['finding'], IGNORE_MISSING);
        $check = $f ? \local_chronifycompliance\check\check_registry::get_check($f->checkid) : null;
        if (!$f || !$f->fixable || !$f->is_open() || !$check instanceof \local_chronifycompliance\check\guided_fix) {
            return null;
        }
        return (new \moodle_url('/local/chronifycompliance/guided.php', ['id' => $f->id]))->out(false);
    }

    /**
     * Ask an expert about the plan's problem: the Fix it for me panel on its expert view.
     *
     * @param array $p
     * @return array|null Context of the fix_for_me template.
     */
    private function expert(array $p): ?array {
        if (empty($p['finding'])) {
            return null;
        }
        $f = \local_chronifycompliance\local\finding_store::get((int) $p['finding'], IGNORE_MISSING);
        if (!$f || !$f->is_open()) {
            return null;
        }
        return finding_exporter::fix_for_me(get_string('ai:plan:expert', self::C), (int) $f->id, 'lcc-tp-btn lcc-chat-planbtn')
            + ['view' => 'expert'];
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
