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

use local_chronifycompliance\check\base_check;
use local_chronifycompliance\local\readiness;

/**
 * Ready to launch: for a course that starts within 30 days, each thing it needs before learners arrive, marked Not
 * ready, Check or Ready. The course readiness items, plus the self enrolment and due date checks from the latest scan.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class launch {
    /** @var string State: must be fixed before the start. */
    public const NOT_READY = 'notready';
    /** @var string State: worth a look. */
    public const CHECK = 'check';
    /** @var string State: ready. */
    public const READY = 'ready';
    /** @var string[] Readiness items that only need a look. */
    private const CHECK_ITEMS = [readiness::LEARNERS, readiness::ENDDATE, readiness::COMPLETION];

    /**
     * Each item with its state, not ready first.
     *
     * @param \stdClass $course
     * @return array[] state, item, key (language string suffix), a (string values), url (where to fix, '' for none).
     */
    public static function items(\stdClass $course): array {
        $id = (int) $course->id;
        $state = readiness::evaluate([$course])[$id];
        $date = get_string('strftimedate', 'langconfig');
        $a = ['start' => userdate((int) $course->startdate, $date), 'end' => (int) $course->enddate
            ? userdate((int) $course->enddate, $date) : '', 'teachers' => $state['teachers'], 'learners' => $state['learners']];
        $where = [
            readiness::TEACHER => new \moodle_url('/user/index.php', ['id' => $id]),
            readiness::LEARNERS => new \moodle_url('/user/index.php', ['id' => $id]),
            readiness::VISIBLE => new \moodle_url('/course/edit.php', ['id' => $id]),
            readiness::ENDDATE => new \moodle_url('/course/edit.php', ['id' => $id]),
            readiness::ACTIVITIES => new \moodle_url('/course/view.php', ['id' => $id]),
            readiness::SECTIONS => new \moodle_url('/course/view.php', ['id' => $id]),
            readiness::COMPLETION => new \moodle_url('/course/completion.php', ['id' => $id]),
            readiness::LINKS => new \moodle_url('/local/chronifycompliance/course.php', ['id' => $id, 'tab' => 'links']),
        ];
        $out = [];
        foreach (readiness::ITEMS as $item) {
            $gap = $state['gaps'][$item] ?? null;
            $values = $a + ['count' => $gap['count'] ?? 0, 'min' => readiness::MIN_ACTIVITIES,
                'sections' => implode(', ', $gap['sections'] ?? [])];
            if ($gap === null) {
                $out[] = ['state' => self::READY, 'item' => $item, 'key' => $item . ':ready', 'a' => $values, 'url' => ''];
            } else {
                $out[] = ['state' => in_array($item, self::CHECK_ITEMS, true) ? self::CHECK : self::NOT_READY, 'item' => $item,
                    'key' => $item . ':gap', 'a' => $values, 'url' => $where[$item]->out(false)];
            }
        }
        $findings = \local_chronifycompliance\local\finding_store::get_course_findings($id);
        $modinfo = get_fast_modinfo($course);
        foreach (['readyenrolment', 'readyduedates'] as $checkid) {
            $mine = array_filter($findings, fn($f) => $f->checkid === $checkid);
            if (!$mine) {
                $out[] = ['state' => self::READY, 'item' => $checkid, 'key' => $checkid . ':ready', 'a' => $a, 'url' => ''];
                continue;
            }
            foreach ($mine as $f) {
                $cm = $f->cmid ? ($modinfo->cms[$f->cmid] ?? null) : null;
                $out[] = ['state' => $f->severity >= base_check::SEVERITY_WARNING ? self::NOT_READY : self::CHECK,
                    'item' => $checkid, 'key' => $checkid . ':gap', 'a' => $a, 'message' => $f->get_message(),
                    'url' => $cm ? (new \moodle_url('/course/modedit.php', ['update' => $cm->id]))->out(false)
                        : (new \moodle_url('/enrol/instances.php', ['id' => $id]))->out(false)];
            }
        }
        $order = [self::NOT_READY => 0, self::CHECK => 1, self::READY => 2];
        $i = 0;
        foreach ($out as &$row) {
            $row['order'] = $i++;
        }
        unset($row);
        usort($out, fn($x, $y) => [$order[$x['state']], $x['order']] <=> [$order[$y['state']], $y['order']]);
        return $out;
    }
}
