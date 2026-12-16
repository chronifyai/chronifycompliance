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
 * One of Moodle™'s AI providers, through its Generate text action.
 *
 * Moodle™'s providers take one prompt and give back text, without tool calling. So the conversation, the tools and
 * how to call them go in the prompt, and the model answers with a small JSON object: the tools to call, or the answer.
 * Moodle™ keeps its own record of each request, as for its other AI features.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moodle extends connection {
    /** @var string The action used. */
    private const ACTION = \core_ai\aiactions\generate_text::class;

    /**
     * Id.
     *
     * @return string
     */
    public function id(): string {
        return self::MOODLE;
    }

    /**
     * Whether a Moodle™ AI provider with Generate text is on.
     *
     * @return bool
     */
    public function ready(): bool {
        return class_exists(self::ACTION) && self::manager('is_action_available', self::ACTION)
            && (bool) self::provider_names();
    }

    /**
     * Calls the AI manager: statically in Moodle™ 4.5, on its instance from Moodle™ 5.0.
     *
     * @param string $method
     * @param mixed ...$args
     * @return mixed
     */
    private static function manager(string $method, ...$args) {
        if ((new \ReflectionMethod(\core_ai\manager::class, $method))->isStatic()) {
            return \core_ai\manager::$method(...$args);
        }
        return \core\di::get(\core_ai\manager::class)->$method(...$args);
    }

    /**
     * Names of the enabled providers that generate text.
     *
     * @return string[]
     */
    public static function provider_names(): array {
        if (!class_exists(self::ACTION)) {
            return [];
        }
        $providers = self::manager('get_providers_for_actions', [self::ACTION], true)[self::ACTION] ?? [];
        // Moodle™ 4.5 names a provider with get_name(); later versions keep a name on each provider instance.
        return array_values(array_map(
            fn($p) => (string) (!empty($p->name) ? $p->name : (method_exists($p, 'get_name') ? $p->get_name() : get_class($p))),
            $providers
        ));
    }

    /**
     * Model, as shown in the log: the provider used.
     *
     * @return string
     */
    public function model(): string {
        return \core_text::substr('Moodle: ' . implode(', ', self::provider_names()), 0, 100);
    }

    /**
     * The one prompt holding instructions, tools and the conversation.
     *
     * @param string $system
     * @param array $messages
     * @param array $tools
     * @return string
     */
    public static function prompt(string $system, array $messages, array $tools): string {
        $lines = [$system, ''];
        if ($tools) {
            $lines[] = 'Tools you can call. Each reads the site and gives back JSON:';
            foreach ($tools as $tool) {
                $lines[] = json_encode(['name' => $tool['name'], 'description' => $tool['description'],
                    'parameters' => $tool['input_schema']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            $lines[] = '';
            $lines[] = 'Reply with one JSON object and nothing else. To call tools: {"calls": [{"name": "tool_name", '
                . '"args": {}}]}. To answer: {"answer": "your answer"}.';
        }
        $lines[] = '';
        $lines[] = 'Conversation so far:';
        foreach ($messages as $m) {
            if ($m['role'] === 'user') {
                $lines[] = 'Person: ' . $m['text'];
            } else if ($m['role'] === 'assistant') {
                if ((string) ($m['text'] ?? '') !== '') {
                    $lines[] = 'You: ' . $m['text'];
                }
                foreach ($m['calls'] ?? [] as $call) {
                    $lines[] = 'You called: ' . json_encode(['name' => $call['name'], 'args' => (object) $call['args']]);
                }
            } else if ($m['role'] === 'tool') {
                foreach ($m['results'] as $result) {
                    $lines[] = 'Tool ' . $result['name'] . ' gave: ' . $result['content'];
                }
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Read the generated text: tools to call, or the answer.
     *
     * @param string $text
     * @param int $turn Number of the reply in the conversation, for call ids.
     * @return reply
     */
    public static function read(string $text, int $turn = 1): reply {
        $r = new reply();
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        $data = $start !== false && $end > $start ? json_decode(substr($text, $start, $end - $start + 1), true) : null;
        if (!is_array($data)) {
            // Not the agreed JSON: take the text as the answer.
            $r->text = trim($text);
            return $r;
        }
        foreach ((array) ($data['calls'] ?? []) as $i => $call) {
            if (is_array($call) && !empty($call['name'])) {
                $r->calls[] = ['id' => 'm' . $turn . '_' . $i, 'name' => (string) $call['name'],
                    'args' => is_array($call['args'] ?? null) ? $call['args'] : []];
            }
        }
        $r->text = trim((string) ($data['answer'] ?? ''));
        $r->stop = $r->calls ? reply::TOOLS : reply::END;
        return $r;
    }

    /**
     * Send.
     *
     * @param string $system
     * @param array $messages
     * @param array $tools
     * @param int $maxtokens Moodle™'s providers set their own limit.
     * @return reply
     */
    public function send(string $system, array $messages, array $tools, int $maxtokens = 2000): reply {
        global $USER;
        $contextid = \context_system::instance()->id;
        if (!self::manager('user_policy_accepted', (int) $USER->id, $contextid)) {
            return reply::failed('The AI policy of this site has not been accepted yet.');
        }
        $action = new \core_ai\aiactions\generate_text($contextid, (int) $USER->id, self::prompt($system, $messages, $tools));
        try {
            $response = \core\di::get(\core_ai\manager::class)->process_action($action);
        } catch (\Throwable $e) {
            return reply::failed($e->getMessage());
        }
        if (!$response->get_success()) {
            return reply::failed($response->get_errormessage() ?: 'The provider gave no answer.');
        }
        $data = $response->get_response_data();
        $turns = count(array_filter($messages, fn($m) => $m['role'] === 'assistant')) + 1;
        $r = self::read((string) ($data['generatedcontent'] ?? ''), $turns);
        $r->tokensin = (int) ($data['prompttokens'] ?? 0);
        $r->tokensout = (int) ($data['completiontokens'] ?? 0);
        return $r;
    }
}
