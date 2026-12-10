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
    /** @var int Most tokens of one reply. */
    public const MAX_TOKENS = 1500;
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
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Ask a question in a chat, or in a new one.
     *
     * @param int|null $convid Null for a new chat.
     * @param string $question
     * @param context $context The asker.
     * @return array conv (id), message (id of the answer), status.
     */
    public static function ask(?int $convid, string $question, context $context): array {
        global $DB;
        $question = \core_text::substr(trim($question), 0, self::MAX_QUESTION);
        if ($question === '') {
            throw new \moodle_exception('ai:chat:empty', self::C);
        }
        $now = $context->now;
        if ($convid) {
            $conv = self::conversation($convid, $context->userid);
        } else {
            $conv = (object) ['userid' => $context->userid, 'title' => \core_text::substr($question, 0, 80),
                'timecreated' => $now, 'timemodified' => $now];
            $conv->id = $DB->insert_record(self::CONV, $conv);
        }
        $history = self::history((int) $conv->id);
        self::store((int) $conv->id, $context->userid, 'user', $question, null, null, self::OK, $now);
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

        [$raw, $results, $tokensin, $tokensout, $error] = self::run($connection, $history, $question, $context);
        $names = array_values(array_unique(array_column($results, 'name')));
        if ($error !== '') {
            usage::record(['userid' => $context->userid, 'provider' => $connection->id(), 'model' => $connection->model(),
                'question' => $question, 'tools' => array_column($results, 'name'), 'tokensin' => $tokensin,
                'tokensout' => $tokensout, 'names' => $context->sendnames, 'status' => self::ERROR, 'error' => $error], $now);
            $id = self::store(
                (int) $conv->id,
                $context->userid,
                'assistant',
                get_string('ai:chat:error', self::C),
                null,
                $names,
                self::ERROR,
                $now
            );
            return ['conv' => (int) $conv->id, 'message' => $id, 'status' => self::ERROR];
        }
        $answer = answer::build($raw, $results, $question);
        $answer['aliases'] = array_flip($context->aliases());
        $answer['prompt'] = prompt::VERSION;
        usage::record(['userid' => $context->userid, 'provider' => $connection->id(), 'model' => $connection->model(),
            'question' => $question, 'tools' => array_column($results, 'name'), 'tokensin' => $tokensin,
            'tokensout' => $tokensout, 'dropped' => $answer['dropped'], 'names' => $context->sendnames], $now);
        $id = self::store((int) $conv->id, $context->userid, 'assistant', $answer['text'], $answer, $names, self::OK, $now);
        return ['conv' => (int) $conv->id, 'message' => $id, 'status' => self::OK];
    }

    /**
     * Send the question and run the tools the model calls, until it answers.
     *
     * @param connection $connection
     * @param array $history Earlier messages.
     * @param string $question
     * @param context $context
     * @return array [final text, results (call id => name, args, result), tokens in, tokens out, error]
     */
    public static function run(connection $connection, array $history, string $question, context $context): array {
        $system = prompt::system($context);
        $tools = toolbox::definitions($context);
        $messages = array_merge($history, [['role' => 'user', 'text' => $question]]);
        $results = [];
        $tokensin = 0;
        $tokensout = 0;
        for ($round = 0; $round <= self::MAX_ROUNDS; $round++) {
            // The last round has no tools, so the model must answer with what it has.
            $reply = $connection->send($system, $messages, $round < self::MAX_ROUNDS ? $tools : [], self::MAX_TOKENS);
            $tokensin += $reply->tokensin;
            $tokensout += $reply->tokensout;
            if ($reply->stop === reply::ERROR) {
                return ['', $results, $tokensin, $tokensout, $reply->error];
            }
            if (!$reply->calls || $round === self::MAX_ROUNDS) {
                return [$reply->text, $results, $tokensin, $tokensout, ''];
            }
            $messages[] = $reply->message();
            $out = [];
            foreach ($reply->calls as $call) {
                $result = toolbox::call($call['name'], $call['args'], $context);
                $results[$call['id']] = ['name' => $call['name'], 'args' => $call['args'], 'result' => $result];
                $json = json_encode($result->to_array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (strlen($json) > self::RESULT_CHARS) {
                    $json = substr($json, 0, self::RESULT_CHARS) . '... (cut: ask for fewer rows with limit and page)';
                }
                $out[] = ['id' => $call['id'], 'name' => $call['name'], 'content' => $json];
            }
            $messages[] = ['role' => 'tool', 'results' => $out];
        }
        return ['', $results, $tokensin, $tokensout, 'No answer.'];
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
