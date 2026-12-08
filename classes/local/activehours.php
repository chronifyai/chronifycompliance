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

namespace local_chronifycompliance\local;

/**
 * When each person is usually active: their events by hour of the week over the last 60 days, read from the standard
 * log by the weekly task note_patterns in batches of people, kept in the activehour table. Used for Usually active on
 * the learner report and to send prepared messages at each person's usual time.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activehours {
    /** @var string Table. */
    public const TABLE = 'local_chronifycompliance_activehour';
    /** @var int Days read. */
    public const DAYS = 60;
    /** @var int People per batch. */
    public const BATCH = 1000;
    /** @var int Events a person needs before their usual time is known. */
    public const MIN_EVENTS = 20;
    /** @var int Hours in a week. */
    public const HOURS = 168;

    /**
     * Read the last 60 days of the log, a batch of people at a time, and keep each person's hours.
     *
     * @param int|null $now
     * @return int People kept.
     */
    public static function note(?int $now = null): int {
        global $DB, $CFG;
        $now ??= time();
        $since = $now - self::DAYS * DAYSECS;
        $guest = (int) ($CFG->siteguest ?? 0);
        $tz = \core_date::get_server_timezone_object();
        $slots = [];
        $kept = 0;
        $after = 0;
        while (true) {
            $ids = array_keys($DB->get_records_sql(
                "SELECT id FROM {user} WHERE id > :after AND deleted = 0 ORDER BY id",
                ['after' => $after],
                0,
                self::BATCH
            ));
            if (!$ids) {
                break;
            }
            $first = (int) reset($ids);
            $after = (int) end($ids);
            $range = ['first' => $first, 'last' => $after];
            $rows = $DB->get_recordset_sql(
                "SELECT userid, FLOOR(timecreated / 3600) AS h, COUNT(1) AS n
                   FROM {logstore_standard_log}
                  WHERE userid >= :first AND userid <= :last AND timecreated >= :since AND timecreated <= :now
               GROUP BY userid, FLOOR(timecreated / 3600)",
                $range + ['since' => $since, 'now' => $now]
            );
            $counts = [];
            foreach ($rows as $r) {
                $user = (int) $r->userid;
                if ($user === $guest) {
                    continue;
                }
                $hour = (int) $r->h;
                // The hour of the week in the site time zone, worked out once per absolute hour.
                if (!isset($slots[$hour])) {
                    $d = (new \DateTime('@' . ($hour * HOURSECS)))->setTimezone($tz);
                    $slots[$hour] = ((int) $d->format('N') - 1) * 24 + (int) $d->format('G');
                }
                $counts[$user] ??= array_fill(0, self::HOURS, 0);
                $counts[$user][$slots[$hour]] += (int) $r->n;
            }
            $rows->close();
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records_select(self::TABLE, 'userid >= :first AND userid <= :last', $range);
            $records = [];
            foreach ($counts as $user => $list) {
                $total = array_sum($list);
                $records[] = ['userid' => $user, 'counts' => implode(',', $list), 'total' => $total,
                    'usualhour' => $total >= self::MIN_EVENTS ? self::peak_hour($list) : -1, 'timemodified' => $now];
            }
            if ($records) {
                $DB->insert_records(self::TABLE, $records);
            }
            $transaction->allow_commit();
            $kept += count($records);
        }
        // People deleted since the last run.
        $DB->delete_records_select(self::TABLE, 'NOT EXISTS (SELECT 1 FROM {user} u WHERE u.id = userid AND u.deleted = 0)');
        return $kept;
    }

    /**
     * The hour of the day with most events across the week.
     *
     * @param int[] $counts 168 counts.
     * @return int
     */
    public static function peak_hour(array $counts): int {
        $byhour = array_fill(0, 24, 0);
        foreach ($counts as $slot => $n) {
            $byhour[$slot % 24] += $n;
        }
        return (int) array_keys($byhour, max($byhour))[0];
    }

    /**
     * A person's hours, or null when not kept.
     *
     * @param int $userid
     * @return \stdClass|null counts (168 ints), total, usualhour
     */
    public static function get(int $userid): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['userid' => $userid]);
        if (!$record) {
            return null;
        }
        $record->counts = array_map('intval', explode(',', (string) $record->counts));
        return $record;
    }

    /**
     * The usual hour of each of these people, those known only.
     *
     * @param int[] $userids
     * @return int[] User id => hour of the day.
     */
    public static function usual_hours(array $userids): array {
        global $DB;
        $out = [];
        foreach (array_chunk(array_values(array_unique($userids)), 1000) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
            $out += array_map('intval', $DB->get_records_select_menu(
                self::TABLE,
                "userid {$insql} AND usualhour >= 0",
                $params,
                '',
                'userid, usualhour'
            ));
        }
        return $out;
    }

    /**
     * The next time at an hour of the day, within 24 hours, in the site time zone.
     *
     * @param int $hour
     * @param int $now
     * @return int
     */
    public static function next_at(int $hour, int $now): int {
        $tz = \core_date::get_server_timezone_object();
        $at = (new \DateTime('@' . $now))->setTimezone($tz)->setTime($hour, 0);
        if ($at->getTimestamp() <= $now) {
            $at->modify('+1 day');
        }
        return $at->getTimestamp();
    }

    /**
     * Usually active, as the learner report's Time tab draws it: a 7 by 24 grid and a sentence.
     *
     * @param int $userid
     * @param string $firstname
     * @param int $now
     * @return array|null rows (day, cells with level 0 to 3), text; null when not known.
     */
    public static function export(int $userid, string $firstname, int $now): ?array {
        $h = self::get($userid);
        if (!$h || (int) $h->usualhour < 0) {
            return null;
        }
        $max = max($h->counts) ?: 1;
        $rows = [];
        $days = [];
        for ($day = 0; $day < 7; $day++) {
            $cells = [];
            $sum = 0;
            for ($hour = 0; $hour < 24; $hour++) {
                $n = $h->counts[$day * 24 + $hour];
                $sum += $n;
                $cells[] = ['level' => $n ? min(3, (int) ceil($n / $max * 3)) : 0];
            }
            $days[$day] = $sum;
            $label = \core_text::strtoupper(userdate(gmmktime(12, 0, 0, 1, 1, 2024) + $day * DAYSECS, '%a', 'UTC'));
            $rows[] = ['day' => $label, 'cells' => $cells];
        }
        // The busiest days: those within two thirds of the busiest, as a run when they follow each other.
        $top = max($days) ?: 1;
        $busy = array_keys(array_filter($days, fn($n) => $n >= $top * 2 / 3));
        $names = array_map(fn($d) => userdate(gmmktime(12, 0, 0, 1, 1, 2024) + $d * DAYSECS, '%A', 'UTC'), $busy);
        $run = count($busy) > 2 && end($busy) - $busy[0] === count($busy) - 1;
        $a = (object) [
            'days' => $run ? get_string(
                'activehours:range',
                'local_chronifycompliance',
                (object) ['from' => reset($names), 'to' => end($names)]
            ) : implode(', ', $names),
            'from' => self::hour_label((int) $h->usualhour),
            'to' => self::hour_label(((int) $h->usualhour + 2) % 24),
            'name' => $firstname,
            'send' => userdate(self::next_at((int) $h->usualhour, $now), get_string('strftimetime', 'langconfig')),
        ];
        return ['rows' => $rows, 'text' => get_string('activehours:text', 'local_chronifycompliance', $a)];
    }

    /**
     * An hour of the day as the site writes times (7 PM).
     *
     * @param int $hour
     * @return string
     */
    private static function hour_label(int $hour): string {
        return trim(userdate(gmmktime($hour, 0, 0, 1, 1, 2024), '%l %p', 'UTC'));
    }
}
