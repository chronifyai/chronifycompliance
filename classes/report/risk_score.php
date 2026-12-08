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

namespace local_chronifycompliance\report;

/**
 * Risk score of an enrolment, 0 to 100: how likely the learner is to stall in the course.
 *
 * The sum of seven parts, each with points and a threshold set in the settings (defaults below): days since the
 * learner last opened the course, how far behind the expected pace they are, never started, no recent activity,
 * missed deadlines, quiz grades falling below the learner's own earlier average, and no activity in their first week.
 * When the points do not add up to 100 the score is scaled back to 0 to 100. Completed enrolments have no score.
 * Each part keeps the facts behind it, so a page can say why in plain words; profile fields are never part of it.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class risk_score {
    /** @var array Settings and their defaults. */
    public const DEFAULTS = [
        'risk_missed_points' => 15,
        'risk_missed_count' => 2,
        'risk_access_points' => 30,
        'risk_access_days' => 30,
        'risk_quiz_points' => 10,
        'risk_quiz_gap' => 20,
        'risk_pace_points' => 20,
        'risk_pace_gap' => 50,
        'risk_notstarted_points' => 15,
        'risk_quiet_points' => 5,
        'risk_quiet_days' => 14,
        'risk_weekone_points' => 5,
        'risk_weekone_days' => 30,
        'risk_band_medium' => 40,
        'risk_band_high' => 70,
        'access_risk_days' => 30,
    ];
    /** @var array Defaults of the four parts before step V1, replaced on upgrade when a site still had them. */
    public const OLD_DEFAULTS = [
        'risk_access_points' => 40,
        'risk_pace_points' => 30,
        'risk_notstarted_points' => 20,
        'risk_quiet_points' => 10,
    ];
    /** @var string[] Parts in the order they are shown, each with the setting holding its points. */
    public const PARTS = [
        'missed' => 'risk_missed_points',
        'access' => 'risk_access_points',
        'quiztrend' => 'risk_quiz_points',
        'pace' => 'risk_pace_points',
        'notstarted' => 'risk_notstarted_points',
        'quiet' => 'risk_quiet_points',
        'weekone' => 'risk_weekone_points',
    ];
    /** @var int Days after the start that count as the first week. */
    public const WEEK_DAYS = 7;
    /** @var int Quiz attempts needed before the quiz trend counts: the last two and at least one before them. */
    public const QUIZ_ATTEMPTS = 3;
    /** @var int Reasons kept per enrolment. */
    public const MAX_REASONS = 3;
    /** @var string Band below Medium. */
    public const LOW = 'low';
    /** @var string Band from Medium up to High. */
    public const MEDIUM = 'medium';
    /** @var string Band from High. */
    public const HIGH = 'high';

    /** @var int[] Settings in use. */
    private array $settings;

    /**
     * Load the settings, falling back to the defaults.
     *
     * @param array|null $settings For tests: settings to use instead of the stored ones.
     */
    public function __construct(?array $settings = null) {
        $stored = $settings ?? (array) get_config('local_chronifycompliance');
        $this->settings = [];
        foreach (self::DEFAULTS as $name => $default) {
            $value = $stored[$name] ?? '';
            $this->settings[$name] = is_numeric($value) && $value >= 0 ? (int) $value : $default;
        }
    }

    /**
     * A setting in use.
     *
     * @param string $name
     * @return int
     */
    public function get(string $name): int {
        return $this->settings[$name];
    }

    /**
     * The parts of one enrolment's score, with the facts behind each.
     *
     * @param \stdClass $e With timeenrolled, timecompleted, progress (0 to 100), lastaccess (last time the learner
     *                     opened the course, 0 if never), lastactivity (last activity completion change, 0 if none),
     *                     startdate and enddate of the course; optional missed (deadlines missed), quizlast and
     *                     quizearlier (average score in percent of the last two quiz attempts and of the ones before,
     *                     null when too few), firstseen (first time the learner opened an activity, 0 if never, null or
     *                     missing when not known) and
     *                     weekstart (start of the term, when later than the enrolment).
     * @param int|null $now
     * @return array|null Part => ['points' => float, 'max' => int, 'facts' => array], null when completed.
     */
    public function parts(\stdClass $e, ?int $now = null): ?array {
        $now ??= time();
        if ((int) $e->timecompleted > 0) {
            return null;
        }
        $s = $this->settings;
        $parts = [];
        foreach (self::PARTS as $part => $setting) {
            $parts[$part] = ['points' => 0.0, 'max' => $s[$setting], 'facts' => []];
        }

        // Days since the learner last opened the course (since enrolment when never).
        $since = (int) $e->lastaccess > 0 ? (int) $e->lastaccess : (int) $e->timeenrolled;
        $days = (int) floor(max(0, ($now - $since) / DAYSECS));
        $parts['access']['facts'] = ['days' => $days];
        if ($s['risk_access_days'] > 0) {
            $parts['access']['points'] = $s['risk_access_points'] * min(1, $days / $s['risk_access_days']);
        }

        // Behind the expected pace: expected progress grows from the start to the course end date.
        $start = max((int) $e->timeenrolled, (int) $e->startdate);
        if ((int) $e->enddate > $start) {
            $expected = (int) round(100 * min(1, max(0, ($now - $start) / ((int) $e->enddate - $start))));
            $gap = max(0, $expected - (int) $e->progress);
            $parts['pace']['facts'] = ['progress' => (int) $e->progress, 'expected' => $expected];
            if ($s['risk_pace_gap'] > 0) {
                $parts['pace']['points'] = $s['risk_pace_points'] * min(1, $gap / $s['risk_pace_gap']);
            }
        }

        // Never started.
        if ((int) $e->lastaccess === 0) {
            $parts['notstarted']['points'] = (float) $s['risk_notstarted_points'];
        }
        $parts['notstarted']['facts'] = ['enrolled' => (int) $e->timeenrolled];

        // No recent activity in the course.
        $last = max((int) $e->lastaccess, (int) $e->lastactivity);
        $parts['quiet']['facts'] = ['last' => $last];
        if ($last === 0 || $now - $last >= $s['risk_quiet_days'] * DAYSECS) {
            $parts['quiet']['points'] = (float) $s['risk_quiet_points'];
        }

        // Missed deadlines: required training overdue and assignments handed in late.
        $missed = (int) ($e->missed ?? 0);
        $parts['missed']['facts'] = ['count' => $missed];
        if ($missed > 0 && $s['risk_missed_count'] > 0) {
            $parts['missed']['points'] = $s['risk_missed_points'] * min(1, $missed / $s['risk_missed_count']);
        }

        // Quiz grades falling: the last two attempts against the learner's own earlier average.
        $quizlast = $e->quizlast ?? null;
        $quizearlier = $e->quizearlier ?? null;
        if ($quizlast !== null && $quizearlier !== null) {
            $parts['quiztrend']['facts'] = ['last' => (int) round($quizlast), 'earlier' => (int) round($quizearlier)];
            $drop = $quizearlier - $quizlast;
            if ($drop > 0 && $s['risk_quiz_gap'] > 0) {
                $parts['quiztrend']['points'] = $s['risk_quiz_points'] * min(1, $drop / $s['risk_quiz_gap']);
            }
        }

        // Nothing in the first week, counted for the first days after the start (the term start when later).
        $weekstart = max((int) $e->timeenrolled, (int) ($e->weekstart ?? 0));
        $firstseen = isset($e->firstseen) ? (int) $e->firstseen : null;
        $age = $now - $weekstart;
        $parts['weekone']['facts'] = ['start' => $weekstart, 'firstseen' => (int) $firstseen];
        if (
            $firstseen !== null && $age >= self::WEEK_DAYS * DAYSECS && $age < $s['risk_weekone_days'] * DAYSECS
                && ($firstseen === 0 || $firstseen > $weekstart + self::WEEK_DAYS * DAYSECS)
        ) {
            $parts['weekone']['points'] = (float) $s['risk_weekone_points'];
        }
        return $parts;
    }

    /**
     * Score of one enrolment.
     *
     * @param \stdClass $e See parts().
     * @param int|null $now
     * @return int|null 0 to 100, null when completed.
     */
    public function score(\stdClass $e, ?int $now = null): ?int {
        $parts = $this->parts($e, $now);
        return $parts === null ? null : $this->total($parts);
    }

    /**
     * Score from parts, scaled to 0 to 100.
     *
     * @param array $parts From parts().
     * @return int
     */
    public function total(array $parts): int {
        $max = array_sum(array_column($parts, 'max'));
        if ($max <= 0) {
            return 0;
        }
        $points = array_sum(array_column($parts, 'points'));
        return (int) max(0, min(100, round($points * 100 / $max)));
    }

    /**
     * The reasons behind a score: the parts that gave points, largest first, at most three.
     *
     * @param array $parts From parts().
     * @return string[] Part names.
     */
    public static function reasons(array $parts): array {
        $order = array_flip(array_keys(self::PARTS));
        $given = array_filter($parts, fn($p) => $p['points'] >= 0.5);
        uksort($given, function ($a, $b) use ($given, $order) {
            return [$given[$b]['points'], $order[$b] * -1] <=> [$given[$a]['points'], $order[$a] * -1];
        });
        return array_slice(array_keys($given), 0, self::MAX_REASONS);
    }

    /**
     * Parts as stored with the enrolment: points rounded to one decimal and the facts.
     *
     * @param array $parts
     * @return string JSON.
     */
    public static function encode(array $parts): string {
        $out = [];
        foreach ($parts as $name => $part) {
            $out[$name] = ['p' => round($part['points'], 1), 'm' => $part['max'], 'f' => $part['facts']];
        }
        return json_encode($out);
    }

    /**
     * Parts read back from encode().
     *
     * @param string|null $json
     * @return array Part => ['points', 'max', 'facts'], empty when none stored.
     */
    public static function decode(?string $json): array {
        $out = [];
        foreach ((array) json_decode((string) $json, true) as $name => $part) {
            if (isset(self::PARTS[$name]) && is_array($part)) {
                $out[$name] = ['points' => (float) ($part['p'] ?? 0), 'max' => (int) ($part['m'] ?? 0),
                    'facts' => (array) ($part['f'] ?? [])];
            }
        }
        return $out;
    }

    /**
     * Band of a score.
     *
     * @param int $score
     * @return string LOW, MEDIUM or HIGH.
     */
    public function band(int $score): string {
        if ($score >= $this->settings['risk_band_high']) {
            return self::HIGH;
        }
        return $score >= $this->settings['risk_band_medium'] ? self::MEDIUM : self::LOW;
    }
}
