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

namespace local_chronifycompliance\ai;

/**
 * Chats with Chronify: a question goes to the connected AI with the asker's tools; the tools run here, within the
 * asker's scope; the final reply becomes an answer drawn from the tools' own results. Kept for the days set on
 * Connect AI.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chat {
    /** @var string Chats. */
    public const CONV = 'local_chronifycompliance_aiconv';
    /** @var string Messages. */
    public const MSG = 'local_chronifycompliance_aimsg';
    /** @var int Rounds of tool calls before Chronify must answer. */
    public const MAX_ROUNDS = 6;
    /** @var int Seconds of reading before Chronify is asked to answer with what it has. */
    public const BUDGET = 75;
    /** @var int Seconds an answer may take in all, reading and writing. */
    public const DEADLINE = 150;
    /** @var int Most tokens of one reply. */
    public const MAX_TOKENS = 8000;
    /** @var int Earlier messages of the chat sent with a question. */
    public const HISTORY = 6;
    /** @var int Most characters of one tool result sent to the model. */
    public const RESULT_CHARS = 16000;
    /** @var int Most characters of a question. */
    public const MAX_QUESTION = 1000;
    /** @var string Answered. */
    public const OK = 'ok';
    /** @var string Not answered: AI is off or the person may not ask. */
    public const OFF = 'off';
    /** @var string Not answered: a limit was reached. */
    public const LIMIT = 'limit';
    /** @var string Not answered: the connection failed. */
    public const ERROR = 'error';
    /** @var string[] Tools whose call waits for the person's permission. */
    public const ASKS = ['prepared_read', 'propose_query'];
    /** @var string Token of the page waiting for this answer, to tell it what Chronify is doing. */
    public static string $progress = '';
    /** @var string Waits for the person to allow a prepared read. */
    public const PERMISSION = 'permission';
    /** @var string The person allowed the read. */
    public const ALLOWED = 'allowed';
    /** @var string The person chose Not now. */
    public const DECLINED = 'declined';
    /** @var string The person asked something else instead. */
    public const SKIPPED = 'skipped';
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Ask a question in a chat, or in a new one.
     *
     * @param int|null $convid Null for a new chat.
     * @param string $question
     * @param context $context The asker.
     * @param array|null $start A chat started from a problem (see explain()) or the weekly briefing: title, origin, focus,
     *     explain, kind.
     * @return array conv (id), message (id of the answer), status.
     */
    public static function ask(?int $convid, string $question, context $context, ?array $start = null): array {
        global $DB;
        $question = \core_text::substr(trim($question), 0, self::MAX_QUESTION);
        if ($question === '') {
            throw new \moodle_exception('ai:chat:empty', self::C);
        }
        $now = $context->now;
        if ($convid) {
            $conv = self::conversation($convid, $context->userid);
        } else {
            $conv = (object) ['userid' => $context->userid,
                'title' => \core_text::substr($start['title'] ?? $question, 0, 80), 'kind' => $start['kind'] ?? null,
                'timecreated' => $now, 'timemodified' => $now];
            $conv->id = $DB->insert_record(self::CONV, $conv);
        }
        $history = self::history((int) $conv->id);
        $focus = $start['focus'] ?? '';
        if ($convid && !$start) {
            // A follow-up in a chat started from a problem keeps that problem in view.
            $first = self::messages((int) $conv->id)[0] ?? null;
            $focus = (string) ($first->blocks['focus'] ?? '');
        }
        $userblocks = $start ? ['origin' => $start['origin'], 'focus' => $focus, 'explain' => $start['explain'] ?? null] : null;
        self::store((int) $conv->id, $context->userid, 'user', $question, $userblocks, null, self::OK, $now);
        $DB->set_field(self::CONV, 'timemodified', $now, ['id' => $conv->id]);

        $status = self::OK;
        if (!settings::can_ask($context->userid)) {
            $status = self::OFF;
        } else if (usage::limit_reached($context->userid, $now)) {
            $status = self::LIMIT;
        }
        $connection = $status === self::OK ? connection::for_site() : null;
        if ($status !== self::OK || !$connection) {
            $status = $status === self::OK ? self::OFF : $status;
            $key = $status === self::LIMIT ? 'ai:chat:limit:' . usage::limit_reached($context->userid, $now) : 'ai:chat:off';
            $id = self::store((int) $conv->id, $context->userid, 'assistant', get_string($key, self::C), null, null, $status, $now);
            return ['conv' => (int) $conv->id, 'message' => $id, 'status' => $status];
        }

        // A question in a chat that waits for a read goes on without it.
        $DB->set_field(self::MSG, 'status', self::SKIPPED, ['convid' => $conv->id, 'status' => self::PERMISSION]);
        $state = ['messages' => array_merge($history, [['role' => 'user', 'text' => $question]]), 'results' => [],
            'round' => 0, 'tokensin' => 0, 'tokensout' => 0, 'live' => []];
        return self::proceed($conv, $context, $connection, $question, $focus, $state, $now);
    }

    /**
     * Run the model from a state and keep what comes of it: an answer, an error, or a card asking for a read.
     *
     * @param \stdClass $conv
     * @param context $context
     * @param connection $connection
     * @param string $question
     * @param string $focus
     * @param array $state messages, results (kept), round, tokensin, tokensout, live (what the person chose for reads)
     * @param int $now
     * @return array conv, message, status
     */
    private static function proceed(
        \stdClass $conv,
        context $context,
        connection $connection,
        string $question,
        string $focus,
        array $state,
        int $now
    ): array {
        $out = self::run_state($connection, $state, $context, $focus);
        $results = array_map(fn($r) => $r + ['result' => result::restore($r['stored'])], $out['results']);
        $names = array_values(array_unique(array_column($results, 'name')));
        $log = ['userid' => $context->userid, 'provider' => $connection->id(), 'model' => $connection->model(),
            'question' => $question, 'tools' => array_column($results, 'name'), 'tokensin' => $out['tokensin'],
            'tokensout' => $out['tokensout'], 'names' => $context->sendnames, 'livereads' => count($out['live']),
            'livestate' => $out['live'] ? implode('; ', $out['live']) : null];
        if ($out['error'] !== '') {
            usage::record($log + ['status' => self::ERROR, 'error' => $out['error']], $now);
            $id = self::store(
                (int) $conv->id,
                $context->userid,
                'assistant',
                get_string('ai:chat:errorwhy', self::C, \core_text::substr($out['error'], 0, 300)),
                ['error' => $out['error']],
                $names,
                self::ERROR,
                $now
            );
            return ['conv' => (int) $conv->id, 'message' => $id, 'status' => self::ERROR];
        }
        if ($out['pending']) {
            // The answer waits on a card; the model's words before it are checked like any answer.
            [$text] = answer::check(trim(strip_tags($out['text'])), answer::allowed($results, $question));
            $blocks = ['permission' => $out['pending']['card'], 'pending' => $out['pending']['call'],
                'state' => ['messages' => $out['messages'], 'results' => $out['results'], 'round' => $out['round'],
                    'tokensin' => $out['tokensin'], 'tokensout' => $out['tokensout'], 'live' => $out['live'],
                    'partial' => $out['partial'], 'aliases' => $context->aliases(), 'refused' => $out['refused']],
                'question' => $question, 'focus' => $focus];
            $id = self::store((int) $conv->id, $context->userid, 'assistant', $text !== '' ? $text
                : get_string('ai:read:intro', self::C), $blocks, $names, self::PERMISSION, $now);
            return ['conv' => (int) $conv->id, 'message' => $id, 'status' => self::PERMISSION];
        }
        $answer = answer::build($out['text'], $results, $question);
        $answer['aliases'] = array_flip($context->aliases());
        $answer['prompt'] = prompt::VERSION;
        $answer['refused'] = array_values(array_unique($out['refused']));
        usage::record($log + ['dropped' => $answer['dropped']], $now);
        $id = self::store((int) $conv->id, $context->userid, 'assistant', $answer['text'], $answer, $names, self::OK, $now);
        return ['conv' => (int) $conv->id, 'message' => $id, 'status' => self::OK];
    }

    /**
     * The person's choice on a read card: Allow once reads and goes on; Not now goes on without it.
     *
     * @param int $messageid The card.
     * @param bool $allow
     * @param context $context
     * @return array See ask().
     * @throws \moodle_exception When the card is not theirs or already answered.
     */
    public static function resume(int $messageid, bool $allow, context $context): array {
        global $DB;
        $m = $DB->get_record(self::MSG, ['id' => $messageid, 'userid' => $context->userid, 'status' => self::PERMISSION]);
        if (!$m) {
            throw new \moodle_exception('ai:read:gone', self::C);
        }
        $conv = self::conversation((int) $m->convid, $context->userid);
        $b = (array) json_decode((string) $m->blocks, true);
        $now = $context->now;
        $state = $b['state'];
        $context->remember((array) ($state['aliases'] ?? []));
        $call = $b['pending'];
        $title = (string) $b['permission']['title'];
        $isquery = ($b['permission']['kind'] ?? 'read') === 'query';
        $read = $isquery ? null : reads\reads::get((string) ($call['args']['read'] ?? ''));
        if ($allow && $isquery && !has_capability(query::CAPABILITY, \context_system::instance(), $context->userid)) {
            throw new \required_capability_exception(\context_system::instance(), query::CAPABILITY, 'nopermissions', '');
        }
        if ($allow && ($read || $isquery)) {
            $result = $isquery ? query::run((string) $b['permission']['query'], $call['args'], $context)
                : $read->run($read->check($call['args'], $context), $context);
            $choice = get_string('ai:read:log:allowed', self::C, (object) ['title' => $title, 'rows' => count($result->rows)]);
            $b['permission']['rows'] = count($result->rows);
        } else {
            $result = result::error('The person chose Not now. Answer as well as you can without this read, and say what ' .
                'you could not check.');
            $choice = get_string('ai:read:log:notnow', self::C, $title);
        }
        $b['permission']['choice'] = $allow ? 'allowed' : 'notnow';
        // The card keeps what the person chose; the paused chat goes on in the answer.
        $keep = $b;
        unset($keep['state']);
        $DB->update_record(self::MSG, (object) ['id' => $m->id, 'status' => $allow ? self::ALLOWED : self::DECLINED,
            'blocks' => json_encode($keep, JSON_UNESCAPED_UNICODE)]);
        $DB->set_field(self::CONV, 'timemodified', $now, ['id' => $conv->id]);

        $state['results'][$call['id']] = ['name' => $call['name'], 'args' => $call['args'], 'stored' => $result->store()];
        $partial = (array) ($state['partial'] ?? []);
        $partial[] = ['id' => $call['id'], 'name' => $call['name'], 'content' => self::content($result)];
        $state['messages'][] = ['role' => 'tool', 'results' => $partial];
        $state['round']++;
        $state['live'][] = $choice;
        $connection = connection::for_site();
        if (!$connection || !settings::can_ask($context->userid)) {
            $id = self::store(
                (int) $conv->id,
                $context->userid,
                'assistant',
                get_string('ai:chat:off', self::C),
                null,
                null,
                self::OFF,
                $now
            );
            return ['conv' => (int) $conv->id, 'message' => $id, 'status' => self::OFF];
        }
        return self::proceed($conv, $context, $connection, (string) $b['question'], (string) ($b['focus'] ?? ''), $state, $now);
    }

    /**
     * A tool result as the model reads it.
     *
     * @param result $result
     * @return string
     */
    private static function content(result $result): string {
        $json = json_encode($result->to_array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::RESULT_CHARS) {
            $json = substr($json, 0, self::RESULT_CHARS) . '... (cut: ask for fewer rows with limit and page)';
        }
        return $json;
    }

    /**
     * Start a chat from a problem or from a section's critical problems: Explain and fix.
     *
     * @param int $findingid A problem, or 0.
     * @param string $section A section (completion, security) for its critical problems, or ''.
     * @param context $context The asker.
     * @return array See ask().
     * @throws \moodle_exception When the problem is not there or not theirs to see.
     */
    public static function explain(int $findingid, string $section, context $context): array {
        return self::ask(null, get_string(
            $findingid ? 'ai:explain:question' : 'ai:explain:question:section',
            self::C
        ), $context, self::start($findingid, $section, $context));
    }

    /**
     * Title, origin and instructions of a chat started from a problem.
     *
     * @param int $findingid
     * @param string $section
     * @param context $context
     * @return array title, origin, focus, explain (finding, check, section)
     */
    public static function start(int $findingid, string $section, context $context): array {
        global $DB;
        if ($findingid) {
            $f = \local_chronifycompliance\local\finding_store::get($findingid, IGNORE_MISSING);
            $check = $f ? \local_chronifycompliance\check\check_registry::get_check($f->checkid) : null;
            $visible = $f && ($f->courseid === SITEID ? $context->scope->site : $context->scope->allows_course($f->courseid));
            if (!$check || !$visible) {
                throw new \moodle_exception('ai:unavailable', self::C);
            }
            $sectionkey = \local_chronifycompliance\local\sections::section_of_pack($check->get_pack()) ?? 'completion';
            $course = $f->courseid === SITEID ? 'the site'
                : 'course ' . $f->courseid . ' (' . $DB->get_field('course', 'fullname', ['id' => $f->courseid]) . ')';
            return [
                'title' => $check->get_name(),
                'origin' => get_string('ai:explain:origin', self::C, ['section' => get_string('nav:' . $sectionkey, self::C),
                    'name' => $check->get_name()]),
                'focus' => "The person opened Explain and fix on the problem with finding id {$f->id} (check {$f->checkid}, in " .
                    "{$course}). Call finding_detail with finding {$f->id}, and list_findings with check {$f->checkid} to " .
                    "see every course with this problem. Then reply with a plan, in the order to work in.",
                'explain' => ['finding' => (int) $f->id, 'check' => $f->checkid, 'section' => $sectionkey],
            ];
        }
        $packs = \local_chronifycompliance\local\sections::PACKS[$section] ?? null;
        if (!$packs || !$context->scope->site) {
            throw new \moodle_exception('ai:unavailable', self::C);
        }
        $name = get_string('nav:' . $section, self::C);
        return [
            'title' => get_string('ai:explain:title:section', self::C, $name),
            'origin' => get_string('ai:explain:origin:section', self::C, $name),
            'focus' => 'The person asked to explain every critical problem in the ' . $name . ' section (parts ' .
                implode(', ', $packs) . ') and the order to fix them. Call list_findings with severity critical for each ' .
                'part, then finding_detail for the problems that give most points back. Then reply with one plan for the ' .
                'whole section.',
            'explain' => ['finding' => 0, 'check' => '', 'section' => $section],
        ];
    }

    /**
     * Send the question and run the tools the model calls, until it answers.
     *
     * @param connection $connection
     * @param array $history Earlier messages.
     * @param string $question
     * @param context $context
     * @param string $focus What the chat was started from, added to the instructions.
     * @return array [final text, results (call id => name, args, result), tokens in, tokens out, error]
     */
    public static function run(
        connection $connection,
        array $history,
        string $question,
        context $context,
        string $focus = ''
    ): array {
        $out = self::run_state($connection, ['messages' => array_merge($history, [['role' => 'user', 'text' => $question]]),
            'results' => [], 'round' => 0, 'tokensin' => 0, 'tokensout' => 0, 'live' => []], $context, $focus);
        $results = array_map(fn($r) => $r + ['result' => result::restore($r['stored'])], $out['results']);
        return [$out['text'], $results, $out['tokensin'], $out['tokensout'], $out['error']];
    }

    /**
     * Run the tools the model calls from a state, until it answers, errs, or asks for a prepared read, which pauses the
     * chat until the person allows it.
     *
     * @param connection $connection
     * @param array $state messages, results (call id => name, args, stored), round, tokensin, tokensout, live
     * @param context $context
     * @param string $focus
     * @return array text, results, tokensin, tokensout, error, pending (card and call, or null), messages, partial (tool
     *     results of the round so far), round, live
     */
    private static function run_state(connection $connection, array $state, context $context, string $focus): array {
        $system = prompt::system($context) . ($focus !== '' ? "\n\nThis chat: " . $focus : '');
        $tools = toolbox::definitions($context);
        $messages = $state['messages'];
        $results = $state['results'];
        $tokensin = (int) $state['tokensin'];
        $tokensout = (int) $state['tokensout'];
        $refused = (array) ($state['refused'] ?? []);
        $done = function (
            $text,
            $error = '',
            $pending = null,
            $partial = [],
            $round = 0
        ) use (
            &$results,
            &$messages,
            &$tokensin,
            &$tokensout,
            &$refused,
            $state
        ): array {
            return ['text' => $text, 'results' => $results, 'tokensin' => $tokensin, 'tokensout' => $tokensout,
                'error' => $error, 'pending' => $pending, 'messages' => $messages, 'partial' => $partial, 'round' => $round,
                'live' => $state['live'], 'refused' => $refused];
        };
        $start = time();
        $connection->deadline = $start + self::DEADLINE;
        for ($round = (int) $state['round']; $round <= self::MAX_ROUNDS; $round++) {
            // The last round, or a round after the time to read is used up, has no tools: the model answers with what it has.
            $last = $round === self::MAX_ROUNDS || time() - $start >= self::BUDGET;
            self::note($context->userid, $last && $round > (int) $state['round'] ? get_string('ai:progress:writing', self::C)
                : ($round === (int) $state['round'] ? get_string('ai:progress:asking', self::C)
                : get_string('ai:progress:thinking', self::C, $round)));
            $connection->answernow = $last;
            $reply = $connection->send($system, $messages, $tools, self::MAX_TOKENS);
            if ($reply->stop === reply::MAX && !$reply->calls && trim($reply->text) === '') {
                // The model used its room thinking before it wrote anything: once more with twice the room.
                $tokensin += $reply->tokensin;
                $tokensout += $reply->tokensout;
                $reply = $connection->send($system, $messages, $tools, self::MAX_TOKENS * 2);
            }
            $tokensin += $reply->tokensin;
            $tokensout += $reply->tokensout;
            if ($reply->stop === reply::ERROR) {
                $minutes = intdiv(self::DEADLINE, 60) . ':' . sprintf('%02d', self::DEADLINE % 60);
                return $done('', $reply->error === connection::TOOSLOW
                    ? get_string('ai:chat:tooslow', self::C, $minutes) : $reply->error);
            }
            if (!$reply->calls || $last) {
                if (trim($reply->text) === '') {
                    // Nothing came back to show: say so rather than leave an empty answer.
                    return $done('', $reply->stop === reply::MAX ? 'The answer was cut off before it started.'
                        : 'No answer came back.');
                }
                return $done($reply->text);
            }
            $messages[] = $reply->message();
            $out = [];
            $pending = null;
            foreach ($reply->calls as $call) {
                if (in_array($call['name'], self::ASKS, true)) {
                    $card = $pending ? 'Ask for one read at a time.' : self::card($call['name'], $call['args'], $context);
                    if (is_array($card) && isset($card['refused'])) {
                        // The person never sees a query the plugin refused; the answer says one was.
                        $refused[] = $card['refused'];
                        $card = 'Refused by the plugin: ' . $card['refused'] . '. Go on without it.';
                    }
                    if (is_array($card)) {
                        $pending = ['card' => $card, 'call' => ['id' => $call['id'], 'name' => $call['name'],
                            'args' => $card['args']]];
                        continue;
                    }
                    $result = result::error($card);
                } else {
                    self::note($context->userid, get_string('ai:progress:reading', self::C, str_replace('_', ' ', $call['name'])));
                    $result = toolbox::call($call['name'], $call['args'], $context);
                }
                $results[$call['id']] = ['name' => $call['name'], 'args' => $call['args'], 'stored' => $result->store()];
                $out[] = ['id' => $call['id'], 'name' => $call['name'], 'content' => self::content($result)];
            }
            if ($pending) {
                return $done($reply->text, '', $pending, $out, $round);
            }
            $messages[] = ['role' => 'tool', 'results' => $out];
        }
        return $done('', 'No answer.');
    }

    /**
     * Tell the waiting page what Chronify is doing now.
     *
     * @param int $userid
     * @param string $text
     */
    public static function note(int $userid, string $text): void {
        if (self::$progress === '') {
            return;
        }
        \cache::make(self::C, 'aiprogress')->set($userid . '_' . self::$progress, ['text' => $text, 'time' => time()]);
    }

    /**
     * What a chat is doing now, for the page waiting for it.
     *
     * @param int $userid
     * @param string $token
     * @return array|null text and time, or null before it starts
     */
    public static function progress(int $userid, string $token): ?array {
        $value = \cache::make(self::C, 'aiprogress')->get($userid . '_' . clean_param($token, PARAM_ALPHANUM));
        return is_array($value) ? $value : null;
    }

    /**
     * The card of a prepared read or a query the model asks for: what it reads and about how many rows; or what is wrong
     * with it.
     *
     * @param string $name prepared_read or propose_query
     * @param array $args As the model sent them.
     * @param context $context
     * @return array|string Card (title, why, rows, read, args), or the reason it cannot be asked for.
     */
    private static function card(string $name, array $args, context $context): array|string {
        if ($name === 'propose_query') {
            return self::query_card($args, $context);
        }
        $tool = toolbox::all()['prepared_read'];
        if (!$tool->allowed($context)) {
            return 'Not available to this person.';
        }
        $clean = toolbox::clean($tool, $args);
        if (is_string($clean)) {
            return $clean;
        }
        $read = reads\reads::get((string) $clean['read']);
        if (!$read) {
            return 'No such read.';
        }
        try {
            $checked = $read->check($clean, $context);
            return ['kind' => 'read', 'title' => $read->title($checked, $context), 'why' => $read->why(),
                'rows' => min(reads\read::MAX_ROWS, $read->estimate($checked, $context)), 'read' => $read->id(),
                'args' => $clean];
        } catch (unavailable $e) {
            return 'Not available to this person: the course or person is outside what they may see.';
        } catch (\invalid_parameter_exception $e) {
            return $e->getMessage();
        }
    }

    /**
     * The card of a query Chronify wrote, after the plugin checked it; or why it cannot be asked for.
     *
     * @param array $args question, explain, sql, course, person, from, to, as the model sent them
     * @param context $context
     * @return array|string Card (kind, title, why, query, tables, args), refused (the reason), or what is wrong.
     */
    private static function query_card(array $args, context $context): array|string {
        if (!toolbox::all()['propose_query']->allowed($context)) {
            return 'Not available to this person.';
        }
        $words = fn($v, $max) => \core_text::substr(trim(strip_tags((string) $v)), 0, $max);
        $sql = trim((string) ($args['sql'] ?? ''));
        $question = $words($args['question'] ?? '', 200);
        $course = (int) ($args['course'] ?? 0);
        if ($sql === '' || $question === '' || !$course) {
            return 'Missing question, sql or course.';
        }
        [$ok, $why, $tables] = query::check($sql);
        if (!$ok) {
            return ['refused' => $why];
        }
        try {
            $context->course($course);
            $clean = ['courseid' => $course, 'person' => 0, 'from' => 0, 'to' => $context->now];
            if (!empty($args['person'])) {
                $clean['person'] = (int) $context->person((int) $args['person'])->id;
            }
            foreach (['from', 'to'] as $key) {
                if (!empty($args[$key])) {
                    $time = strtotime((string) $args[$key] . ($key === 'to' ? ' 23:59:59' : ' 00:00:00'));
                    if ($time === false) {
                        return $key . ' must be a date like 2026-11-01.';
                    }
                    $clean[$key] = $time;
                }
            }
        } catch (unavailable $e) {
            return 'Not available to this person: the course or person is outside what they may see.';
        }
        return ['kind' => 'query', 'title' => $question, 'why' => $words($args['explain'] ?? '', 400), 'query' => $sql,
            'tables' => $tables, 'rows' => query::MAX_ROWS, 'args' => $clean];
    }

    /**
     * A chat of the person.
     *
     * @param int $convid
     * @param int $userid
     * @return \stdClass
     * @throws \moodle_exception When it is not theirs.
     */
    public static function conversation(int $convid, int $userid): \stdClass {
        global $DB;
        $conv = $DB->get_record(self::CONV, ['id' => $convid, 'userid' => $userid]);
        if (!$conv) {
            throw new \moodle_exception('ai:chat:notfound', self::C);
        }
        return $conv;
    }

    /**
     * Store a message.
     *
     * @param int $convid
     * @param int $userid
     * @param string $role
     * @param string $text
     * @param array|null $blocks
     * @param array|null $toolnames
     * @param string $status
     * @param int $now
     * @return int
     */
    private static function store(
        int $convid,
        int $userid,
        string $role,
        string $text,
        ?array $blocks,
        ?array $toolnames,
        string $status,
        int $now
    ): int {
        global $DB;
        return (int) $DB->insert_record(self::MSG, (object) ['convid' => $convid, 'userid' => $userid, 'role' => $role,
            'text' => $text, 'blocks' => $blocks === null ? null : json_encode($blocks, JSON_UNESCAPED_UNICODE),
            'toolnames' => $toolnames ? \core_text::substr(implode(',', $toolnames), 0, 1333) : null,
            'status' => $status, 'timecreated' => $now]);
    }

    /**
     * Earlier messages of a chat, as sent with the next question: what was asked and answered, with the title of any
     * report shown.
     *
     * @param int $convid
     * @return array
     */
    public static function history(int $convid): array {
        $out = [];
        foreach (array_slice(self::messages($convid), -self::HISTORY) as $m) {
            if ($m->role === 'user') {
                $out[] = ['role' => 'user', 'text' => (string) $m->text];
            } else if ($m->status === self::OK) {
                $text = (string) $m->text;
                if (!empty($m->blocks['report']['title'])) {
                    $text .= ' (Showed the report: ' . $m->blocks['report']['title'] . '.)';
                }
                if (!empty($m->blocks['plan']['title'])) {
                    $text .= ' (Showed the fix plan: ' . $m->blocks['plan']['title'] . ': ' .
                        implode(' ', $m->blocks['plan']['steps']) . ')';
                }
                $out[] = ['role' => 'assistant', 'text' => $text, 'calls' => []];
            }
        }
        // A chat sent to the model starts with the person.
        while ($out && $out[0]['role'] !== 'user') {
            array_shift($out);
        }
        return $out;
    }

    /**
     * Messages of a chat, oldest first, with blocks decoded.
     *
     * @param int $convid
     * @return \stdClass[]
     */
    public static function messages(int $convid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records(self::MSG, ['convid' => $convid], 'id') as $m) {
            $m->blocks = $m->blocks === null ? null : (array) json_decode((string) $m->blocks, true);
            $out[] = $m;
        }
        return $out;
    }

    /**
     * The person's chats, newest first.
     *
     * @param int $userid
     * @param int $limit
     * @return \stdClass[]
     */
    public static function conversations(int $userid, int $limit = 50): array {
        global $DB;
        return array_values($DB->get_records(self::CONV, ['userid' => $userid], 'timemodified DESC, id DESC', '*', 0, $limit));
    }

    /**
     * Delete a chat of the person.
     *
     * @param int $convid
     * @param int $userid
     */
    public static function delete(int $convid, int $userid): void {
        global $DB;
        $conv = self::conversation($convid, $userid);
        $DB->delete_records(self::MSG, ['convid' => $conv->id]);
        $DB->delete_records(self::CONV, ['id' => $conv->id]);
    }

    /**
     * Forget chats not used for the days set on Connect AI.
     *
     * @param int $now
     * @return int Chats removed.
     */
    public static function cleanup(int $now): int {
        global $DB;
        $before = $now - (int) settings::get('aikeepdays') * DAYSECS;
        $ids = $DB->get_fieldset_select(self::CONV, 'id', 'timemodified < :before', ['before' => $before]);
        foreach (array_chunk($ids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select(self::MSG, "convid {$insql}", $params);
            $DB->delete_records_select(self::CONV, "id {$insql}", $params);
        }
        return count($ids);
    }
}
