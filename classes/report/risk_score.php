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
 * The sum of four parts, each with points and a threshold set in the settings (defaults below):
 * days since the learner last opened the course, how far behind the expected pace they are, never started,
 * and no recent activity. When the points do not add up to 100 the score is scaled back to 0 to 100.
 * Completed enrolments have no score.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class risk_score {
    /** @var array Settings and their defaults. */
    public const DEFAULTS = [
        'risk_access_points' => 40,
        'risk_access_days' => 30,
        'risk_pace_points' => 30,
        'risk_pace_gap' => 50,
        'risk_notstarted_points' => 20,
        'risk_quiet_points' => 10,
        'risk_quiet_days' => 14,
        'risk_band_medium' => 40,
        'risk_band_high' => 70,
        'access_risk_days' => 30,
    ];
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
     * Score of one enrolment.
     *
     * @param \stdClass $e With timeenrolled, timecompleted, progress (0 to 100), lastaccess (last time the learner
     *                     opened the course, 0 if never), lastactivity (last activity completion change, 0 if none),
     *                     startdate and enddate of the course.
     * @param int|null $now
     * @return int|null 0 to 100, null when completed.
     */
    public function score(\stdClass $e, ?int $now = null): ?int {
        $now ??= time();
        if ((int) $e->timecompleted > 0) {
            return null;
        }
        $s = $this->settings;
        $points = 0.0;

        // Days since the learner last opened the course (since enrolment when never).
        $since = (int) $e->lastaccess > 0 ? (int) $e->lastaccess : (int) $e->timeenrolled;
        $days = max(0, ($now - $since) / DAYSECS);
        if ($s['risk_access_days'] > 0) {
            $points += $s['risk_access_points'] * min(1, $days / $s['risk_access_days']);
        }

        // Behind the expected pace: expected progress grows from the start to the course end date.
        $start = max((int) $e->timeenrolled, (int) $e->startdate);
        if ((int) $e->enddate > $start && $s['risk_pace_gap'] > 0) {
            $expected = 100 * min(1, max(0, ($now - $start) / ((int) $e->enddate - $start)));
            $gap = max(0, $expected - (int) $e->progress);
            $points += $s['risk_pace_points'] * min(1, $gap / $s['risk_pace_gap']);
        }

        // Never started.
        if ((int) $e->lastaccess === 0) {
            $points += $s['risk_notstarted_points'];
        }

        // No recent activity in the course.
        $last = max((int) $e->lastaccess, (int) $e->lastactivity);
        if ($last === 0 || $now - $last >= $s['risk_quiet_days'] * DAYSECS) {
            $points += $s['risk_quiet_points'];
        }

        $max = $s['risk_access_points'] + $s['risk_pace_points'] + $s['risk_notstarted_points'] + $s['risk_quiet_points'];
        if ($max <= 0) {
            return 0;
        }
        return (int) max(0, min(100, round($points * 100 / $max)));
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
