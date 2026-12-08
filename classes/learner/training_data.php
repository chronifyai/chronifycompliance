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

namespace local_chronifycompliance\learner;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\certifications;
use local_chronifycompliance\data\datasets\overdue;
use local_chronifycompliance\local\renewals;
use local_chronifycompliance\local\required;

/**
 * One person's required training, certificates and what comes up next, from the overdue and certifications datasets.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class training_data {
    /** @var int Days ahead that count as due soon. */
    public const SOON_DAYS = 30;
    /** @var string Status: due within 30 days. */
    public const DUE_SOON = 'duesoon';
    /** @var string Certificate state: valid. */
    public const VALID = 'valid';
    /** @var string Certificate state: lapsed. */
    public const LAPSED = 'lapsed';

    /**
     * Required courses with why, status, due, completed, renewal period and certificate.
     *
     * @param int $userid
     * @param int|null $now
     * @return \stdClass[] courseid, name, why, status, due, timecompleted, months, certexpires, certstate, overdue (days)
     */
    public static function required(int $userid, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $rows = $DB->get_records_sql(
            "SELECT o.courseid, o.due, o.timecompleted, o.progress, c.fullname
               FROM {" . overdue::TABLE . "} o
               JOIN {course} c ON c.id = o.courseid
              WHERE o.pass = :pass AND o.userid = :userid AND o.kind = :kind",
            ['pass' => dataset::get_complete_pass('overdue'), 'userid' => $userid, 'kind' => overdue::KIND_REQUIRED]
        );
        $rules = required::get();
        $months = renewals::get();
        $certs = self::certificates($userid, $now);
        $bycourse = [];
        foreach ($certs as $cert) {
            if ($cert->courseid && (!isset($bycourse[$cert->courseid]) || $cert->expires > $bycourse[$cert->courseid]->expires)) {
                $bycourse[$cert->courseid] = $cert;
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $courseid = (int) $row->courseid;
            $rule = $rules[$courseid] ?? [];
            $cert = $bycourse[$courseid] ?? null;
            $due = (int) $row->due;
            $done = (int) $row->timecompleted;
            $status = $done ? person::COMPLETED : ($due && $due < $now ? person::OVERDUE
                : ($due && $due < $now + self::SOON_DAYS * DAYSECS ? self::DUE_SOON
                : ((int) $row->progress > 0 ? person::IN_PROGRESS : person::NOT_STARTED)));
            if ($done && $cert && $cert->state === self::LAPSED) {
                $status = person::OVERDUE;
            }
            $out[] = (object) [
                'courseid' => $courseid,
                'name' => format_string($row->fullname, true, ['context' => \context_system::instance()]),
                'why' => self::why($rule),
                'status' => $status,
                'due' => $due,
                'timecompleted' => $done ?: ($cert->timecompleted ?? 0),
                'lastonly' => !$done && $cert,
                'months' => (int) ($months[$courseid] ?? 0),
                'certexpires' => $cert->expires ?? 0,
                'certstate' => $cert->state ?? '',
                'overdue' => $status === person::OVERDUE && $due && $due < $now ? (int) floor(($now - $due) / DAYSECS) : 0,
            ];
        }
        $rank = [person::OVERDUE => 0, self::DUE_SOON => 1, person::IN_PROGRESS => 2, person::NOT_STARTED => 3,
            person::COMPLETED => 4];
        usort($out, fn($a, $b) => [$rank[$a->status], $a->due, $a->name] <=> [$rank[$b->status], $b->due, $b->name]);
        return $out;
    }

    /**
     * Why a course is required, in plain words.
     *
     * @param array $rule
     * @return string
     */
    public static function why(array $rule): string {
        global $DB;
        $component = 'local_chronifycompliance';
        if (!empty($rule['cohortid'])) {
            $name = $DB->get_field('cohort', 'name', ['id' => $rule['cohortid']]);
            if ($name !== false) {
                return get_string('learnerreport:why:cohort', $component, format_string(
                    $name,
                    true,
                    ['context' => \context_system::instance()]
                ));
            }
        }
        return get_string('learnerreport:why:enrolled', $component);
    }

    /**
     * Certificates held, newest first, with their state.
     *
     * @param int $userid
     * @param int|null $now
     * @return \stdClass[] name, courseid, course, timecompleted, expires, state
     */
    public static function certificates(int $userid, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $rows = $DB->get_records_sql(
            "SELECT ce.id, ce.name, ce.courseid, ce.timecompleted, ce.expires, c.fullname
               FROM {" . certifications::TABLE . "} ce
          LEFT JOIN {course} c ON c.id = ce.courseid
              WHERE ce.pass = :pass AND ce.userid = :userid
           ORDER BY ce.timecompleted DESC",
            ['pass' => dataset::get_complete_pass('certifications'), 'userid' => $userid]
        );
        $options = ['context' => \context_system::instance()];
        $out = [];
        foreach ($rows as $row) {
            $expires = (int) $row->expires;
            $out[] = (object) [
                'name' => format_string($row->name, true, $options),
                'courseid' => (int) $row->courseid,
                'course' => $row->fullname === null ? '' : format_string($row->fullname, true, $options),
                'timecompleted' => (int) $row->timecompleted,
                'expires' => $expires,
                'state' => $expires && $expires < $now ? self::LAPSED : self::VALID,
            ];
        }
        return $out;
    }

    /**
     * What comes up: overdue and lapsed first, then due dates and expiries ahead, soonest first.
     *
     * @param int $userid
     * @param int $limit
     * @param int|null $now
     * @return \stdClass[] time, kind (overdue, due, renews), course, progress
     */
    public static function coming_up(int $userid, int $limit = 5, ?int $now = null): array {
        $now = $now ?? time();
        $items = [];
        foreach (self::required($userid, $now) as $r) {
            if ($r->status === person::OVERDUE) {
                $lapsed = $r->certstate === self::LAPSED;
                $items[] = (object) ['time' => $lapsed && $r->certexpires ? $r->certexpires : $r->due,
                    'kind' => $lapsed ? 'lapsed' : 'overdue', 'course' => $r->name, 'courseid' => $r->courseid];
            } else if ($r->status !== person::COMPLETED && $r->due) {
                $items[] = (object) ['time' => $r->due, 'kind' => 'due', 'course' => $r->name, 'courseid' => $r->courseid];
            }
        }
        foreach (self::certificates($userid, $now) as $c) {
            if ($c->expires && $c->state === self::VALID) {
                $items[] = (object) ['time' => $c->expires, 'kind' => 'renews', 'course' => $c->course ?: $c->name,
                    'courseid' => $c->courseid];
            }
        }
        usort($items, fn($a, $b) => [(int) ($a->time >= $now), $a->time] <=> [(int) ($b->time >= $now), $b->time]);
        return array_slice($items, 0, $limit);
    }
}
