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
 * Claude, through the Anthropic Messages API with the administrator's own key and its built in tool use.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class anthropic extends connection {
    /** @var string Address of the API. */
    public const URL = 'https://api.anthropic.com/v1/';
    /** @var string API version sent with every request. */
    public const VERSION = '2023-06-01';
    /** @var string Model when none is chosen. */
    public const DEFAULT_MODEL = 'claude-sonnet-5-5';

    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return self::ANTHROPIC;
    }

    /**
     * Model, the default when none is chosen.
     *
     * @return string
     */
    public function model(): string {
        return $this->model !== '' ? $this->model : self::DEFAULT_MODEL;
    }

    /**
     * Headers of every request.
     *
     * @return string[]
     */
    private function headers(): array {
        return ['x-api-key: ' . $this->apikey, 'anthropic-version: ' . self::VERSION];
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
        $out = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $out[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => (string) $m['text']]]];
            } else if ($m['role'] === 'assistant') {
                $content = [];
                if ((string) ($m['text'] ?? '') !== '') {
                    $content[] = ['type' => 'text', 'text' => (string) $m['text']];
                }
                foreach ($m['calls'] ?? [] as $call) {
                    $content[] = ['type' => 'tool_use', 'id' => $call['id'], 'name' => $call['name'],
                        'input' => (object) $call['args']];
                }
                $out[] = ['role' => 'assistant', 'content' => $content];
            } else if ($m['role'] === 'tool') {
                $content = [];
                foreach ($m['results'] as $result) {
                    $content[] = ['type' => 'tool_result', 'tool_use_id' => $result['id'],
                        'content' => (string) $result['content']];
                }
                $out[] = ['role' => 'user', 'content' => $content];
            }
        }
        $body = ['model' => $this->model(), 'max_tokens' => $maxtokens, 'system' => $system, 'messages' => $out];
        if ($tools) {
            $body['tools'] = $tools;
            if ($this->answernow) {
                $body['tool_choice'] = ['type' => 'none'];
            }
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
        foreach ((array) ($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $r->text .= ($r->text === '' ? '' : "\n") . (string) $block['text'];
            } else if (($block['type'] ?? '') === 'tool_use') {
                $r->calls[] = ['id' => (string) $block['id'], 'name' => (string) $block['name'],
                    'args' => (array) ($block['input'] ?? [])];
            }
        }
        $r->stop = match ($data['stop_reason'] ?? '') {
            'tool_use' => reply::TOOLS,
            'max_tokens' => reply::MAX,
            default => reply::END,
        };
        $r->tokensin = (int) ($data['usage']['input_tokens'] ?? 0);
        $r->tokensout = (int) ($data['usage']['output_tokens'] ?? 0);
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
        [$data, , $error] = $this->post(self::URL . 'messages', $this->headers(), $this->body(
            $system,
            $messages,
            $tools,
            $maxtokens
        ));
        return $error !== '' || !$data ? reply::failed($error ?: 'No answer.') : self::read($data);
    }

    /**
     * Models for the Model list: the plugin's default first (it is the one recommended), then the others as listed.
     * The newest model is often the most expensive one, so it is never put first.
     *
     * @return string[]
     */
    public function chat_models(): array {
        $ids = array_values(array_filter($this->models(), fn($id) => str_starts_with($id, 'claude-')));
        if (in_array(self::DEFAULT_MODEL, $ids, true)) {
            $ids = array_merge([self::DEFAULT_MODEL], array_values(array_diff($ids, [self::DEFAULT_MODEL])));
        }
        return array_slice($ids, 0, 40);
    }

    /**
     * Models the key can use.
     *
     * @return string[]
     */
    public function models(): array {
        [$data] = $this->get(self::URL . 'models?limit=100', $this->headers());
        return array_values(array_filter(array_map(fn($m) => (string) ($m['id'] ?? ''), (array) ($data['data'] ?? []))));
    }
}
