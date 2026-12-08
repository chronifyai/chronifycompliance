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

namespace local_chronifycompliance\course;

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\fix\label_dismiss;
use local_chronifycompliance\report\risk_score;

/**
 * Why a learner has their risk label in a course: the reasons in plain words, every part of the score with what we
 * see and its points, and whether the label was dismissed. Reads the learner's row of the current progress pass.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class risk_explain {
    /** @var string Component for strings. */
    private const C = 'local_chronifycompliance';

    /**
     * The learner's row of the current progress pass.
     *
     * @param int $courseid
     * @param int $userid
     * @return \stdClass|null Null when the learner is not in the course's data or has completed it.
     */
    public static function row(int $courseid, int $userid): ?\stdClass {
        global $DB;
        $pass = dataset::get_complete_pass('progress');
        if (!$pass) {
            return null;
        }
        $row = $DB->get_record(progress::TABLE, ['pass' => $pass, 'courseid' => $courseid, 'userid' => $userid]);
        return $row && $row->risk !== null ? $row : null;
    }

    /**
     * The band label: At risk, Watch or On track.
     *
     * @param string $band risk_score::HIGH, MEDIUM or LOW.
     * @return string
     */
    public static function band_label(string $band): string {
        return get_string('risk:band:' . $band, self::C);
    }

    /**
     * A reason as a short line, for tags and lists.
     *
     * @param string $part
     * @param array $facts
     * @param int|null $now
     * @return string
     */
    public static function reason(string $part, array $facts, ?int $now = null): string {
        $now ??= time();
        return match ($part) {
            'missed' => get_string(
                (int) ($facts['count'] ?? 0) === 1 ? 'risk:reason:missed:one' : 'risk:reason:missed',
                self::C, (int) ($facts['count'] ?? 0)
            ),
            'access' => get_string('risk:reason:access', self::C, (int) ($facts['days'] ?? 0)),
            'quiztrend' => get_string('risk:reason:quiztrend', self::C),
            'pace' => get_string('risk:reason:pace', self::C),
            'notstarted' => get_string('risk:reason:notstarted', self::C,
                (int) floor(max(0, $now - (int) ($facts['enrolled'] ?? $now)) / DAYSECS)),
            'quiet' => get_string('risk:reason:quiet', self::C),
            'weekone' => get_string('risk:reason:weekone', self::C),
            default => $part,
        };
    }

    /**
     * What we see for one part, whether it gave points or not.
     *
     * @param string $part
     * @param array $p ['points', 'max', 'facts']
     * @param risk_score $risk
     * @param int $now
     * @return string
     */
    public static function seen(string $part, array $p, risk_score $risk, int $now): string {
        $f = $p['facts'];
        switch ($part) {
            case 'missed':
                $n = (int) ($f['count'] ?? 0);
                return $n ? get_string($n === 1 ? 'risk:seen:missed:one' : 'risk:seen:missed', self::C, $n)
                    : get_string('risk:seen:missed:none', self::C);
            case 'access':
                $days = (int) ($f['days'] ?? 0);
                return $days ? get_string('risk:seen:access', self::C, $days) : get_string('risk:seen:access:today', self::C);
            case 'quiztrend':
                return isset($f['last']) ? get_string('risk:seen:quiztrend', self::C, (object) $f)
                    : get_string('risk:seen:quiztrend:few', self::C, risk_score::QUIZ_ATTEMPTS);
            case 'pace':
                return isset($f['expected']) ? get_string('risk:seen:pace', self::C, (object) $f)
                    : get_string('risk:seen:pace:noend', self::C);
            case 'notstarted':
                return $p['points'] > 0 ? get_string(
                    'risk:seen:notstarted',
                    self::C,
                    userdate((int) ($f['enrolled'] ?? 0), get_string('strftimedatefullshort', 'langconfig'))
                )
                    : get_string('risk:seen:started', self::C);
            case 'quiet':
                return $p['points'] > 0 ? get_string('risk:seen:quiet', self::C, $risk->get('risk_quiet_days'))
                    : get_string('risk:seen:active', self::C, $risk->get('risk_quiet_days'));
            case 'weekone':
                if ($p['points'] > 0) {
                    return get_string('risk:seen:weekone', self::C);
                }
                $start = (int) ($f['start'] ?? 0);
                return $start && $now - $start < risk_score::WEEK_DAYS * DAYSECS ? get_string('risk:seen:weekone:soon', self::C)
                    : get_string('risk:seen:weekone:fine', self::C);
        }
        return '';
    }

    /**
     * Everything the panel shows.
     *
     * @param \stdClass $course
     * @param \stdClass $user
     * @param int|null $now
     * @return array|null Null when there is no score for the learner.
     */
    public static function explain(\stdClass $course, \stdClass $user, ?int $now = null): ?array {
        global $DB;
        $now ??= time();
        $row = self::row((int) $course->id, (int) $user->id);
        if (!$row) {
            return null;
        }
        $risk = new risk_score();
        $parts = risk_score::decode($row->parts);
        $score = (int) $row->risk;
        $band = $risk->band($score);
        $dismissed = (int) $row->dismissed === 1;
        $shown = $dismissed ? risk_score::LOW : $band;
        $reasons = array_values(array_filter(explode(',', (string) $row->reasons)));

        $partrows = [];
        foreach (array_keys(risk_score::PARTS) as $part) {
            if (!isset($parts[$part])) {
                continue;
            }
            $p = $parts[$part];
            $partrows[] = [
                'name' => get_string('risk:part:' . $part, self::C),
                'seen' => self::seen($part, $p, $risk, $now),
                'points' => get_string('risk:points', self::C, (object) ['points' => (int) round($p['points']),
                    'max' => $p['max']]),
                'given' => $p['points'] >= 0.5,
            ];
        }
        $current = label_dismiss::current(label_dismiss::KIND_RISK, (int) $course->id, (int) $user->id);
        $earlier = [];
        $ids = [];
        $history = label_dismiss::history(label_dismiss::KIND_RISK, (int) $course->id, (int) $user->id);
        foreach ($history as $h) {
            $ids[] = (int) $h->byuserid;
        }
        $names = $ids ? $DB->get_records_list(
            'user',
            'id',
            array_unique($ids),
            '',
            'id, ' . implode(', ', \core_user\fields::get_name_fields())
        ) : [];
        $date = fn(int $t) => userdate($t, get_string('strftimedatefullshort', 'langconfig'));
        foreach ($history as $h) {
            if ($current && (int) $h->id === (int) $current->id) {
                continue;
            }
            $by = isset($names[$h->byuserid]) ? fullname($names[$h->byuserid]) : get_string('unknownuser');
            $earlier[] = get_string('risk:why:earlier', self::C, (object) ['by' => $by, 'date' => $date((int) $h->timecreated),
                'note' => $h->note ? format_string($h->note) : get_string('risk:why:nonote', self::C)])
                . ((int) $h->timeended ? ' ' . get_string('risk:why:ended', self::C, $date((int) $h->timeended)) : '');
        }
        $name = fullname($user);
        return [
            'learnerid' => (int) $user->id,
            'name' => $name,
            'kicker' => \core_text::strtoupper(format_string($course->fullname)) . ' · '
                . get_string('risk:why:kicker', self::C),
            'title' => get_string('risk:why:title', self::C, (object) ['name' => $name, 'band' => self::band_label($shown)]),
            'band' => $shown,
            'bandlabel' => \core_text::strtoupper(self::band_label($shown)),
            'scoreline' => $dismissed ? get_string('risk:why:dismissedline', self::C, (object) ['score' => $score,
                'band' => self::band_label($band)])
                : get_string(
                    $band === risk_score::LOW ? 'risk:why:scoreline:low' : 'risk:why:scoreline',
                    self::C,
                    (object) ['score' => $score, 'band' => self::band_label($band), 'medium' => $risk->get('risk_band_medium'),
                    'from' => $band === risk_score::HIGH ? $risk->get('risk_band_high') : $risk->get('risk_band_medium')]
                ),
            'reasons' => array_map(fn($r) => ['text' => self::reason($r, $parts[$r]['facts'] ?? [], $now)], $reasons),
            'hasreasons' => (bool) $reasons,
            'reasonscsv' => implode(',', $reasons),
            'parts' => $partrows,
            'how' => get_string('risk:why:how', self::C, (object) ['medium' => $risk->get('risk_band_medium'),
                'high' => $risk->get('risk_band_high')]),
            'dismissed' => $current ? [
                'text' => get_string('risk:why:dismissedby', self::C, (object) [
                    'by' => isset($names[$current->byuserid]) ? fullname($names[$current->byuserid]) : get_string('unknownuser'),
                    'date' => $date((int) $current->timecreated),
                    'note' => $current->note ? format_string($current->note) : get_string('risk:why:nonote', self::C)]),
                'fixlogid' => (int) $current->fixlogid,
            ] : null,
            'candismiss' => !$current && (bool) $reasons,
            'earlier' => array_map(fn($t) => ['text' => $t], $earlier),
            'hasearlier' => (bool) $earlier,
        ];
    }
}
