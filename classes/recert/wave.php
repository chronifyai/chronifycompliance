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

namespace local_chronifycompliance\recert;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\certifications;
use local_chronifycompliance\local\renewals;
use moodle_url;

/**
 * The renewal wave: completions of courses with a renewal period that come due in the next 90 days, by calendar month
 * and by course, split by whether Reset when due is on. Read from the certifications dataset.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wave {
    /** @var int Days ahead. */
    public const DAYS = 90;
    /** @var int Courses listed. */
    public const ROWS = 3;
    /** @var int Height of the tallest bar, pixels. */
    public const BAR = 140;
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Who comes due, by month and course.
     *
     * @param int $now
     * @param array|null $where [sql on alias c, params] limiting the rows (the person's scope), or null for every row.
     * @return array total, on (due in courses with Reset when due on), months (label, name, on, off, total), courses
     *     (course id => total, months (count per month), on)
     */
    public static function get(int $now, ?array $where = null): array {
        global $DB;
        $end = $now + self::DAYS * DAYSECS;
        $tz = \core_date::get_server_timezone_object();
        $month = (new \DateTime('@' . $now))->setTimezone($tz)->modify('first day of this month midnight');
        $bounds = [];
        $months = [];
        while ($month->getTimestamp() < $end) {
            $next = (clone $month)->modify('+1 month');
            $bounds[] = $next->getTimestamp();
            $months[] = ['label' => \core_text::strtoupper(userdate($month->getTimestamp(), '%b')),
                'name' => userdate($month->getTimestamp(), '%B'), 'on' => 0, 'off' => 0, 'total' => 0];
            $month = $next;
        }
        $cases = [];
        $params = ['pass' => dataset::get_complete_pass('certifications'), 'now' => $now, 'end' => $end,
            'kind' => 'c%'];
        foreach ($bounds as $i => $bound) {
            $after = $i ? " AND c.expires >= :a{$i}" : '';
            $cases[] = "COALESCE(SUM(CASE WHEN c.expires < :b{$i}{$after} THEN 1 ELSE 0 END), 0) AS m{$i}";
            $params["b{$i}"] = $bound;
            if ($i) {
                $params["a{$i}"] = $bounds[$i - 1];
            }
        }
        [$wsql, $wparams] = $where ?? ['1 = 1', []];
        $rows = $DB->get_records_sql(
            "SELECT c.courseid, COUNT(1) AS total, " . implode(', ', $cases) . "
               FROM {" . certifications::TABLE . "} c
              WHERE c.pass = :pass AND " . $DB->sql_like('c.certkey', ':kind') . " AND c.expires > :now AND c.expires <= :end
                    AND {$wsql}
           GROUP BY c.courseid",
            $params + $wparams
        );
        $resets = renewals::resets();
        $periods = renewals::get();
        $courses = [];
        $total = 0;
        $on = 0;
        foreach ($rows as $row) {
            $id = (int) $row->courseid;
            $ison = isset($resets[$id]) && isset($periods[$id]);
            $counts = [];
            foreach (array_keys($months) as $i) {
                $counts[$i] = (int) $row->{'m' . $i};
                $months[$i][$ison ? 'on' : 'off'] += $counts[$i];
                $months[$i]['total'] += $counts[$i];
            }
            $courses[$id] = ['total' => (int) $row->total, 'months' => $counts, 'on' => $ison];
            $total += (int) $row->total;
            $on += $ison ? (int) $row->total : 0;
        }
        uasort($courses, fn($a, $b) => $b['total'] <=> $a['total']);
        return ['total' => $total, 'on' => $on, 'months' => $months, 'courses' => $courses];
    }

    /**
     * The wave for the person viewing: everyone for a site administrator, else their courses and people.
     *
     * @param int $now
     * @return array As get().
     */
    public static function for_user(int $now): array {
        $scope = \local_chronifycompliance\local\scope::for_user();
        if ($scope->site) {
            return self::get($now);
        }
        return self::get($now, \local_chronifycompliance\report\filters::within_scope(
            $scope->course_sql('c.courseid'),
            $scope->user_sql('c.userid')
        ));
    }

    /**
     * Template context: the sentence, the bars, the busiest courses and what Reset when due covers.
     *
     * @param array $w From get().
     * @return array|null Null when nobody comes due.
     */
    public static function export(array $w): ?array {
        global $DB;
        if (!$w['total']) {
            return null;
        }
        $max = max(array_column($w['months'], 'total')) ?: 1;
        $bars = [];
        $busiest = 0;
        foreach ($w['months'] as $i => $m) {
            $bars[] = ['label' => $m['label'], 'display' => number_format($m['total']),
                'on' => (int) round($m['on'] * self::BAR / $max), 'off' => (int) round($m['off'] * self::BAR / $max)];
            if ($m['total'] > $w['months'][$busiest]['total']) {
                $busiest = $i;
            }
        }
        // The course that brings most of the busiest month.
        $top = null;
        foreach ($w['courses'] as $id => $c) {
            if (!$top || $c['months'][$busiest] > $w['courses'][$top]['months'][$busiest]) {
                $top = $id;
            }
        }
        $ids = array_slice(array_keys($w['courses']), 0, self::ROWS);
        $names = $DB->get_records_list('course', 'id', array_unique(array_merge($ids, [$top])), '', 'id, fullname');
        $name = fn($id) => isset($names[$id]) ? format_string(
            $names[$id]->fullname,
            true,
            ['context' => \context_course::instance($id)]
        ) : '';
        $setup = (new moodle_url('/local/chronifycompliance/renewals.php'))->out(false);
        $rows = [];
        foreach ($ids as $id) {
            $c = $w['courses'][$id];
            $peak = array_keys($c['months'], max($c['months']))[0];
            $rows[] = ['name' => $name($id), 'total' => number_format($c['total']), 'month' => $w['months'][$peak]['name'],
                'on' => $c['on'], 'url' => (new moodle_url('/local/chronifycompliance/course.php', ['id' => $id,
                    'tab' => 'training']))->out(false), 'setupurl' => $setup];
        }
        $month = $w['months'][$busiest];
        $a = (object) ['month' => $month['name'], 'count' => number_format($month['total']),
            'course' => $name($top), 'incourse' => number_format($w['courses'][$top]['months'][$busiest]),
            'total' => number_format($w['total'])];
        $off = $w['total'] - $w['on'];
        return [
            'total' => number_format($w['total']),
            'busy' => get_string('wave:busy', self::C, $a),
            'busyshort' => get_string('wave:busyshort', self::C, $a),
            'bars' => $bars,
            'rows' => $rows,
            'covered' => $w['on'] ? get_string(
                $off ? 'wave:covered' : 'wave:coveredall',
                self::C,
                (object) ['on' => number_format($w['on']), 'off' => number_format($off)]
            )
                : get_string('wave:coverednone', self::C),
            'setupurl' => $setup,
            'reporturl' => (new moodle_url('/local/chronifycompliance/reports.php', ['report' => 'certifications']))->out(false),
        ];
    }

    /**
     * Small bars for one course on the Renewal periods page, with its total.
     *
     * @param array $w From get().
     * @param int $courseid
     * @return array|null bars (label, height), total
     */
    public static function mini(array $w, int $courseid): ?array {
        if (!isset($w['courses'][$courseid])) {
            return null;
        }
        $c = $w['courses'][$courseid];
        // One scale for every course, so the busy courses stand out.
        $max = max(array_map(fn($x) => max($x['months']), $w['courses'])) ?: 1;
        $bars = [];
        foreach ($c['months'] as $i => $count) {
            $bars[] = ['label' => \core_text::substr($w['months'][$i]['label'], 0, 1),
                'height' => $count ? max(2, (int) round($count * 27 / $max)) : 0];
        }
        return ['bars' => $bars, 'total' => number_format($c['total'])];
    }
}
