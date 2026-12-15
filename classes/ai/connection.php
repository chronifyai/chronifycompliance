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
 * The connected AI: the administrator's own Claude or OpenAI key, or one of Moodle™'s AI providers.
 *
 * Messages go in one shape for every connection:
 *  - ['role' => 'user', 'text' => '...']
 *  - ['role' => 'assistant', 'text' => '...', 'calls' => [['id' => '', 'name' => '', 'args' => []]]]
 *  - ['role' => 'tool', 'results' => [['id' => '', 'name' => '', 'content' => '(JSON)']]]
 * Tools are toolbox definitions (name, description, input_schema).
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class connection {
    /** @var string Claude, with the administrator's own key. */
    public const ANTHROPIC = 'anthropic';
    /** @var string OpenAI, with the administrator's own key. */
    public const OPENAI = 'openai';
    /** @var string One of Moodle™'s AI providers. */
    public const MOODLE = 'moodle';
    /** @var string[] Connections. */
    public const ALL = [self::ANTHROPIC, self::OPENAI, self::MOODLE];
    /** @var int Seconds a request may take. */
    public const TIMEOUT = 120;

    /** @var connection|null Used instead of the site's connection (tests). */
    private static ?connection $double = null;

    /**
     * Constructor.
     *
     * @param string $model
     * @param string $apikey
     */
    public function __construct(
        /** @var string Model. */
        protected string $model = '',
        /** @var string Key. */
        protected string $apikey = ''
    ) {
    }

    /**
     * The site's connection, or null when none is set up (no key, or no Moodle™ AI provider for text).
     *
     * @return self|null
     */
    public static function for_site(): ?self {
        if (self::$double) {
            return self::$double;
        }
        return self::make(
            (string) settings::get('aiprovider'),
            (string) settings::get('aimodel'),
            (string) settings::get('aiapikey')
        );
    }

    /** @var string[] How each service's keys start. */
    public const KEY_PREFIXES = [self::ANTHROPIC => 'sk-ant-', self::OPENAI => 'sk-'];

    /**
     * Whether a text can be an API key of a service: its start, and no spaces. A saved site password a browser filled in
     * is refused here, so it never replaces the key.
     *
     * @param string $provider
     * @param string $key
     * @return bool
     */
    public static function looks_like_key(string $provider, string $key): bool {
        $prefix = self::KEY_PREFIXES[$provider] ?? null;
        return $prefix !== null && str_starts_with($key, $prefix) && preg_match('/^\S{20,}$/', $key) === 1;
    }

    /**
     * A connection for Test connection, from what is on the page: the test double in tests, else make().
     *
     * @param string $provider
     * @param string $model
     * @param string $apikey
     * @return self|null
     */
    public static function test_connection(string $provider, string $model, string $apikey): ?self {
        return self::$double ?: self::make($provider, $model, $apikey);
    }

    /**
     * A connection from its settings, or null when it cannot work.
     *
     * @param string $provider
     * @param string $model
     * @param string $apikey
     * @return self|null
     */
    public static function make(string $provider, string $model, string $apikey): ?self {
        $connection = match ($provider) {
            self::ANTHROPIC => new providers\anthropic($model, $apikey),
            self::OPENAI => new providers\openai($model, $apikey),
            self::MOODLE => new providers\moodle($model),
            default => null,
        };
        return $connection && $connection->ready() ? $connection : null;
    }

    /**
     * Use another connection instead of the site's (tests), or the site's again with null.
     *
     * @param connection|null $double
     */
    public static function set_double(?connection $double): void {
        self::$double = $double;
    }

    /**
     * Id: one of ALL.
     *
     * @return string
     */
    abstract public function id(): string;

    /**
     * Model used, as shown in the log.
     *
     * @return string
     */
    public function model(): string {
        return $this->model;
    }

    /**
     * Whether it has what it needs to send.
     *
     * @return bool
     */
    public function ready(): bool {
        return $this->apikey !== '' && $this->model() !== '';
    }

    /** @var int|null Time by which every request must be done (an answer has one deadline); null for TIMEOUT each. */
    public ?int $deadline = null;
    /** @var string Error text of a request that ran past its time. */
    public const TOOSLOW = 'too slow';
    /** @var bool Answer now: the tools stay defined (earlier calls need them) but none may be called. */
    public bool $answernow = false;

    /**
     * Send the conversation and get the next reply. Never throws: a failure is a reply with stop ERROR.
     *
     * @param string $system Instructions to the model.
     * @param array $messages In the shape above.
     * @param array $tools Toolbox definitions.
     * @param int $maxtokens Most tokens of the reply.
     * @return reply
     */
    abstract public function send(string $system, array $messages, array $tools, int $maxtokens = 2000): reply;

    /**
     * Post JSON and decode the answer.
     *
     * @param string $url
     * @param array $headers
     * @param array $body
     * @return array [decoded answer or null, HTTP code, error text]
     */
    protected function post(string $url, array $headers, array $body): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader(array_merge(['Content-Type: application/json'], $headers));
        $timeout = $this->deadline === null ? self::TIMEOUT : max(5, min(self::TIMEOUT, $this->deadline - time()));
        $raw = $curl->post($url, json_encode($body), ['CURLOPT_TIMEOUT' => $timeout, 'CURLOPT_CONNECTTIMEOUT' => 15]);
        $info = $curl->get_info();
        $code = (int) ($info['http_code'] ?? 0);
        if ($curl->get_errno() === 28) {
            return [null, $code, self::TOOSLOW];
        }
        if ($curl->get_errno()) {
            return [null, $code, $curl->error ?: 'The connection failed.'];
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            return [null, $code, 'The answer could not be read.'];
        }
        if ($code >= 400 || !empty($data['error'])) {
            $message = $data['error']['message'] ?? (is_string($data['error'] ?? null) ? $data['error'] : 'Error ' . $code);
            return [$data, $code, (string) $message];
        }
        return [$data, $code, ''];
    }

    /**
     * Get JSON.
     *
     * @param string $url
     * @param array $headers
     * @return array [decoded answer or null, HTTP code, error text]
     */
    protected function get(string $url, array $headers): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl();
        $curl->setHeader($headers);
        $raw = $curl->get($url, [], ['CURLOPT_TIMEOUT' => 30, 'CURLOPT_CONNECTTIMEOUT' => 15]);
        $code = (int) ($curl->get_info()['http_code'] ?? 0);
        $data = json_decode((string) $raw, true);
        if ($curl->get_errno() || !is_array($data) || $code >= 400) {
            return [null, $code, (string) ($data['error']['message'] ?? $curl->error ?: 'Error ' . $code)];
        }
        return [$data, $code, ''];
    }

    /**
     * Models the key can use, newest first, for the Model list. Empty when they cannot be listed.
     *
     * @return string[]
     */
    public function models(): array {
        return [];
    }

    /**
     * Models that can answer in the chat, the recommended one first, for the Model list on Connect AI.
     *
     * @return string[]
     */
    public function chat_models(): array {
        return array_slice($this->models(), 0, 40);
    }

    /**
     * Ask the provider again which models the key can use and keep the list for Connect AI. Nothing kept when the key
     * cannot list them.
     *
     * @param int|null $now
     * @param array|null $use provider and key to ask with (Test connection, before anything is saved); null for the site's.
     */
    public static function remember_models(?int $now = null, ?array $use = null): void {
        $provider = (string) ($use['provider'] ?? settings::get('aiprovider'));
        $key = (string) ($use['key'] ?? settings::get('aiapikey'));
        // The list needs only the key: a model is not chosen yet when OpenAI is first connected.
        $connection = self::$double ?: ($key !== '' && $provider !== self::MOODLE
            ? self::make($provider, (string) settings::get('aimodel') ?: 'any', $key) : null);
        if (!$connection || $connection->id() === self::MOODLE) {
            unset_config('aimodellist', 'local_chronifycompliance');
            return;
        }
        try {
            $models = $connection->chat_models();
        } catch (\Throwable $e) {
            $models = [];
        }
        if (!$models) {
            unset_config('aimodellist', 'local_chronifycompliance');
            return;
        }
        set_config('aimodellist', json_encode(['provider' => $connection->id(), 'models' => $models,
            'time' => $now ?? time()]), 'local_chronifycompliance');
    }

    /**
     * The kept model list for a connection.
     *
     * @param string $provider
     * @return string[] Empty when none was kept for it.
     */
    public static function remembered_models(string $provider): array {
        $list = json_decode((string) get_config('local_chronifycompliance', 'aimodellist'), true);
        return is_array($list) && ($list['provider'] ?? '') === $provider ? array_values((array) $list['models']) : [];
    }

    /**
     * A short request to see that the connection works.
     *
     * @return reply
     */
    public function test(): reply {
        return $this->send('Reply with the single word OK.', [['role' => 'user', 'text' => 'Test']], [], 20);
    }
}
