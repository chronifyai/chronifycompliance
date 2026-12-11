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

use local_chronifycompliance\ai\connection;
use local_chronifycompliance\ai\providers\moodle;
use local_chronifycompliance\ai\settings;
use local_chronifycompliance\ai\usage;
use renderer_base;

/**
 * Connect AI and What was sent, under Data processing: built from the AISettings and AILog boards.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_view implements \core\output\named_templatable, \renderable {
    /** @var string Tab: the connection and what is sent. */
    public const CONNECT = 'connect';
    /** @var string Tab: the log. */
    public const LOG = 'log';
    /** @var int Log rows in a page. */
    public const PER_PAGE = 50;
    /** @var int Tokens of a usual answer, for the note under the monthly limit. */
    public const TOKENS_PER_ANSWER = 3000;
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param string $tab CONNECT or LOG.
     * @param array|null $test Result of Test connection: ok, text.
     * @param int $page Log page, from 0.
     * @param int|null $now
     */
    public function __construct(
        /** @var string Tab. */
        private string $tab = self::CONNECT,
        /** @var array|null Test result. */
        private ?array $test = null,
        /** @var int Log page. */
        private int $page = 0,
        /** @var int|null Now. */
        private ?int $now = null
    ) {
        $this->tab = $tab === self::LOG ? self::LOG : self::CONNECT;
        $this->now ??= time();
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return $this->tab === self::LOG ? 'local_chronifycompliance/ai_log' : 'local_chronifycompliance/ai_connect';
    }

    /**
     * Address of a tab.
     *
     * @param string $tab
     * @param array $params
     * @return \moodle_url
     */
    public static function url(string $tab = self::CONNECT, array $params = []): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/ai.php', ['tab' => $tab] + $params);
    }

    /**
     * Template data.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $tabs = [];
        foreach ([self::CONNECT, self::LOG] as $tab) {
            $tabs[] = ['label' => get_string('ai:tab:' . $tab, self::C), 'url' => self::url($tab)->out(false),
                'active' => $tab === $this->tab];
        }
        $common = ['kicker' => get_string('ai:kicker', self::C), 'tabs' => $tabs];
        return $common + ($this->tab === self::LOG ? $this->log() : $this->connect());
    }

    /**
     * Connect AI.
     *
     * @return array
     */
    private function connect(): array {
        $enabled = (bool) settings::get('aienabled');
        $provider = (string) settings::get('aiprovider');
        $found = moodle::provider_names();
        $connections = [];
        foreach (connection::ALL as $id) {
            $sub = get_string('ai:conn:' . $id . ':sub', self::C);
            if ($id === connection::MOODLE) {
                $sub = $found ? get_string('ai:conn:moodle:found', self::C, implode(', ', $found))
                    : get_string('ai:conn:moodle:none', self::C);
            }
            $connections[] = ['value' => $id, 'label' => get_string('ai:conn:' . $id, self::C), 'sub' => $sub,
                'checked' => $id === $provider, 'disabled' => $id === connection::MOODLE && !$found];
        }
        $flags = [];
        foreach (['aipreparedreads' => 'prepared', 'aiqueries' => 'queries', 'aibriefing' => 'briefing'] as $setting => $key) {
            $flags[] = ['name' => $setting, 'label' => get_string('ai:' . $key, self::C),
                'help' => get_string('ai:' . $key . ':help', self::C), 'checked' => (bool) settings::get($setting)];
        }
        $tokens = (int) settings::get('aimonthtokens');
        return [
            'heading' => get_string('ai:connect:heading', self::C),
            'note' => get_string($enabled ? 'ai:connect:note:on' : 'ai:connect:note', self::C),
            'formurl' => self::url()->out(false),
            'sesskey' => sesskey(),
            'connections' => $connections,
            'keyset' => (string) settings::get('aiapikey') !== '',
            'model' => (string) settings::get('aimodel'),
            'models' => $this->model_options($provider),
            'modelprovider' => $provider,
            'modelplaceholder' => $provider === connection::ANTHROPIC
                ? \local_chronifycompliance\ai\providers\anthropic::DEFAULT_MODEL : '',
            'test' => $this->test,
            'sendnames' => (bool) settings::get(\local_chronifycompliance\ai\context::SENDNAMES),
            'numbers' => [
                ['name' => 'aiperday', 'label' => get_string('ai:perday', self::C), 'value' => (int) settings::get('aiperday'),
                    'help' => ''],
                ['name' => 'aimonthtokens', 'label' => get_string('ai:monthtokens', self::C),
                    'value' => \local_chronifycompliance\report\base_report::number($tokens),
                    'help' => get_string(
                        'ai:monthtokens:help',
                        self::C,
                        \local_chronifycompliance\report\base_report::number(intdiv($tokens, self::TOKENS_PER_ANSWER))
                    )],
                ['name' => 'aikeepdays', 'label' => get_string('ai:keepdays', self::C),
                    'value' => (int) settings::get('aikeepdays'), 'help' => get_string('ai:keepdays:help', self::C)],
            ],
            'flags' => $flags,
            'enabled' => $enabled,
        ];
    }

    /**
     * The models the key can use, for the Model list: the recommended one first and marked, the chosen one selected.
     *
     * @param string $provider
     * @return array Empty when no list was kept for this connection.
     */
    private function model_options(string $provider): array {
        $ids = connection::remembered_models($provider);
        if (!$ids) {
            return [];
        }
        $chosen = (string) settings::get('aimodel');
        if ($chosen !== '' && !in_array($chosen, $ids, true)) {
            $ids[] = $chosen;
        }
        $options = [];
        foreach ($ids as $i => $id) {
            $options[] = ['value' => $id, 'selected' => $id === $chosen || ($chosen === '' && $i === 0),
                'label' => $i === 0 ? get_string('ai:model:recommended', self::C, $id) : $id];
        }
        return $options;
    }

    /**
     * What was sent.
     *
     * @return array
     */
    private function log(): array {
        global $DB;
        $since = usage::month_start($this->now);
        $table = '{' . usage::TABLE . '}';
        $month = $DB->get_record_sql(
            "SELECT COUNT(1) AS requests, COUNT(DISTINCT userid) AS people, COALESCE(SUM(livereads), 0) AS live,
                    COALESCE(SUM(dropped), 0) AS dropped
               FROM {$table} WHERE kind = :kind AND timecreated >= :since",
            ['kind' => usage::ANSWER, 'since' => $since]
        );
        $notnow = $DB->count_records_select(
            usage::TABLE,
            'timecreated >= :since AND ' . $DB->sql_like('livestate', ':state', false),
            ['since' => $since, 'state' => '%not now%']
        );
        $used = usage::month_tokens($this->now);
        $cap = (int) settings::get('aimonthtokens');
        $number = fn($n) => \local_chronifycompliance\report\base_report::number((int) $n);
        $total = $DB->count_records(usage::TABLE);
        $rows = [];
        $records = $DB->get_records_sql(
            "SELECT l.*, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
               FROM {$table} l LEFT JOIN {user} u ON u.id = l.userid
           ORDER BY l.timecreated DESC, l.id DESC",
            [],
            $this->page * self::PER_PAGE,
            self::PER_PAGE
        );
        $keep = (int) settings::get('aikeepdays');
        foreach ($records as $r) {
            $question = $r->kind === usage::TEST ? get_string('ai:log:test', self::C)
                : ($r->question !== null ? \core_text::substr((string) $r->question, 0, 120)
                : get_string('ai:log:removed', self::C, $keep));
            $rows[] = [
                'when' => userdate((int) $r->timecreated, get_string('ai:log:when', self::C)),
                'who' => $r->firstname !== null ? fullname($r) : '',
                'whourl' => (new \moodle_url('/local/chronifycompliance/person.php', ['id' => $r->userid]))->out(false),
                'question' => $question,
                'faint' => $r->kind === usage::TEST || $r->question === null,
                'tools' => (int) $r->tools ?: '',
                'live' => (string) $r->livestate,
                'livenotnow' => stripos((string) $r->livestate, 'not now') !== false,
                'tokens' => $number((int) $r->tokensin + (int) $r->tokensout),
                'names' => get_string((int) $r->names ? 'ai:log:sent' : 'ai:log:notsent', self::C),
                'error' => $r->status !== 'ok' ? (string) $r->error : '',
            ];
        }
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        return [
            'heading' => get_string('ai:log:heading', self::C),
            'note' => get_string('ai:log:note', self::C, $keep),
            'tiles' => [
                ['label' => get_string('ai:log:requests', self::C), 'value' => $number($month->requests), 'sub' => ''],
                ['label' => get_string('ai:log:people', self::C), 'value' => $number($month->people), 'sub' => ''],
                ['label' => get_string('ai:log:live', self::C), 'value' => $number($month->live),
                    'sub' => $notnow ? get_string('ai:log:notnow', self::C, $number($notnow)) : ''],
                ['label' => get_string('ai:log:dropped', self::C), 'value' => $number($month->dropped),
                    'sub' => get_string('ai:log:dropped:sub', self::C), 'kind' => (int) $month->dropped ? 'amber' : ''],
            ],
            'tokens' => get_string('ai:log:tokensof', self::C, ['used' => $number($used), 'cap' => $number($cap)]),
            'tokenspercent' => $cap ? min(100, (int) round($used / $cap * 100)) : 0,
            'rows' => $rows,
            'hasrows' => (bool) $rows,
            'prev' => $this->page > 0 ? self::url(self::LOG, ['page' => $this->page - 1])->out(false) : null,
            'next' => $this->page < $pages - 1 ? self::url(self::LOG, ['page' => $this->page + 1])->out(false) : null,
        ];
    }
}
