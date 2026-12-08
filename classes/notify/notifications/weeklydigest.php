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

namespace local_chronifycompliance\notify\notifications;

use local_chronifycompliance\notify\item;
use local_chronifycompliance\output\section_dashboard;
use local_chronifycompliance\score\health_score;

/**
 * Weekly course digest: Monday morning, the courses that need a look this week and how last week went, to site
 * administrators.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class weeklydigest extends admin_base {
    /** @var int Courses named in the digest. */
    public const SHOWN = 4;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'weeklydigest';
    }

    /**
     * Weekly.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::WEEKLY;
    }

    /**
     * Defaults: Monday 7:00, skip the week when nothing needs a look.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 7, 'weekday' => 1, 'skipempty' => true] + parent::default_settings();
    }

    /**
     * Skip the week when nothing needs a look.
     *
     * @return string[]
     */
    public function get_options(): array {
        return ['skipempty' => 'notify:weeklydigest:skipempty'];
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'count', 'list', 'lastweek', 'link'];
    }

    /**
     * This week's digest, one per week.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        $week = section_dashboard::export_week(true);
        $rows = $week['rows'] ?? [];
        if (!$rows && !empty($settings['skipempty'])) {
            return [];
        }
        return [new item(
            'd' . date('oW', $now),
            self::admins(),
            self::values($rows, $now),
            new \moodle_url('/local/chronifycompliance/completion.php', ['week' => 'all'])
        )];
    }

    /**
     * Values for the words.
     *
     * @param array $rows Courses that need a look, each with name and detail.
     * @param int $now
     * @return array
     */
    private static function values(array $rows, int $now): array {
        global $DB;
        $lines = [];
        foreach (array_slice($rows, 0, self::SHOWN) as $row) {
            $lines[] = ['name' => $row['name'], 'detail' => $row['detail']];
        }
        $more = max(0, count($rows) - self::SHOWN);
        $completions = $DB->count_records_select(
            \local_chronifycompliance\data\datasets\activity::TABLE_COMPL,
            'timecompleted >= :since',
            ['since' => $now - WEEKSECS]
        );
        $score = health_score::site()->overall;
        $before = health_score::last_week($now);
        $change = $score === null || $before === null ? '' : get_string($score >= $before ? 'notify:weeklydigest:up'
            : 'notify:weeklydigest:down', self::C, abs($score - $before));
        $values = (object) ['completions' => $completions, 'score' => $score, 'change' => $change];
        $lastweek = match (true) {
            $score === null => get_string('notify:weeklydigest:lastweeknoscore', self::C, $completions),
            $change === '' => get_string('notify:weeklydigest:lastweeknochange', self::C, $values),
            default => get_string('notify:weeklydigest:lastweek', self::C, $values),
        };
        $list = implode("\n", array_map(fn($l) => '- ' . $l['name'] . ': ' . $l['detail'], $lines));
        if ($more) {
            $list .= "\n" . get_string('notify:weeklydigest:more', self::C, $more);
        }
        return ['count' => count($rows), 'list' => $list ?: get_string('notify:weeklydigest:nothing', self::C),
            'lastweek' => $lastweek, 'lines' => $lines, 'more' => $more];
    }

    /**
     * The digest as HTML: the courses, how last week went and a link.
     *
     * @param item $item
     * @param \stdClass $user
     * @param array $settings
     * @param string $text
     * @return string|null
     */
    protected function html(item $item, \stdClass $user, array $settings, string $text): ?string {
        global $OUTPUT;
        if (trim((string) $settings['text']) !== '') {
            return null;
        }
        return $OUTPUT->render_from_template('local_chronifycompliance/notify_digest', [
            'firstname' => $user->firstname,
            'headline' => get_string('notify:weeklydigest:headline', self::C, $item->a['count']),
            'lines' => $item->a['lines'],
            'more' => $item->a['more'] ? get_string('notify:weeklydigest:more', self::C, $item->a['more']) : null,
            'lastweek' => $item->a['lastweek'],
            'url' => $item->url->out(false),
        ]);
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        $rows = [];
        foreach (['notready', 'stuck', 'behind'] as $i => $reason) {
            $rows[] = ['name' => get_string('notify:weeklydigest:examplecourse' . ($i + 1), self::C),
                'detail' => get_string('notify:weeklydigest:exampledetail' . ($i + 1), self::C)];
        }
        return new item(
            'sample',
            [(int) $user->id],
            self::values($rows, time()),
            new \moodle_url('/local/chronifycompliance/completion.php', ['week' => 'all'])
        );
    }

    /**
     * Courses that need a look.
     *
     * @param int $now
     * @return array|null
     */
    public function measure(int $now): ?array {
        $week = \local_chronifycompliance\course\week::get(0);
        return ['value' => $week['total'], 'display' => (string) $week['total']];
    }
}
