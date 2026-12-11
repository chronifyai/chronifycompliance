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

namespace local_chronifycompliance\report\reports;

use local_chronifycompliance\data\datasets\activity;
use local_chronifycompliance\report\base_report;
use local_chronifycompliance\report\filters;

/**
 * Active users: how many people use the site each day, and over the last week and month.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activeusers extends base_report {
    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'activeusers';
    }

    /**
     * First in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 10;
    }

    /**
     * Tag on the report's tile in the catalog.
     *
     * @return string
     */
    public function get_tag(): string {
        return self::TAG_LEARNERS;
    }

    /**
     * The headline the catalog watches: shown on the tile and compared with the week before.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 1, 'bad' => 'down'];
    }

    /**
     * Filled by the activity dataset.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'activity';
    }

    /**
     * Daily, weekly and monthly active users.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_headlines(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $today = activity::day_of();
        $dayago = fn(int $days) => activity::day_of(time() - $days * DAYSECS);
        $distinct = fn(int $from, int $to) => (int) $DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid) FROM {' . activity::TABLE_ACTDAY . '} WHERE day >= :from AND day < :to',
            ['from' => $from, 'to' => $to]
        );
        $average = fn(int $from, int $to) => (float) $DB->get_field_sql(
            'SELECT AVG(activeusers) FROM {' . activity::TABLE_SITEDAY . '} WHERE day >= :from AND day < :to',
            ['from' => $from, 'to' => $to]
        );
        $tomorrow = $dayago(-1);
        $from = $filters->get_from_day();
        $daily = $average($from, $today);
        $before = $average($dayago(2 * $filters->period - 1), $from);
        $weekly = $distinct($dayago(6), $tomorrow);
        $monthly = $distinct($dayago(29), $tomorrow);
        return [
            ['label' => get_string('report:activeusers:daily', $component), 'value' => self::number($daily)]
                + self::change($daily, $before),
            ['label' => get_string('report:activeusers:weekly', $component), 'value' => self::number($weekly)]
                + self::change($weekly, $distinct($dayago(13), $dayago(6))),
            ['label' => get_string('report:activeusers:monthly', $component), 'value' => self::number($monthly)]
                + self::change($monthly, $distinct($dayago(59), $dayago(29))),
        ];
    }

    /**
     * Headline: people on the last full day.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        global $DB;
        $last = $DB->get_record_sql(
            'SELECT day, activeusers FROM {' . activity::TABLE_SITEDAY . '} WHERE day < :today ORDER BY day DESC',
            ['today' => activity::day_of()],
            IGNORE_MULTIPLE
        );
        if (!$last) {
            return null;
        }
        $date = \DateTime::createFromFormat('Ymd', (string) $last->day, \core_date::get_server_timezone_object());
        $a = ['count' => self::number((int) $last->activeusers),
            'day' => userdate($date->getTimestamp(), get_string('report:activeusers:headline:day', 'local_chronifycompliance'))];
        $key = (int) $last->activeusers === 1 ? 'report:activeusers:headline:one' : 'report:activeusers:headline';
        return get_string($key, 'local_chronifycompliance', (object) $a);
    }

    /**
     * Daily active users before today, drawn as the trend chart.
     *
     * @param filters $filters
     * @return array|null
     */
    public function get_trend(filters $filters): ?array {
        global $DB;
        $component = 'local_chronifycompliance';
        $rows = $DB->get_records_select_menu(
            activity::TABLE_SITEDAY,
            'day >= :day AND day < :today',
            ['day' => $filters->get_from_day(), 'today' => activity::day_of()],
            'day',
            'day, activeusers'
        );
        if (count($rows) < 2) {
            return null;
        }
        return [
            'title' => get_string('report:activeusers:chart', $component),
            'note' => get_string('report:trend:note', $component, $filters->period),
            'label' => get_string('report:activeusers:col:activeusers', $component),
            'days' => array_map('intval', $rows),
        ];
    }

    /**
     * Active users per day over the period.
     *
     * @param filters $filters
     * @return \core\chart_base|null
     */
    public function get_chart(filters $filters): ?\core\chart_base {
        global $DB;
        $rows = $DB->get_records_select_menu(
            activity::TABLE_SITEDAY,
            'day >= :day',
            ['day' => $filters->get_from_day()],
            'day',
            'day, activeusers'
        );
        if (!$rows) {
            return null;
        }
        $chart = new \core\chart_line();
        $chart->set_title(get_string('report:activeusers:chart', 'local_chronifycompliance'));
        $chart->add_series(new \core\chart_series(
            get_string('report:activeusers:col:activeusers', 'local_chronifycompliance'),
            array_map('intval', array_values($rows))
        ));
        $chart->set_labels(array_map(fn($day) => self::day_label((int) $day), array_keys($rows)));
        return $chart;
    }

    /**
     * One row per day.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $c = fn(string $name, string $type) => ['name' => $name, 'field' => '{alias}.' . $name, 'type' => $type,
            'title' => new \lang_string('report:activeusers:col:' . $name, 'local_chronifycompliance')];
        return [
            'table' => activity::TABLE_SITEDAY,
            'where' => '{alias}.day >= :from',
            'params' => ['from' => $filters->get_from_day()],
            'columns' => [
                $c('day', self::DAY),
                $c('activeusers', self::INT),
                ['name' => 'hours', 'title' => new \lang_string('report:activeusers:col:hours', 'local_chronifycompliance'),
                    'type' => self::INT, 'field' => self::site_day_sql('seconds'),
                    'format' => fn($v) => $v === null ? '' : self::number(round((int) $v / HOURSECS))],
                $c('logins', self::INT),
                $c('failedlogins', self::INT),
                $c('events', self::INT),
                $c('completions', self::INT),
            ],
            'sort' => ['day', SORT_DESC],
        ];
    }

    /**
     * Under the chart: recent completions, courses by completion rate, learners by days active.
     *
     * @param filters $filters
     * @return array|null
     */
    public function get_extras(filters $filters): ?array {
        return [
            'recent' => self::recent_completions(8),
            'recentall' => (new \moodle_url(
                '/local/chronifycompliance/reports.php',
                ['report' => 'completionrates', 'period' => $filters->period]
            ))->out(false),
            'distributions' => [
                self::completion_distribution(),
                self::engagement_distribution($filters),
            ],
        ];
    }

    /**
     * The detail table is long; it stays available through Export.
     *
     * @return bool
     */
    public function show_table(): bool {
        return false;
    }

    /**
     * The latest course completions.
     *
     * @param int $limit
     * @param int|null $now
     * @return array
     */
    public static function recent_completions(int $limit, ?int $now = null): array {
        global $DB;
        $today = usergetmidnight($now ?? time());
        $rows = $DB->get_records_select(
            activity::TABLE_COMPL,
            'timecompleted > 0',
            [],
            'timecompleted DESC, id DESC',
            'id, courseid, userid, timecompleted',
            0,
            $limit
        );
        if (!$rows) {
            return [];
        }
        $userids = array_unique(array_map(fn($row) => (int) $row->userid, $rows));
        $courseids = array_unique(array_map(fn($row) => (int) $row->courseid, $rows));
        $namefields = \core_user\fields::for_name()->get_sql('', false, '', '', false)->selects;
        $users = $DB->get_records_list('user', 'id', $userids, '', 'id, deleted, ' . $namefields);
        $courses = $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname');
        $items = [];
        foreach ($rows as $row) {
            $user = $users[$row->userid] ?? null;
            $course = $courses[$row->courseid] ?? null;
            if (!$user || $user->deleted || !$course) {
                continue;
            }
            $items[] = [
                // Today's show the time; older ones the date too, for example Feb 10, 2026 9:16 PM.
                'time' => userdate((int) $row->timecompleted, (int) $row->timecompleted >= $today
                    ? get_string('strftimetime', 'langconfig')
                    : get_string('report:activeusers:recent:when', 'local_chronifycompliance')),
                'date' => userdate((int) $row->timecompleted, get_string('strftimedatetimeshort', 'langconfig')),
                'name' => fullname($user),
                'course' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
                'url' => (new \moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id]))->out(false),
            ];
        }
        return $items;
    }

    /**
     * Courses with enrolments, by the share of active enrolments that are complete.
     *
     * @return array
     */
    public static function completion_distribution(): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $pass = \local_chronifycompliance\data\dataset::get_complete_pass('enrolments');
        $enrolled = $DB->get_records_sql_menu(
            'SELECT courseid, SUM(active) FROM {local_chronifycompliance_enrolfact} WHERE pass = :pass GROUP BY courseid',
            ['pass' => $pass]
        );
        $completed = $DB->get_records_sql_menu(
            'SELECT courseid, COUNT(1) FROM {' . activity::TABLE_COMPL . '} WHERE timecompleted > 0 GROUP BY courseid'
        );
        $buckets = ['0' => 0, '1-25' => 0, '26-50' => 0, '51-75' => 0, '76-99' => 0, '100' => 0];
        foreach ($enrolled as $courseid => $active) {
            if ((int) $active <= 0) {
                continue;
            }
            $rate = min(100, (int) floor(100 * (int) ($completed[$courseid] ?? 0) / (int) $active));
            $key = $rate === 0 ? '0' : ($rate <= 25 ? '1-25' : ($rate <= 50 ? '26-50' : ($rate <= 75 ? '51-75'
                : ($rate < 100 ? '76-99' : '100'))));
            $buckets[$key]++;
        }
        $total = array_sum($buckets);
        return self::distribution(
            get_string('report:activeusers:compdist', $component),
            get_string('report:activeusers:compdist:desc', $component),
            $buckets,
            'report:activeusers:compdist:',
            ['0' => 'grey', '100' => 'lime'],
            $total ? get_string('report:activeusers:compdist:note', $component, ['done' => self::number($buckets['100']),
                'total' => self::number($total)]) : null
        );
    }

    /**
     * Active accounts by the number of days they were active in the period.
     *
     * @param filters $filters
     * @return array
     */
    public static function engagement_distribution(filters $filters): array {
        global $DB, $CFG;
        $component = 'local_chronifycompliance';
        $rows = $DB->get_records_sql_menu(
            'SELECT days, COUNT(1)
               FROM (SELECT userid, COUNT(DISTINCT day) AS days
                       FROM {' . activity::TABLE_ACTDAY . '}
                      WHERE day >= :day
                   GROUP BY userid) d
           GROUP BY days',
            ['day' => $filters->get_from_day()]
        );
        $buckets = ['0' => 0, '1-2' => 0, '3-5' => 0, '6-10' => 0, '11-20' => 0, '21plus' => 0];
        $active = 0;
        foreach ($rows as $days => $users) {
            $days = (int) $days;
            $key = $days <= 2 ? '1-2' : ($days <= 5 ? '3-5' : ($days <= 10 ? '6-10' : ($days <= 20 ? '11-20' : '21plus')));
            $buckets[$key] += (int) $users;
            $active += (int) $users;
        }
        $accounts = $DB->count_records_select(
            'user',
            'deleted = 0 AND suspended = 0 AND id <> :guest',
            ['guest' => $CFG->siteguest ?? 0]
        );
        $buckets['0'] = max(0, $accounts - $active);
        $top = array_keys($buckets, max(array_slice($buckets, 1, null, true)))[0] ?? null;
        return self::distribution(
            get_string('report:activeusers:engdist', $component),
            get_string('report:activeusers:engdist:desc', $component, $filters->period),
            $buckets,
            'report:activeusers:engdist:',
            ['0' => 'grey', '21plus' => 'lime'],
            $active ? get_string(
                'report:activeusers:engdist:note',
                $component,
                get_string('report:activeusers:engdist:' . $top, $component)
            ) : null
        );
    }

    /**
     * Template data of one distribution: bars as wide as their share of the largest bucket.
     *
     * @param string $title
     * @param string $description
     * @param int[] $buckets Bucket key => count.
     * @param string $labelprefix Language string prefix of the bucket labels.
     * @param string[] $fills Bucket key => fill for buckets that are not ink.
     * @param string|null $note
     * @return array
     */
    private static function distribution(
        string $title,
        string $description,
        array $buckets,
        string $labelprefix,
        array $fills,
        ?string $note
    ): array {
        $max = max(1, max($buckets));
        $bars = [];
        $parts = [];
        foreach ($buckets as $key => $count) {
            $label = get_string($labelprefix . $key, 'local_chronifycompliance');
            $bars[] = ['label' => $label, 'value' => self::number($count), 'width' => round(100 * $count / $max, 1),
                'fill' => $fills[$key] ?? 'ink'];
            $parts[] = $label . ' ' . self::number($count);
        }
        return ['title' => $title, 'description' => $description, 'bars' => $bars, 'note' => $note,
            'label' => $title . ': ' . implode(', ', $parts)];
    }

    /**
     * A figure of the day from the sitetime dataset.
     *
     * @param string $column seconds or mediansession.
     * @return string
     */
    private static function site_day_sql(string $column): string {
        $pass = (int) \local_chronifycompliance\data\dataset::get_complete_pass('sitetime');
        return "(SELECT st.{$column} FROM {" . \local_chronifycompliance\data\datasets\sitetime::TABLE . "} st
                  WHERE st.pass = {$pass} AND st.day = {alias}.day)";
    }

    /**
     * Reports about the whole site are for leaders only.
     *
     * @return string[]
     */
    public function get_roles(): array {
        return [];
    }
}
