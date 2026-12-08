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

namespace local_chronifycompliance\output;

use local_chronifycompliance\course\risk_explain;
use local_chronifycompliance\reach\reachout;
use local_chronifycompliance\report\designed_report;
use local_chronifycompliance\report\risk_score;
use renderer_base;

/**
 * Reach out: up to five learners per course to reach out to this week, for a teacher.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reachout_view implements \core\output\named_templatable, \renderable {
    /** @var string */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param int[] $courseids The person's courses.
     * @param int $course One course only, 0 for all.
     * @param bool $contacted Show the learners contacted lately.
     * @param int|null $now
     */
    public function __construct(
        /** @var int[] Courses. */
        private array $courseids,
        /** @var int One course. */
        private int $course = 0,
        /** @var bool Show contacted. */
        private bool $contacted = false,
        /** @var int|null Time. */
        private ?int $now = null
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/reachout';
    }

    /**
     * Address of the page.
     *
     * @param array $params
     * @return \moodle_url
     */
    public static function url(array $params = []): \moodle_url {
        return new \moodle_url('/local/chronifycompliance/reachout.php', array_filter($params));
    }

    /**
     * Rows for the CSV: course, learner, band, reasons, last access, next step.
     *
     * @return array[]
     */
    public function csv_rows(): array {
        $out = [];
        foreach ($this->data() as $c) {
            foreach ($c['rows'] as $r) {
                $out[] = [$c['name'], $r['name'], $r['label'], implode('; ', array_column($r['reasons'], 'text')),
                    $r['lastaccess'], $r['next']];
            }
        }
        return $out;
    }

    /**
     * The courses with their rows.
     *
     * @return array[]
     */
    private function data(): array {
        global $DB, $USER;
        $now = $this->now ?? time();
        $list = reachout::get($this->courseids, $this->contacted, $now);
        $userids = [];
        foreach ($list as $c) {
            foreach ($c['picked'] as $p) {
                $userids[] = (int) $p->userid;
                if ($p->contacted) {
                    $userids[] = (int) $p->contacted->byuserid;
                }
            }
        }
        $users = [];
        foreach (array_chunk(array_unique($userids), 1000) as $chunk) {
            $users += $DB->get_records_list('user', 'id', $chunk);
        }
        $out = [];
        foreach ($list as $courseid => $c) {
            $modinfo = get_fast_modinfo($courseid, -1);
            $rows = [];
            foreach ($c['picked'] as $p) {
                $user = $users[(int) $p->userid] ?? null;
                if (!$user) {
                    continue;
                }
                $parts = risk_score::decode($p->parts);
                $reasons = array_map(fn($r) => ['text' => reachout::reason($r, $parts, $now)], $p->reasonlist);
                $cm = $p->nextcmid ? ($modinfo->cms[(int) $p->nextcmid] ?? null) : null;
                $contacted = '';
                if ($p->contacted) {
                    $by = (int) $p->contacted->byuserid === (int) $USER->id ? get_string('reachout:you', self::C)
                        : (isset($users[(int) $p->contacted->byuserid]) ? fullname($users[(int) $p->contacted->byuserid]) : '');
                    $contacted = \core_text::strtoupper(get_string('reachout:contactedby', self::C, (object) [
                        'date' => designed_report::short_date((int) $p->contacted->timecreated), 'by' => $by]));
                }
                $rows[] = [
                    'userid' => (int) $p->userid,
                    'name' => fullname($user),
                    'url' => (new \moodle_url('/local/chronifycompliance/person.php', ['id' => $p->userid]))->out(false),
                    'group' => format_string((string) $user->department),
                    'band' => $p->band,
                    'label' => \core_text::strtoupper(risk_explain::band_label($p->band)),
                    'reasons' => $reasons,
                    'lastaccess' => $p->lastaccess ? designed_report::short_date((int) $p->lastaccess)
                        : get_string('reachout:never', self::C),
                    'next' => $cm ? format_string($cm->name) : '',
                    'minutes' => $cm && $p->nextmins > 0 ? get_string('reachout:about', self::C, (int) $p->nextmins) : '',
                    'messageurl' => (new \moodle_url('/message/index.php', ['id' => $p->userid]))->out(false),
                    'contacted' => $contacted,
                    'contactid' => $p->contacted ? (int) $p->contacted->id : 0,
                    'canundo' => $p->contacted && (int) $p->contacted->byuserid === (int) $USER->id,
                ];
            }
            $due = (int) $c['course']->enddate;
            $out[$courseid] = [
                'id' => $courseid,
                'name' => format_string($c['course']->fullname),
                'count' => count(array_filter($rows, fn($r) => !$r['contacted'])),
                'sub' => get_string($due ? 'reachout:coursesubdue' : 'reachout:coursesub', self::C, (object) [
                    'learners' => number_format($c['learners']), 'atrisk' => number_format($c['atrisk']),
                    'due' => $due ? trim(userdate($due, '%e %b %Y')) : '']),
                'reporturl' => course_view::url($courseid)->out(false),
                'rows' => $rows,
                'hasrows' => (bool) $rows,
            ];
        }
        return $out;
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $data = $this->data();
        $total = array_sum(array_column($data, 'count'));
        $chips = [['label' => get_string('reachout:all', self::C), 'count' => $total, 'active' => !$this->course,
            'url' => self::url(['contacted' => (int) $this->contacted])->out(false)]];
        foreach ($data as $c) {
            $chips[] = ['label' => $c['name'], 'count' => $c['count'], 'active' => $this->course === $c['id'],
                'url' => self::url(['course' => $c['id'], 'contacted' => (int) $this->contacted])->out(false)];
        }
        $withlearners = count(array_filter($data, fn($c) => $c['count'] > 0));
        $state = \local_chronifycompliance\data\refresher::get_state('progress');
        $shown = $this->course ? array_values(array_filter($data, fn($c) => $c['id'] === $this->course))
            : array_values(array_filter($data, fn($c) => $c['hasrows']));
        return [
            'heading' => get_string($total === 1 ? 'reachout:heading:one' : 'reachout:heading', self::C, (object) [
                'count' => $total, 'courses' => $withlearners, 'of' => count($data)]),
            'reportsurl' => (new \moodle_url('/local/chronifycompliance/reports.php'))->out(false),
            'dataasof' => $state && $state->timefinished ? get_string('dataage:updated', self::C, userdate(
                (int) $state->timefinished,
                get_string('strftimetime', 'langconfig')
            )) : '',
            'csvurl' => self::url(['course' => $this->course, 'contacted' => (int) $this->contacted, 'csv' => 1])->out(false),
            'chips' => $chips,
            'contacted' => $this->contacted,
            'contactedurl' => self::url(['course' => $this->course, 'contacted' => (int) !$this->contacted])->out(false),
            'courses' => $shown,
            'hascourses' => (bool) $shown,
            'actionurl' => self::url(['course' => $this->course, 'contacted' => (int) $this->contacted])->out(false),
            'sesskey' => sesskey(),
        ];
    }
}
