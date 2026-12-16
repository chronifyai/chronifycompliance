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

namespace local_chronifycompliance\ask;

/**
 * The question pool of Ask: the questions the plugin answers, stored in data/questions.json with their words in the
 * language file (ask:q:<id> and ask:q:<id>:also). No AI: typed questions are matched against this pool.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pool {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var string File of the pool, from the plugin's folder. */
    public const FILE = '/data/questions.json';
    /** @var string[] Areas, in the order Ask lists them. */
    public const AREAS = ['overview', 'completion', 'readiness', 'scorm', 'content', 'security', 'privacy', 'site', 'frameworks',
        'upgrades', 'recert', 'training', 'progress', 'assessment', 'community', 'teachers', 'time', 'people', 'notifications',
        'data', 'reports', 'help'];
    /** @var string[] Kinds of answer. */
    public const KINDS = ['number', 'list', 'status', 'trend', 'setting', 'howto', 'lookup'];
    /** @var string[] Blanks a question can have, filled from the site. */
    public const BLANKS = ['course', 'category', 'person', 'group', 'check', 'report', 'notification', 'framework', 'control',
        'plugin', 'version', 'period', 'number', 'dataset', 'help'];
    /** @var string[] Pages and parts of the plugin an answer can lead to. */
    public const PAGES = ['overview', 'findings', 'completion', 'coursereport', 'check', 'fixhelp', 'fix', 'fixlog', 'ignores',
        'readiness', 'scorm', 'links', 'security', 'frameworks', 'upgrade', 'plugins', 'renewals', 'recert', 'required',
        'notifications', 'courseprogress', 'withdrawals', 'terms', 'person', 'settings', 'export', 'data', 'report', 'reports',
        'dashboards', 'briefing', 'help', 'setup', 'ask', 'askwords', 'builder', 'riskscore', 'sequences', 'reachout',
        'connectai', 'ailog', 'chat', 'plan', 'features', 'review'];
    /** @var string[] Pages every pool must lead to at least once. */
    public const REQUIRED_PAGES = ['overview', 'completion', 'security', 'frameworks', 'upgrade', 'plugins', 'renewals',
        'required', 'notifications', 'data', 'reports', 'coursereport', 'person', 'scorm', 'links', 'help', 'setup', 'connectai',
        'ailog', 'chat', 'plan', 'features', 'review'];

    /** @var string[] Pages a program manager or teacher may be led to. */
    public const COURSE_PAGES = ['reports', 'report', 'coursereport', 'person', 'courseprogress', 'help', 'ask', 'export',
        'dashboards', 'builder', 'briefing', 'reachout', 'chat', 'plan'];
    /** @var string[] Pages an advisor may be led to. */
    public const PEOPLE_PAGES = ['reports', 'report', 'person', 'courseprogress', 'help', 'ask', 'export', 'dashboards',
        'builder', 'briefing', 'chat', 'plan'];

    /** @var array|null The pool of this request. */
    private static ?array $data = null;

    /**
     * The pool as stored.
     *
     * @return array format, blanks, synonyms, questions
     */
    public static function data(): array {
        if (self::$data === null) {
            $json = file_get_contents(dirname(__DIR__, 2) . self::FILE);
            self::$data = json_decode((string) $json, true) ?: ['questions' => []];
        }
        return self::$data;
    }

    /**
     * Every question, by id.
     *
     * @return array id => id, number, area, kind, blanks, reads, capability
     */
    public static function questions(): array {
        $out = [];
        foreach (self::data()['questions'] ?? [] as $question) {
            $out[$question['id']] = $question;
        }
        return $out;
    }

    /**
     * The words of a question, with its blanks as {name}.
     *
     * @param string $id
     * @return string
     */
    public static function text(string $id): string {
        return get_string('ask:q:' . $id, self::C);
    }

    /**
     * Other ways people ask it.
     *
     * @param string $id
     * @return string[]
     */
    public static function phrasings(string $id): array {
        $value = get_string('ask:q:' . $id . ':also', self::C);
        return array_values(array_filter(array_map('trim', explode('|', $value)), 'strlen'));
    }

    /**
     * Everyday words for the pool's words, in the site's language.
     *
     * @return array word => other words
     */
    public static function synonyms(): array {
        $out = [];
        foreach (array_keys(self::data()['synonyms'] ?? []) as $word) {
            $words = array_values(array_filter(array_map(
                'trim',
                explode('|', get_string('ask:syn:' . str_replace(' ', '', $word), self::C))
            ), 'strlen'));
            $out[array_shift($words) ?? $word] = $words;
        }
        return $out;
    }

    /**
     * Everything the pool must cover: report ids, check ids and notification ids.
     *
     * @return array reports, checks, notifications
     */
    public static function things(): array {
        $reports = [];
        foreach (array_keys(\core_component::get_component_classes_in_namespace(self::C, 'report\\reports')) as $class) {
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isAbstract() && $reflection->isSubclassOf(\local_chronifycompliance\report\base_report::class)) {
                $reports[] = (new $class())->get_id();
            }
        }
        sort($reports);
        return [
            'reports' => $reports,
            'checks' => array_keys(\local_chronifycompliance\check\check_registry::get_checks()),
            'notifications' => array_keys(\local_chronifycompliance\notify\registry::all()),
        ];
    }

    /**
     * Whether a person may ask a question: leaders by its capability; program managers, teachers and advisors when
     * every report, page and check it reads is in their view.
     *
     * @param string $id
     * @param int|null $userid Current user when null.
     * @return bool
     */
    public static function allowed(string $id, ?int $userid = null): bool {
        $q = self::questions()[$id] ?? null;
        if (!$q) {
            return false;
        }
        // Nothing about a section or feature that is turned off.
        if (!\local_chronifycompliance\local\features::reads_on($q['reads'])) {
            return false;
        }
        $scope = \local_chronifycompliance\local\scope::for_user($userid);
        if ($scope->site) {
            return has_capability($q['capability'], \context_system::instance(), $userid);
        }
        if (!$scope->any() || in_array('check', $q['blanks'], true) && !$scope->covers_courses()) {
            return false;
        }
        foreach ($q['reads'] as $read) {
            [$type, $name] = explode(':', $read, 2);
            $ok = match ($type) {
                'report' => ($report = \local_chronifycompliance\report\report_registry::get_report($name))
                    && $report->allowed($scope),
                'page' => in_array($name, $scope->covers_courses() ? self::COURSE_PAGES : self::PEOPLE_PAGES, true),
                'check' => $scope->covers_courses() && ($check = \local_chronifycompliance\check\check_registry::get_check($name))
                    && $check->get_scope() !== \local_chronifycompliance\check\base_check::SCOPE_SITE,
                default => false,
            };
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    /**
     * Problems with the pool: anything malformed, any missing words, and anything of the plugin no question reaches.
     *
     * @return string[] Empty when the pool is complete.
     */
    public static function problems(): array {
        $problems = [];
        $things = self::things();
        $strings = get_string_manager();
        $seen = [];
        $numbers = [];
        $readsall = [];
        $blanksall = [];
        foreach (self::data()['questions'] ?? [] as $q) {
            $id = (string) ($q['id'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9]{1,39}$/', $id)) {
                $problems[] = "Question id '{$id}' must be 2 to 40 letters and digits";
                continue;
            }
            if (isset($seen[$id])) {
                $problems[] = "Question id {$id} is used twice";
            }
            $seen[$id] = true;
            $n = (int) ($q['number'] ?? 0);
            if ($n < 1 || isset($numbers[$n])) {
                $problems[] = "{$id}: number {$n} is missing or used twice";
            }
            $numbers[$n] = true;
            if (!in_array($q['area'] ?? '', self::AREAS, true)) {
                $problems[] = "{$id}: unknown area '" . ($q['area'] ?? '') . "'";
            }
            if (!in_array($q['kind'] ?? '', self::KINDS, true)) {
                $problems[] = "{$id}: unknown kind '" . ($q['kind'] ?? '') . "'";
            }
            if (!get_capability_info((string) ($q['capability'] ?? ''))) {
                $problems[] = "{$id}: unknown capability '" . ($q['capability'] ?? '') . "'";
            }
            foreach (['ask:q:' . $id, 'ask:q:' . $id . ':also'] as $key) {
                if (!$strings->string_exists($key, self::C)) {
                    $problems[] = "{$id}: missing string {$key}";
                }
            }
            $blanks = (array) ($q['blanks'] ?? []);
            foreach ($blanks as $blank) {
                if (!in_array($blank, self::BLANKS, true)) {
                    $problems[] = "{$id}: unknown blank '{$blank}'";
                }
                $blanksall[$blank] = true;
            }
            if ($strings->string_exists('ask:q:' . $id, self::C)) {
                preg_match_all('/\{([a-z]+)\}/', self::text($id), $m);
                $intext = array_values(array_unique($m[1]));
                sort($intext);
                $listed = $blanks;
                sort($listed);
                if ($intext !== $listed) {
                    $problems[] = "{$id}: the blanks in the words (" . implode(', ', $intext) . ") differ from blanks ("
                        . implode(', ', $listed) . ')';
                }
            }
            if (!($q['reads'] ?? [])) {
                $problems[] = "{$id}: reads nothing";
            }
            foreach ((array) ($q['reads'] ?? []) as $read) {
                [$type, $name] = array_pad(explode(':', (string) $read, 2), 2, '');
                $known = match ($type) {
                    'check' => in_array($name, $things['checks'], true),
                    'report' => in_array($name, $things['reports'], true),
                    'page' => in_array($name, self::PAGES, true),
                    default => false,
                };
                if (!$known) {
                    $problems[] = "{$id}: reads unknown '{$read}'";
                }
                $readsall[$read] = true;
            }
        }
        // Every report and required page has a question of its own; every check and notification is reached.
        foreach ($things['reports'] as $report) {
            if (!isset($readsall['report:' . $report])) {
                $problems[] = "No question reads the report {$report}";
            }
        }
        foreach (self::REQUIRED_PAGES as $page) {
            if (!isset($readsall['page:' . $page])) {
                $problems[] = "No question leads to the page {$page}";
            }
        }
        if (!isset($blanksall['check'])) {
            foreach ($things['checks'] as $check) {
                if (!isset($readsall['check:' . $check])) {
                    $problems[] = "No question reaches the check {$check}";
                }
            }
        }
        if (!isset($blanksall['notification']) && $things['notifications']) {
            $problems[] = 'No question reaches the notifications';
        }
        foreach (array_keys(self::data()['synonyms'] ?? []) as $word) {
            if (!$strings->string_exists('ask:syn:' . str_replace(' ', '', $word), self::C)) {
                $problems[] = "Missing synonyms string for '{$word}'";
            }
        }
        return $problems;
    }

    /**
     * Forget the pool of this request (tests).
     */
    public static function reset(): void {
        self::$data = null;
    }
}
