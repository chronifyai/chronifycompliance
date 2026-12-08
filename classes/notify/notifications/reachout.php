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

use local_chronifycompliance\data\dataset;
use local_chronifycompliance\data\datasets\progress;
use local_chronifycompliance\notify\item;
use local_chronifycompliance\report\risk_score;

/**
 * Reach out this week: on Monday morning, to each teacher who can open Reach out, how many learners in their courses
 * to reach out to this week. Once a week.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reachout extends teacher_base {
    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'reachout';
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
     * Monday at 7:00.
     *
     * @return array
     */
    public function default_settings(): array {
        return ['hour' => 7, 'weekday' => 1] + parent::default_settings();
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'learners', 'coursecount', 'link'];
    }

    /**
     * One item per teacher with learners to reach out to.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $medium = (int) (new risk_score())->get('risk_band_medium');
        $courseids = array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT courseid FROM {" . progress::TABLE . "}
              WHERE pass = :pass AND timecompleted = 0 AND dismissed = 0 AND risk >= :medium",
            ['pass' => dataset::get_complete_pass('progress'), 'medium' => $medium]
        ));
        $courseids = array_values(array_filter($courseids, fn($c) => self::covers($settings, $c)));
        if (!$courseids) {
            return [];
        }
        $counts = [];
        foreach (\local_chronifycompliance\reach\reachout::get($courseids, false, $now) as $courseid => $c) {
            if ($c['picked']) {
                $counts[$courseid] = count($c['picked']);
            }
        }
        $byteacher = [];
        foreach (self::teachers(array_keys($counts)) as $courseid => $teacherids) {
            $context = \context_course::instance($courseid);
            foreach (array_unique($teacherids) as $teacherid) {
                if (has_capability(\local_chronifycompliance\reach\reachout::CAPABILITY, $context, $teacherid)) {
                    $byteacher[$teacherid][$courseid] = $counts[$courseid];
                }
            }
        }
        $week = usergetmidnight($now - ((int) date('N', $now) - 1) * DAYSECS, \core_date::get_server_timezone());
        $items = [];
        foreach ($byteacher as $teacherid => $courses) {
            $items[] = new item(
                'w' . $week,
                [(int) $teacherid],
                ['learners' => array_sum($courses), 'coursecount' => count($courses)],
                new \moodle_url('/local/chronifycompliance/reachout.php'),
                1,
                count($courses) === 1 ? (int) array_key_first($courses) : 0
            );
        }
        return $items;
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return new item(
            'sample',
            [(int) $user->id],
            ['learners' => 7, 'coursecount' => 2],
            new \moodle_url('/local/chronifycompliance/reachout.php')
        );
    }
}
