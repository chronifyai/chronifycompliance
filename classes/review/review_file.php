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

namespace local_chronifycompliance\review;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\features;
use local_chronifycompliance\plugins\installed;
use local_chronifycompliance\plugins\upgrade;
use local_chronifycompliance\score\health_score;

/**
 * The review file: one JSON file an administrator makes on the site and uploads with a request for a free review. It
 * holds what an expert needs to read the site before the call, and nothing personal: people are counted, never named;
 * courses are numbered unless the administrator includes their names; no passwords, keys, tokens, email or IP addresses,
 * file contents, messages, grades of named people or server paths.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_file {
    /** @var string What the file is, for the tools that read it. */
    public const FORMAT = 'chronify-review';
    /** @var int Version of the file's shape; raised when a key changes meaning. */
    public const VERSION = 1;
    /** @var string[] The parts an administrator can choose, in the file's order. */
    public const PARTS = ['site', 'score', 'redflags', 'problems', 'upgrade', 'plugins', 'frameworks', 'courses', 'settings',
        'plan'];
    /** @var string[] Parts left out unless chosen. */
    public const OFF_BY_DEFAULT = ['plan'];

    /** @var array Course id => its number in this file. */
    private array $numbers = [];

    /**
     * Constructor.
     *
     * @param string[] $parts The parts to include.
     * @param bool $coursenames Whether course names go in the file (else courses are numbered only).
     * @param int|null $now
     */
    public function __construct(
        /** @var string[] The parts to include. */
        private array $parts,
        /** @var bool Whether course names go in the file. */
        private bool $coursenames = false,
        /** @var int|null Time the file is made. */
        private ?int $now = null
    ) {
        $this->parts = array_values(array_intersect(self::PARTS, $parts));
        $this->now = $now ?? time();
    }

    /**
     * The parts chosen when nothing was chosen yet.
     *
     * @return string[]
     */
    public static function default_parts(): array {
        return array_values(array_diff(self::PARTS, self::OFF_BY_DEFAULT));
    }

    /**
     * File name: the site's short name and the date, in plain letters.
     *
     * @param int|null $now
     * @return string
     */
    public static function filename(?int $now = null): string {
        $site = get_site();
        $name = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($site->shortname ?? 'moodle')));
        $name = trim($name, '-') ?: 'moodle';
        return 'chronify-review-' . \core_text::substr($name, 0, 40) . '-' . date('Y-m-d', $now ?? time()) . '.json';
    }

    /**
     * The file's content.
     *
     * @return array
     */
    public function build(): array {
        global $CFG;
        $out = [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'made' => date('c', $this->now),
            'plugin' => (string) get_config('local_chronifycompliance', 'release'),
            'moodle' => (string) $CFG->release,
            'parts' => $this->parts,
            'coursenames' => $this->coursenames,
        ];
        if (in_array('courses', $this->parts, true)) {
            // Courses that need a look take the first numbers, worst first, so Course 1 is the one to read first.
            foreach (\local_chronifycompliance\course\week::get(0)['courses'] as $row) {
                $this->course((int) $row->courseid);
            }
        }
        foreach ($this->parts as $part) {
            $out[$part] = $this->{'part_' . $part}();
        }
        // Numbers handed out while the parts were built: the same number everywhere in the file.
        if (in_array('courses', $this->parts, true) || in_array('problems', $this->parts, true)) {
            $out['coursenumbers'] = count($this->numbers);
        }
        return $out;
    }

    /**
     * The file as JSON.
     *
     * @return string
     */
    public function json(): string {
        return json_encode($this->build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * How a course is written in the file: its number, and its name when names are included.
     *
     * @param int $courseid
     * @return array number, name (null when names are left out), category
     */
    private function course(int $courseid): array {
        global $DB;
        if (!isset($this->numbers[$courseid])) {
            $this->numbers[$courseid] = count($this->numbers) + 1;
        }
        $course = $DB->get_record('course', ['id' => $courseid], 'id, fullname, category, startdate, enddate, visible');
        $category = $course ? $DB->get_field('course_categories', 'name', ['id' => $course->category]) : null;
        return [
            'number' => $this->numbers[$courseid],
            'name' => $this->coursenames && $course ? format_string(
                $course->fullname,
                true,
                ['context' => \context_course::instance($courseid)]
            ) : null,
            'category' => $category !== null && $category !== false ? format_string($category) : null,
        ];
    }

    /**
     * A date as Y-m-d, or null.
     *
     * @param int|null $time
     * @return string|null
     */
    private static function date(?int $time): ?string {
        return $time ? date('Y-m-d', $time) : null;
    }

    /**
     * Site and server: versions, sizes and the readings an expert asks for first.
     *
     * @return array
     */
    private function part_site(): array {
        global $DB, $CFG;
        $site = get_site();
        $disk = \local_chronifycompliance\check\site\server::disk();
        $ok = ['ok' => \local_chronifycompliance\check\site\backupage::STATUS_OK];
        $backup = (int) $DB->get_field_select('backup_courses', 'MAX(lastendtime)', 'laststatus = :ok', $ok);
        $cron = (int) get_config('tool_task', 'lastcronstart');
        $adhoc = $DB->count_records_select('task_adhoc', 'nextruntime <= :now', ['now' => $this->now]);
        $adhocold = $DB->count_records_select('task_adhoc', 'nextruntime <= :old', ['old' => $this->now - HOURSECS]);
        $failing = $DB->count_records_select('task_scheduled', 'faildelay > 0');
        $opcache = \local_chronifycompliance\check\site\server::opcache();
        return [
            'name' => format_string($site->fullname),
            'moodle' => ['release' => (string) $CFG->release, 'version' => (string) $CFG->version,
                'branch' => installed::branch_name(installed::current_branch())],
            'php' => PHP_VERSION,
            'database' => ['family' => upgrade::db_family(), 'version' => (string) ($DB->get_server_info()['version'] ?? '')],
            'theme' => (string) ($CFG->theme ?? ''),
            'language' => (string) ($CFG->lang ?? ''),
            'timezone' => (string) \core_date::get_server_timezone(),
            'courses' => $DB->count_records_select('course', 'id <> :site', ['site' => SITEID]),
            'categories' => $DB->count_records('course_categories'),
            'users' => $DB->count_records('user', ['deleted' => 0, 'suspended' => 0]) - 1,
            'activeusers30days' => $DB->count_records_select(
                'user',
                'deleted = 0 AND lastaccess > :since',
                ['since' => $this->now - 30 * DAYSECS]
            ),
            'addonplugins' => count(installed::addons()),
            'cron' => ['laststart' => $cron ? date('c', $cron) : null,
                'minutesago' => $cron ? (int) floor(($this->now - $cron) / MINSECS) : null],
            'tasks' => ['adhocdue' => $adhoc, 'adhocwaitingoveranhour' => $adhocold, 'scheduledfailing' => $failing],
            'disk' => $disk ? ['freepercent' => round($disk['free'] / $disk['total'] * 100, 1),
                'freegb' => round($disk['free'] / 1073741824, 1)] : null,
            'backup' => ['newestautomated' => self::date($backup ?: null),
                'daysago' => $backup ? (int) floor(($this->now - $backup) / DAYSECS) : null,
                'automatedon' => (bool) get_config('backup', 'backup_auto_active')],
            'caching' => ['opcache' => $opcache ? (bool) ($opcache['enabled'] ?? false) : null,
                'sessions' => \local_chronifycompliance\check\site\server::sessions()],
            'logs' => ['standardlog' => (bool) get_config('logstore_standard', 'loglifetime') !== false,
                'keepdays' => (int) get_config('logstore_standard', 'loglifetime')],
        ];
    }

    /**
     * Health score: now, each section and twelve weeks back.
     *
     * @return array
     */
    private function part_score(): array {
        $score = health_score::site();
        $history = array_map(
            fn($row) => ['week' => date('Y-m-d', (int) $row->timecreated), 'score' => (int) $row->score],
            health_score::history(health_score::OVERALL, 13)
        );
        return [
            'overall' => $score->overall,
            'status' => $score->status,
            'sections' => array_map(fn($p) => ['score' => $p->score === null ? null : (int) $p->score,
                'critical' => (int) $p->critical, 'warning' => (int) $p->warning, 'info' => (int) $p->info], (array) $score->packs),
            'history' => array_values($history),
        ];
    }

    /** @var string[] Severity number => the word the file uses. */
    private const SEVERITY = [base_check::SEVERITY_CRITICAL => 'critical', base_check::SEVERITY_WARNING => 'warning',
        base_check::SEVERITY_INFO => 'info'];

    /**
     * Open findings by check: each check once, with how many findings, items and courses.
     *
     * @param int[]|null $severities Only these (base_check::SEVERITY_*), null for all.
     * @return array[]
     */
    private function by_check(?array $severities = null): array {
        global $DB;
        $where = 'status = :open';
        $params = ['open' => finding::STATUS_OPEN];
        if ($severities) {
            [$in, $inparams] = $DB->get_in_or_equal($severities, SQL_PARAMS_NAMED, 'sev');
            $where .= ' AND severity ' . $in;
            $params += $inparams;
        }
        $rows = $DB->get_records_select(
            'local_chronifycompliance_finding',
            $where,
            $params,
            'id',
            'id, courseid, checkid, severity, details, fixable, timecreated'
        );
        $checks = [];
        foreach ($rows as $row) {
            $check = check_registry::get_check($row->checkid);
            if ($check && !$check->is_enabled()) {
                continue;
            }
            if (!isset($checks[$row->checkid])) {
                $checks[$row->checkid] = ['check' => $row->checkid,
                    'name' => get_string_manager()->string_exists('check:' . $row->checkid . ':name', 'local_chronifycompliance')
                        ? get_string('check:' . $row->checkid . ':name', 'local_chronifycompliance') : $row->checkid,
                    'section' => $check ? $check->get_pack() : null,
                    'severity' => self::SEVERITY[(int) $row->severity] ?? 'info', 'findings' => 0, 'items' => 0, 'fixable' => 0,
                    'firstfound' => (int) $row->timecreated, 'site' => false, 'courses' => []];
            }
            $c = &$checks[$row->checkid];
            $details = json_decode((string) $row->details, true) ?: [];
            $c['findings']++;
            $c['items'] += max(1, count($details['items'] ?? []));
            $c['fixable'] += (int) $row->fixable;
            $c['firstfound'] = min($c['firstfound'], (int) $row->timecreated);
            if ((int) $row->courseid === (int) SITEID || !$row->courseid) {
                $c['site'] = true;
            } else {
                $c['courses'][(int) $row->courseid] = true;
            }
            unset($c);
        }
        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        uasort($checks, fn($a, $b) => [$rank[$a['severity']] ?? 3, -$a['items']] <=> [$rank[$b['severity']] ?? 3, -$b['items']]);
        foreach ($checks as &$c) {
            $ids = array_keys($c['courses']);
            sort($ids);
            $c['courses'] = array_map(fn($id) => $this->course($id)['number'], $ids);
            $c['coursecount'] = count($c['courses']);
            $c['firstfound'] = self::date($c['firstfound']);
        }
        return array_values($checks);
    }

    /**
     * Red flags: the critical and warning checks, worst first.
     *
     * @return array[]
     */
    private function part_redflags(): array {
        $out = [];
        foreach ($this->by_check([base_check::SEVERITY_CRITICAL, base_check::SEVERITY_WARNING]) as $c) {
            $out[] = ['severity' => $c['severity'], 'check' => $c['check'], 'name' => $c['name'], 'section' => $c['section'],
                'items' => $c['items'], 'courses' => $c['coursecount'], 'site' => $c['site']];
        }
        return array_slice($out, 0, 25);
    }

    /**
     * Every open problem by check, with what the check looks for, and the ignored ones counted.
     *
     * @return array
     */
    private function part_problems(): array {
        global $DB;
        $checks = $this->by_check();
        foreach ($checks as &$c) {
            $key = 'check:' . $c['check'] . ':desc';
            $c['description'] = get_string_manager()->string_exists($key, 'local_chronifycompliance')
                ? get_string($key, 'local_chronifycompliance') : null;
        }
        $counts = ['critical' => 0, 'warning' => 0, 'info' => 0];
        $fixable = 0;
        foreach ($checks as $c) {
            $counts[$c['severity']] = ($counts[$c['severity']] ?? 0) + $c['findings'];
            $fixable += $c['fixable'];
        }
        return [
            'counts' => $counts + ['fixable' => $fixable,
                'ignored' => $DB->count_records('local_chronifycompliance_finding', ['status' => finding::STATUS_IGNORED])],
            'checks' => $checks,
        ];
    }

    /**
     * Upgrade readiness for the next version and the newest: the server, and every plugin that needs something.
     *
     * @return array
     */
    private function part_upgrade(): array {
        $out = ['from' => installed::branch_name(installed::current_branch()), 'targets' => []];
        foreach (upgrade::targets() as $target) {
            $plan = upgrade::plan($target);
            $counts = array_map('count', $plan->byverdict);
            $plugins = [];
            foreach ($plan->plugins as $row) {
                if ($row->verdict === upgrade::READY) {
                    continue;
                }
                $plugins[] = $this->plugin_row($row) + ['verdict' => $row->verdict,
                    'advisories' => array_values(array_map(fn($a) => $a['id'] ?? ($a['title'] ?? ''), $row->advisories)),
                    'replacement' => $row->replacement['component'] ?? ($row->replacement ?? null)];
            }
            $out['targets'][] = [
                'target' => installed::branch_name($target),
                'blocked' => $plan->blocking,
                'server' => array_map(fn($i) => ['need' => $i['key'], 'now' => $i['now'], 'needs' => $i['needs'],
                    'ok' => $i['ok'], 'blocking' => $i['blocking']], $plan->server),
                'counts' => $counts,
                'theme' => $plan->theme ? ['component' => $plan->theme->component, 'verdict' => $plan->theme->verdict] : null,
                'movesfolder' => upgrade::moves_folder($target),
                'plugins' => $plugins,
            ];
        }
        return $out;
    }

    /**
     * One add-on plugin as the file writes it.
     *
     * @param \stdClass $row From installed::addons().
     * @return array
     */
    private function plugin_row(\stdClass $row): array {
        return [
            'component' => $row->component,
            'name' => $row->name,
            'release' => $row->release,
            'version' => $row->version,
            'released' => self::date($row->released),
            'newer' => $row->newer ? ['release' => $row->newer->release ?? null, 'version' => (int) ($row->newer->version ?? 0),
                'released' => self::date($row->newer->released ?? null)] : null,
            'abandoned' => installed::abandoned($row, $this->now),
            'enabled' => !in_array($row->status ?? '', [\core_plugin_manager::PLUGIN_STATUS_MISSING], true),
        ];
    }

    /**
     * Every add-on plugin, with its verdict for the next version.
     *
     * @return array[]
     */
    private function part_plugins(): array {
        $next = installed::next_branch(installed::current_branch());
        $out = [];
        foreach (installed::addons() as $row) {
            $out[] = $this->plugin_row($row) + ['type' => $row->type,
                'nextversion' => $next ? upgrade::verdict($row, $next) : null];
        }
        usort($out, fn($a, $b) => strcmp($a['component'], $b['component']));
        return $out;
    }

    /**
     * Frameworks: controls by state, and when the organization last reviewed each (role and date, never the name).
     *
     * @return array[]
     */
    private function part_frameworks(): array {
        $out = [];
        foreach (\local_chronifycompliance\framework\loader::get_all() as $framework) {
            $summary = \local_chronifycompliance\framework\result_store::get_summary($framework->id);
            $review = \local_chronifycompliance\framework\review_store::latest($framework->id);
            $notmet = [];
            foreach (\local_chronifycompliance\framework\result_store::get($framework->id) as $controlid => $result) {
                if (($result['status'] ?? '') === \local_chronifycompliance\framework\evaluator::NOT_MET) {
                    $notmet[] = (string) $controlid;
                }
            }
            $out[] = [
                'framework' => $framework->id,
                'name' => $framework->name,
                'controls' => $summary['counts'],
                'notmet' => $notmet,
                'evaluated' => self::date($summary['timeevaluated']),
                'reviewed' => $review ? ['date' => self::date((int) $review->timecreated), 'role' => (string) ($review->role ?? '')]
                    : null,
            ];
        }
        return $out;
    }

    /**
     * Courses that need a look, worst first, each with every issue it has.
     *
     * @return array
     */
    private function part_courses(): array {
        $week = \local_chronifycompliance\course\week::get(0);
        $courses = [];
        $totals = [];
        foreach ($week['courses'] as $row) {
            $courseid = (int) $row->courseid;
            $totals[$row->reason] = ($totals[$row->reason] ?? 0) + 1;
            $courses[] = $this->course($courseid) + ['rank' => (int) $row->position, 'reason' => $row->reason]
                + $this->course_issues($courseid, (array) $row->details);
        }
        return ['total' => count($courses), 'byreason' => $totals, 'courses' => $courses];
    }

    /**
     * Every issue of one course, counted.
     *
     * @param int $courseid
     * @param array $details The ranking's details.
     * @return array
     */
    private function course_issues(int $courseid, array $details): array {
        global $DB;
        $summary = '\local_chronifycompliance\course\summary';
        $learners = $summary::learners($courseid, $this->now);
        $stuck = $summary::stuck($courseid, $this->now);
        $grading = $summary::grading($courseid, $this->now);
        $health = $summary::health($courseid);
        $question = $summary::weakest_question($courseid);
        $course = $DB->get_record('course', ['id' => $courseid], 'id, startdate, enddate, visible, enablecompletion');
        $findings = [];
        foreach (\local_chronifycompliance\local\finding_store::get_course_findings($courseid) as $f) {
            $check = check_registry::get_check($f->checkid);
            if ($check && !$check->is_enabled()) {
                continue;
            }
            $key = $f->checkid;
            $findings[$key] = $findings[$key] ?? ['check' => $f->checkid,
                'name' => get_string_manager()->string_exists('check:' . $f->checkid . ':name', 'local_chronifycompliance')
                    ? get_string('check:' . $f->checkid . ':name', 'local_chronifycompliance') : $f->checkid,
                'severity' => self::SEVERITY[(int) $f->severity] ?? 'info', 'count' => 0];
            $findings[$key]['count'] += max(1, count($f->details['items'] ?? []));
        }
        unset($details['name']);
        $top = $stuck['top'] ?: null;
        $position = $top ? array_key_first($stuck['steps']) : null;
        $sql = 'SELECT m.name FROM {course_modules} cm JOIN {modules} m ON m.id = cm.module WHERE cm.id = :cmid';
        $type = $top && $top['cmid'] ? $DB->get_field_sql($sql, ['cmid' => $top['cmid']]) : null;
        return [
            'details' => $details,
            'visible' => $course ? (bool) $course->visible : null,
            'completiontracking' => $course ? (bool) $course->enablecompletion : null,
            'starts' => $course ? self::date((int) $course->startdate) : null,
            'ends' => $course ? self::date((int) $course->enddate ?: null) : null,
            'learners' => $learners,
            'stuck' => ['count' => $stuck['count'], 'mostatactivity' => $position,
                'mostcount' => $top ? (int) $top['count'] : null, 'activitytype' => $type ?: null,
                'activity' => $top && $this->coursenames ? $top['name'] : null],
            'overdue' => $summary::overdue($courseid, $this->now),
            'grading' => ['waiting' => $grading['waiting'], 'overaweek' => $grading['week'],
                'oldestdays' => $grading['oldestdays']],
            'health' => ['score' => $health['score'], 'monthago' => $health['monthago']],
            'question' => $question ? ['wrongpercent' => $question->wrongpercent, 'attempts' => $question->attempts,
                'name' => $this->coursenames ? $question->name : null] : null,
            'problems' => array_values($findings),
        ];
    }

    /**
     * Settings that shape what the plugin does: features, notifications, refreshes, AI and the rest.
     *
     * @return array
     */
    private function part_settings(): array {
        global $DB;
        $features = [];
        foreach (array_merge(features::SECTIONS, ...array_values(features::FEATURES)) as $key) {
            $features[$key] = features::on($key);
        }
        $on = [];
        foreach ($DB->get_records('local_chronifycompliance_nrule', null, 'notification', 'notification, enabled') as $row) {
            if ($row->enabled) {
                $on[] = $row->notification;
            }
        }
        $c = fn($name) => get_config('local_chronifycompliance', $name);
        return [
            'features' => $features,
            'notificationson' => $on,
            'refresh' => ['hours' => (string) $c('refreshhours')],
            'timetracking' => \local_chronifycompliance\local\timetrack::enabled(),
            'ai' => ['connected' => \local_chronifycompliance\ai\settings::enabled(),
                'provider' => (string) \local_chronifycompliance\ai\settings::get('aiprovider'),
                'namessent' => (bool) \local_chronifycompliance\ai\settings::get(\local_chronifycompliance\ai\context::SENDNAMES)],
            'frameworks' => array_map(fn($f) => $f->id, \local_chronifycompliance\framework\loader::get_all()),
            'disabledchecks' => array_values(array_map(fn($c) => $c->get_id(), array_filter(
                check_registry::get_checks(),
                fn($c) => get_config('local_chronifycompliance', 'enabled_' . $c->get_id()) === '0'
            ))),
        ];
    }

    /**
     * My plan of the person making the file: how many tasks are open and done, and where they came from.
     *
     * @return array
     */
    private function part_plan(): array {
        global $DB, $USER;
        $rows = $DB->get_records('local_chronifycompliance_aitask', ['userid' => $USER->id], '', 'id, status, source, duedate');
        $out = ['open' => 0, 'done' => 0, 'bysource' => [], 'overdue' => 0];
        foreach ($rows as $row) {
            $done = $row->status === \local_chronifycompliance\plan\tasks::DONE;
            $out[$done ? 'done' : 'open']++;
            $out['bysource'][(string) $row->source] = ($out['bysource'][(string) $row->source] ?? 0) + 1;
            if (!$done && $row->duedate && (int) $row->duedate < $this->now) {
                $out['overdue']++;
            }
        }
        return $out;
    }
}
