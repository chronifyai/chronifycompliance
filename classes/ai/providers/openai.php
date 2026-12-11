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

namespace local_chronifycompliance\ai\providers;

use local_chronifycompliance\ai\connection;
use local_chronifycompliance\ai\reply;

/**
 * OpenAI, through the Chat Completions API with the administrator's own key and its function calling.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class openai extends connection {
    /** @var string Address of the API. */
    public const URL = 'https://api.openai.com/v1/';
    /** @var int Completion tokens a reply may use, thinking included. */
    public const REASONING_TOKENS = 8000;
    /** @var string Reasoning effort asked for: low first, none where tools need it, '' for models without the setting. */
    private string $effort = 'low';

    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return self::OPENAI;
    }

    /**
     * Headers of every request.
     *
     * @return string[]
     */
    private function headers(): array {
        return ['Authorization: Bearer ' . $this->apikey];
    }

    /**
     * The request body for a conversation.
     *
     * @param string $system
     * @param array $messages
     * @param array $tools
     * @param int $maxtokens
     * @return array
     */
    public function body(string $system, array $messages, array $tools, int $maxtokens): array {
        $out = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $out[] = ['role' => 'user', 'content' => (string) $m['text']];
            } else if ($m['role'] === 'assistant') {
                $message = ['role' => 'assistant', 'content' => (string) ($m['text'] ?? '')];
                foreach ($m['calls'] ?? [] as $call) {
                    $message['tool_calls'][] = ['id' => $call['id'], 'type' => 'function',
                        'function' => ['name' => $call['name'], 'arguments' => json_encode((object) $call['args'])]];
                }
                $out[] = $message;
            } else if ($m['role'] === 'tool') {
                foreach ($m['results'] as $result) {
                    $out[] = ['role' => 'tool', 'tool_call_id' => $result['id'], 'content' => (string) $result['content']];
                }
            }
        }
        // Reasoning models count their thinking in the completion tokens: room for it, and little of it, so answers
        // come back quickly and are never cut off before they start.
        $body = ['model' => $this->model(), 'max_completion_tokens' => max($maxtokens, self::REASONING_TOKENS),
            'messages' => $out];
        if ($this->effort !== '') {
            $body['reasoning_effort'] = $this->effort;
        }
        foreach ($tools as $tool) {
            $body['tools'][] = ['type' => 'function', 'function' => ['name' => $tool['name'],
                'description' => $tool['description'], 'parameters' => $tool['input_schema']]];
        }
        return $body;
    }

    /**
     * Read an answer of the API.
     *
     * @param array $data
     * @return reply
     */
    public static function read(array $data): reply {
        $r = new reply();
        $choice = $data['choices'][0] ?? [];
        $r->text = (string) ($choice['message']['content'] ?? '');
        foreach ((array) ($choice['message']['tool_calls'] ?? []) as $call) {
            $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
            $r->calls[] = ['id' => (string) $call['id'], 'name' => (string) ($call['function']['name'] ?? ''),
                'args' => is_array($args) ? $args : []];
        }
        $r->stop = match ($choice['finish_reason'] ?? '') {
            'tool_calls' => reply::TOOLS,
            'length' => reply::MAX,
            default => $r->calls ? reply::TOOLS : reply::END,
        };
        $r->tokensin = (int) ($data['usage']['prompt_tokens'] ?? 0);
        $r->tokensout = (int) ($data['usage']['completion_tokens'] ?? 0);
        return $r;
    }

    /**
     * Send.
     *
     * @param string $system
     * @param array $messages
     * @param array $tools
     * @param int $maxtokens
     * @return reply
     */
    public function send(string $system, array $messages, array $tools, int $maxtokens = 2000): reply {
        [$data, , $error] = $this->post(self::URL . 'chat/completions', $this->headers(), $this->body(
            $system,
            $messages,
            $tools,
            $maxtokens
        ));
        if ($error !== '' && $this->effort !== '' && stripos($error, 'reasoning_effort') !== false) {
            // Some models take tools only with no reasoning, others take no reasoning setting at all: ask again.
            $this->effort = ($this->effort === 'low' && stripos($error, "'none'") !== false) ? 'none' : '';
            return $this->send($system, $messages, $tools, $maxtokens);
        }
        return $error !== '' || !$data ? reply::failed($error ?: 'No answer.') : self::read($data);
    }

    /**
     * The model to use when none was chosen: the newest general GPT model the key can use, leaving out small, audio,
     * image, search and other special models when there is a general one.
     *
     * @param string[] $ids Models the key can use, newest first.
     * @return string|null
     */
    public static function pick(array $ids): ?string {
        $gpt = array_values(array_filter($ids, fn($id) => preg_match('/^gpt-\d/', $id)
            && !preg_match('/audio|realtime|image|tts|transcribe|search|embed|instruct|moderation|cyber|codex/', $id)));
        $general = array_values(array_filter($gpt, fn($id) => !preg_match('/mini|nano/', $id)));
        return $general[0] ?? $gpt[0] ?? null;
    }

    /**
     * The model to use with a key when none was chosen, asked from OpenAI.
     *
     * @param string $apikey
     * @return string|null Null when the key cannot list models.
     */
    public static function default_model(string $apikey): ?string {
        try {
            return self::pick((new self('', $apikey))->models());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Models the key can use, newest first.
     *
     * @return string[]
     */
    public function models(): array {
        [$data] = $this->get(self::URL . 'models', $this->headers());
        $models = (array) ($data['data'] ?? []);
        usort($models, fn($a, $b) => (int) ($b['created'] ?? 0) <=> (int) ($a['created'] ?? 0));
        return array_values(array_filter(array_map(fn($m) => (string) ($m['id'] ?? ''), $models)));
    }
}
