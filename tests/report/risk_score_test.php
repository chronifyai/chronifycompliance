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

#[\PHPUnit\Framework\Attributes\CoversClass(risk_score::class)]
/**
 * Risk score: the four parts, scaling when the points do not add up to 100, settings and bands.
 *
 * @package    local_chronifycompliance
 * @category   test
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chronifycompliance\report\risk_score
 */
final class risk_score_test extends \advanced_testcase {
    /** @var int Fixed now. */
    private const NOW = 1790000000;

    /**
     * An enrolment, days ago.
     *
     * @param array $e Days ago for timeenrolled, lastaccess, lastactivity, startdate, enddate (negative: in the future).
     * @param int $progress
     * @param bool $completed
     * @return \stdClass
     */
    private function enrolment(array $e, int $progress = 0, bool $completed = false): \stdClass {
        $time = fn($key) => isset($e[$key]) ? self::NOW - $e[$key] * DAYSECS : 0;
        return (object) [
            'timeenrolled' => $time('enrolled'), 'lastaccess' => $time('access'), 'lastactivity' => $time('activity'),
            'startdate' => $time('start'), 'enddate' => $time('end'), 'progress' => $progress,
            'timecompleted' => $completed ? self::NOW : 0,
        ];
    }

    /**
     * Defaults: each part on its own, and all together.
     */
    public function test_parts(): void {
        $risk = new risk_score([]);
        // Active today, on pace, no end date: nothing.
        $this->assertSame(0, $risk->score($this->enrolment(['enrolled' => 10, 'access' => 0, 'activity' => 0], 20), self::NOW));
        // Fifteen days away: half the access points (20), plus no activity for 14 days (10).
        $this->assertSame(30, $risk->score($this->enrolment(['enrolled' => 60, 'access' => 15, 'activity' => 15]), self::NOW));
        // Never started, enrolled 30 days ago, no end date: 40 + 20 + 10.
        $this->assertSame(70, $risk->score($this->enrolment(['enrolled' => 30]), self::NOW));
        // Never started and the course ended: every part in full.
        $this->assertSame(100, $risk->score($this->enrolment(['enrolled' => 60, 'start' => 60, 'end' => 1]), self::NOW));
        // Half way through the course time, half done: on pace.
        $this->assertSame(0, $risk->score($this->enrolment(['enrolled' => 10, 'access' => 0, 'activity' => 0, 'start' => 10,
            'end' => -10], 50), self::NOW));
        // Half way through the course time, nothing done: 50% behind, the full 30 pace points.
        $this->assertSame(30, $risk->score($this->enrolment(['enrolled' => 10, 'access' => 0, 'activity' => 0, 'start' => 10,
            'end' => -10], 0), self::NOW));
        $this->assertNull($risk->score($this->enrolment(['enrolled' => 30], 100, true), self::NOW), 'Completed: no score');
    }

    /**
     * Settings change the parts; points that do not add up to 100 are scaled; invalid settings use the defaults.
     */
    public function test_settings_and_bands(): void {
        $risk = new risk_score(['risk_access_points' => 0, 'risk_pace_points' => 0, 'risk_notstarted_points' => 50,
            'risk_quiet_points' => 0]);
        $this->assertSame(100, $risk->score($this->enrolment(['enrolled' => 1]), self::NOW), '50 of 50 points is 100');
        $this->assertSame(0, $risk->score($this->enrolment(['enrolled' => 1, 'access' => 0, 'activity' => 0]), self::NOW));

        $none = new risk_score(['risk_access_points' => 0, 'risk_pace_points' => 0, 'risk_notstarted_points' => 0,
            'risk_quiet_points' => 0]);
        $this->assertSame(0, $none->score($this->enrolment(['enrolled' => 90]), self::NOW));

        $bad = new risk_score(['risk_band_high' => 'x', 'risk_band_medium' => -5]);
        $this->assertSame(70, $bad->get('risk_band_high'));
        $this->assertSame(40, $bad->get('risk_band_medium'));
        $this->assertSame(risk_score::LOW, $bad->band(39));
        $this->assertSame(risk_score::MEDIUM, $bad->band(40));
        $this->assertSame(risk_score::HIGH, $bad->band(70));

        $this->resetAfterTest();
        set_config('risk_band_high', 80, 'local_chronifycompliance');
        $this->assertSame(risk_score::MEDIUM, (new risk_score())->band(75), 'Stored settings are used');
    }

    /**
     * The settings page lists every setting with the recommended default.
     */
    public function test_settings_page(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->libdir . '/adminlib.php');
        $page = \admin_get_root(true, true)->locate('local_chronifycompliance_risk');
        $this->assertNotNull($page);
        $defaults = [];
        foreach ($page->settings as $setting) {
            if ($setting instanceof \admin_setting_configtext) {
                $defaults[$setting->name] = (int) $setting->get_defaultsetting();
            }
        }
        $this->assertSame(risk_score::DEFAULTS, $defaults);
        $this->assertSame(100, risk_score::DEFAULTS['risk_access_points'] + risk_score::DEFAULTS['risk_pace_points']
            + risk_score::DEFAULTS['risk_notstarted_points'] + risk_score::DEFAULTS['risk_quiet_points']);
    }
}
