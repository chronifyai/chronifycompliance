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

namespace local_chronifycompliance\framework;

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\check\check_registry;
use local_chronifycompliance\check\finding;
use local_chronifycompliance\local\setup;

/**
 * Turns the stored findings into a status per framework control. Reads only the plugin's own tables.
 *
 * Each linked check is in one state:
 * - pass: enabled, has run, and has no open warning or critical finding (info findings do not count against it,
 *   except the ones the check names as a gap, such as automated backups off);
 * - fail: an open warning or critical finding;
 * - ignored: the only warning or critical findings were ignored by an administrator (counts as not passing,
 *   because ignoring a problem does not meet a control);
 * - external: the check says a provider outside Moodle handles it (every administrator signs in through SSO);
 * - off: the check is turned off; notrun: it has not run yet; error: it failed on its last run; missing: the check
 *   no longer exists. These five give no evidence either way and are left out.
 *
 * A control with checks is Met when the rule holds for the checks that gave evidence (all of them pass, or with
 * rule any at least one), Not met when none pass, Partly met otherwise, and Not checked when no check gave evidence.
 * A control without checks is Outside Moodle.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evaluator {
    /** @var string Status: every linked check passes. */
    public const MET = 'met';
    /** @var string Status: some linked checks pass. */
    public const PARTLY = 'partly';
    /** @var string Status: no linked check passes. */
    public const NOT_MET = 'notmet';
    /** @var string Status: the plugin cannot judge the control. */
    public const OUTSIDE = 'outside';
    /** @var string Status: the linked checks have not given evidence yet. */
    public const NOT_CHECKED = 'notchecked';
    /** @var string[] Statuses in the order views list them. */
    public const STATUSES = [self::NOT_MET, self::PARTLY, self::MET, self::NOT_CHECKED, self::OUTSIDE];

    /** @var string[] Check states that count as evidence. */
    private const EVIDENCE = ['pass', 'fail', 'ignored'];

    /**
     * State of every check, from the stored findings and audits.
     *
     * @return array Check id => [state, open (problems), ignored, info, courses, severity].
     */
    public static function get_check_states(): array {
        global $DB;
        $siteaudit = $DB->get_record(
            'local_chronifycompliance_audit',
            ['courseid' => SITEID],
            'timeaudited, checkerrors'
        );
        $siteerrors = $siteaudit && $siteaudit->checkerrors ? (array) json_decode($siteaudit->checkerrors, true) : [];
        $coursesaudited = $DB->record_exists_select(
            'local_chronifycompliance_audit',
            'courseid <> :site AND timeaudited > 0',
            ['site' => SITEID]
        );

        $counts = [];
        $sql = "SELECT checkid, status, severity, messagekey, COUNT(1) AS n, COUNT(DISTINCT courseid) AS courses
                  FROM {local_chronifycompliance_finding}
                 WHERE status IN (:open, :ignored)
              GROUP BY checkid, status, severity, messagekey";
        $rs = $DB->get_recordset_sql($sql, ['open' => finding::STATUS_OPEN, 'ignored' => finding::STATUS_IGNORED]);
        $empty = ['open' => 0, 'ignored' => 0, 'info' => 0, 'courses' => 0, 'severity' => 0, 'external' => 0];
        $gaps = [];
        $externals = [];
        foreach ($rs as $row) {
            $c = $counts[$row->checkid] ?? $empty;
            if (!isset($gaps[$row->checkid])) {
                $check = check_registry::get_check($row->checkid);
                $gaps[$row->checkid] = $check ? $check->get_gap_messages() : [];
                $externals[$row->checkid] = $check ? $check->get_external_messages() : [];
            }
            $gap = in_array($row->messagekey, $gaps[$row->checkid], true);
            if ($row->status === finding::STATUS_OPEN && in_array($row->messagekey, $externals[$row->checkid], true)) {
                $c['external'] += (int) $row->n;
            } else if ((int) $row->severity < base_check::SEVERITY_WARNING && !$gap) {
                $c['info'] += (int) $row->n;
            } else {
                $c[$row->status === finding::STATUS_OPEN ? 'open' : 'ignored'] += (int) $row->n;
                $c['courses'] = max($c['courses'], (int) $row->courses);
                $c['severity'] = max($c['severity'], (int) $row->severity);
            }
            $counts[$row->checkid] = $c;
        }
        $rs->close();

        $states = [];
        $enabled = check_registry::get_checks(null, true);
        foreach (check_registry::get_checks() as $id => $check) {
            $c = $counts[$id] ?? $empty;
            $site = $check->get_scope() === base_check::SCOPE_SITE;
            if (!isset($enabled[$id])) {
                $state = 'off';
            } else if ($site ? !$siteaudit || !$siteaudit->timeaudited : !$coursesaudited) {
                $state = 'notrun';
            } else if ($site && isset($siteerrors[$id])) {
                $state = 'error';
            } else if ($c['open']) {
                $state = 'fail';
            } else if ($c['ignored']) {
                $state = 'ignored';
            } else if ($c['external']) {
                $state = 'external';
            } else {
                $state = 'pass';
            }
            $states[$id] = ['state' => $state, 'site' => $site] + $c;
        }
        return $states;
    }

    /**
     * Status and evidence of every control of a framework.
     *
     * @param framework $framework
     * @param array|null $states From get_check_states(), to share one read between frameworks.
     * @return array Control id => [status, checks => check id => state row].
     */
    public static function evaluate(framework $framework, ?array $states = null): array {
        $states ??= self::get_check_states();
        $results = [];
        foreach ($framework->controls as $control) {
            if ($control->is_outside()) {
                $results[$control->id] = ['status' => self::OUTSIDE, 'checks' => []];
                continue;
            }
            $checks = [];
            foreach ($control->checks as $checkid) {
                $checks[$checkid] = $states[$checkid] ?? ['state' => 'missing'];
            }
            $results[$control->id] = ['status' => self::status($control, $checks), 'checks' => $checks];
        }
        return $results;
    }

    /**
     * Status of one control from the states of its checks.
     *
     * @param control $control
     * @param array $checks Check id => state row.
     * @return string
     */
    public static function status(control $control, array $checks): string {
        $evidence = array_filter($checks, fn($c) => in_array($c['state'], self::EVIDENCE, true));
        if (!$evidence) {
            return self::NOT_CHECKED;
        }
        $passing = count(array_filter($evidence, fn($c) => $c['state'] === 'pass'));
        if ($passing === 0) {
            return self::NOT_MET;
        }
        if ($control->rule === control::RULE_ANY || $passing === count($evidence)) {
            return self::MET;
        }
        return self::PARTLY;
    }

    /**
     * Evaluate the frameworks the administrator chose and store the results.
     *
     * @param string[]|null $ids Frameworks to evaluate; null for the chosen ones.
     * @param int|null $now
     * @return int Number of frameworks evaluated.
     */
    public static function evaluate_chosen(?array $ids = null, ?int $now = null): int {
        $ids ??= setup::get_frameworks();
        $states = null;
        $done = 0;
        foreach ($ids as $id) {
            if ($framework = loader::get($id)) {
                $states ??= self::get_check_states();
                result_store::save($framework, self::evaluate($framework, $states), $now);
                $done++;
            }
        }
        return $done;
    }
}
