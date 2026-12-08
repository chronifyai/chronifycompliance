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

use local_chronifycompliance\data\datasets\dropoff as dataset;
use local_chronifycompliance\report\design;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\filters;

/**
 * Drop off points: the activity where learners stop before going quiet, per course. Built from the RepDropoff design
 * board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dropoff extends designed_report {
    /** @var int[] Days away after which a learner has stopped. */
    public const AWAY = [7, 14, 30];
    /** @var int Days away by default. */
    public const DEFAULT_AWAY = 14;
    /** @var int Courses offered in the Course dropdown. */
    private const MAX_COURSES = 300;

    /**
     * Report id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'dropoff';
    }

    /**
     * Position in the list.
     *
     * @return int
     */
    public function get_order(): int {
        return 16;
    }

    /**
     * Dataset that fills the report.
     *
     * @return string
     */
    public function get_dataset(): string {
        return 'dropoff';
    }

    /**
     * Design board.
     *
     * @return string
     */
    public function get_board(): string {
        return 'RepDropoff';
    }

    /**
     * The catalog watches learners who stopped part way.
     *
     * @return array|null
     */
    public function get_watch(): ?array {
        return ['index' => 2, 'bad' => 'up'];
    }

    /**
     * A picture of where learners are now: no period.
     *
     * @return bool
     */
    public function has_period(): bool {
        return false;
    }

    /**
     * Course shown: the one chosen, else the one with the most starters.
     *
     * @param filters $filters
     * @return \stdClass|null The course row of the last pass, with the course name.
     */
    private function course(filters $filters): ?\stdClass {
        global $DB;
        static $cache = [];
        $chosen = (int) self::extra($filters, 'course');
        $key = $this->pass() . '-' . $chosen;
        if (array_key_exists($key, $cache) && !PHPUNIT_TEST) {
            return $cache[$key];
        }
        $sql = "SELECT d.*, c.fullname
                  FROM {" . dataset::TABLE_COURSE . "} d
                  JOIN {course} c ON c.id = d.courseid
                 WHERE d.pass = :pass" . ($chosen ? ' AND d.courseid = :course' : '') . "
              ORDER BY d.started DESC, d.courseid";
        $rows = $DB->get_records_sql($sql, ['pass' => $this->pass(), 'course' => $chosen], 0, 1);
        return $cache[$key] = $rows ? reset($rows) : null;
    }

    /**
     * Days away chosen.
     *
     * @param filters $filters
     * @return int
     */
    private static function away(filters $filters): int {
        $days = (int) self::extra($filters, 'away', (string) self::DEFAULT_AWAY);
        return in_array($days, self::AWAY, true) ? $days : self::DEFAULT_AWAY;
    }

    /**
     * Course, and days away.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_selects(filters $filters): array {
        global $DB;
        $component = 'local_chronifycompliance';
        $course = $this->course($filters);
        $courses = $DB->get_records_sql(
            "SELECT d.courseid, c.fullname
               FROM {" . dataset::TABLE_COURSE . "} d
               JOIN {course} c ON c.id = d.courseid
              WHERE d.pass = :pass
           ORDER BY c.fullname, d.courseid",
            ['pass' => $this->pass()],
            0,
            self::MAX_COURSES
        );
        $options = [];
        foreach ($courses as $c) {
            $options[] = ['value' => (string) $c->courseid, 'label' => self::course_text($c->fullname)];
        }
        $away = [];
        foreach (self::AWAY as $days) {
            $away[] = ['value' => (string) $days, 'label' => get_string('report:dropoff:away:option', $component, $days)];
        }
        return [
            ['name' => 'course', 'label' => get_string('report:dropoff:course', $component),
                'options' => design::mark($options, $course ? (string) $course->courseid : '')],
            ['name' => 'away', 'label' => get_string('report:dropoff:away', $component),
                'options' => design::mark($away, (string) self::away($filters))],
        ];
    }

    /**
     * Learners of the course who stopped part way: not at the end and away for the days chosen.
     *
     * @param filters $filters
     * @param int $courseid
     * @return int
     */
    private function stopped(filters $filters, int $courseid): int {
        global $DB;
        return $DB->count_records_select(
            dataset::TABLE,
            'pass = :pass AND courseid = :course AND furthest < steps AND lastseen < :away',
            ['pass' => $this->pass(), 'course' => $courseid, 'away' => time() - self::away($filters) * DAYSECS]
        );
    }

    /**
     * Headline: where learners of the course stop.
     *
     * @param filters $filters
     * @return string|null
     */
    public function get_headline(filters $filters): ?string {
        $component = 'local_chronifycompliance';
        $course = $this->course($filters);
        if (!$course || !(int) $course->started) {
            return get_string('report:dropoff:headline:none', $component);
        }
        $a = ['course' => self::course_text($course->fullname), 'activity' => (string) $course->dropname,
            'percent' => (int) round($course->dropcount / $course->started * 100)];
        return get_string('report:dropoff:headline' . ((int) $course->dropcount ? '' : ':nodrop'), $component, $a);
    }

    /**
     * Started, reached the end, stopped part way, biggest drop.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_numbers(filters $filters): array {
        $s = fn($id, $a = null) => get_string('report:dropoff:' . $id, 'local_chronifycompliance', $a);
        $course = $this->course($filters);
        $started = $course ? (int) $course->started : 0;
        $finished = $course ? (int) $course->finished : 0;
        $stopped = $course ? $this->stopped($filters, (int) $course->courseid) : 0;
        $share = fn($n) => $started ? $s('ofstarters', (int) round($n / $started * 100)) : '';
        return [
            ['label' => $s('started'), 'value' => self::number($started), 'sub' => '', 'tone' => 'info'],
            ['label' => $s('finished'), 'value' => self::number($finished), 'sub' => $share($finished), 'tone' => 'info'],
            ['label' => $s('stopped'), 'value' => self::number($stopped), 'sub' => $share($stopped), 'tone' => 'crit'],
            ['label' => $s('biggest'), 'value' => $course && (int) $course->dropcount ? (string) $course->dropname : '-',
                'sub' => $course && (int) $course->dropcount ? $s('biggest:sub', self::number($course->dropcount)) : '',
                'tone' => 'crit'],
        ];
    }

    /**
     * Where learners stop.
     *
     * @param filters $filters
     * @return array[]
     */
    public function get_cards(filters $filters): array {
        global $DB;
        $s = fn($id, $a = null) => get_string('report:dropoff:' . $id, 'local_chronifycompliance', $a);
        $course = $this->course($filters);
        $steps = $course ? $DB->get_records(
            dataset::TABLE_STEP,
            ['pass' => $this->pass(), 'courseid' => $course->courseid],
            'position',
            'id, name, reached'
        ) : [];
        $rows = array_map(fn($step) => [(string) $step->name, (int) $step->reached], array_values($steps));
        $note = '';
        if ($course && (int) $course->dropcount) {
            $others = (int) $course->started - (int) $course->finished - (int) $course->dropcount;
            if ((int) $course->dropcount > $others) {
                $note = $s('card:steps:note', (string) $course->dropname);
            }
        }
        return [[
            'ratio' => null,
            'cards' => [[
                'title' => $s('card:steps'),
                'sub' => $s('card:steps:sub'),
                'note' => $note,
                'notelink' => $course && $note ? ['text' => $s('card:steps:content'), 'url' => (new \moodle_url(
                    '/local/chronifycompliance/course.php',
                    ['id' => (int) $course->courseid, 'tab' => 'content']
                ))->out(false)] : null,
                'chart' => design::steps($rows, $s('card:steps:started'), $s('card:steps:stopped')),
            ]],
        ]];
    }

    /**
     * One row per course.
     *
     * @param filters $filters
     * @return array
     */
    public function get_table(filters $filters): array {
        $title = fn(string $name) => new \lang_string('report:dropoff:col:' . $name, 'local_chronifycompliance');
        return [
            'table' => dataset::TABLE_COURSE,
            'joins' => ['LEFT JOIN {course} lccc ON lccc.id = {alias}.courseid',
                'LEFT JOIN {course_categories} lcck ON lcck.id = lccc.category'],
            'where' => '{alias}.pass = :pass',
            'params' => ['pass' => $this->pass()],
            'columns' => [
                ['name' => 'course', 'title' => $title('course'), 'type' => self::TEXT, 'field' => 'lccc.fullname',
                    'link' => ['url' => '/local/chronifycompliance/reports.php', 'param' => 'x[course]',
                        'field' => '{alias}.courseid', 'params' => ['report' => 'dropoff']],
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'category', 'title' => $title('category'), 'type' => self::TEXT, 'field' => 'lcck.name',
                    'format' => fn($v) => self::course_text($v)],
                ['name' => 'started', 'title' => $title('started'), 'type' => self::INT, 'field' => '{alias}.started'],
                ['name' => 'finished', 'title' => $title('finished'), 'type' => self::PERCENT,
                    'field' => 'CASE WHEN {alias}.started > 0 THEN 100.0 * {alias}.finished / {alias}.started ELSE 0 END'],
                ['name' => 'drop', 'title' => $title('drop'), 'type' => self::TEXT, 'field' => '{alias}.dropname',
                    'format' => fn($v) => (string) $v],
                ['name' => 'stoppedthere', 'title' => $title('stoppedthere'), 'type' => self::INT, 'field' => '{alias}.dropcount'],
                ['name' => 'time', 'title' => $title('time'), 'type' => self::INT, 'right' => true,
                    'field' => self::usual_time_sql('medianstopped', '{alias}.courseid'),
                    'format' => fn($v) => (int) $v > 0 ? self::active_time((int) $v) : ''],
            ],
            'sort' => ['stoppedthere', SORT_DESC],
        ];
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
