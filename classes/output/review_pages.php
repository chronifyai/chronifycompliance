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

use renderer_base;

/**
 * See what is inside: the review file as pages to read or print, so an administrator knows what they upload. Built from
 * the ReviewFile, ReviewFileUpgrade and ReviewFileCourses boards.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review_pages implements \core\output\named_templatable, \renderable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * Constructor.
     *
     * @param array $file From review_file::build().
     */
    public function __construct(
        /** @var array The review file. */
        private array $file
    ) {
    }

    /**
     * Template name.
     *
     * @param renderer_base $renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return 'local_chronifycompliance/review_pages';
    }

    /**
     * A string of this plugin.
     *
     * @param string $key
     * @param mixed $a
     * @return string
     */
    private static function s(string $key, mixed $a = null): string {
        return get_string($key, self::C, $a);
    }

    /**
     * How a course is called in the file.
     *
     * @param array $c
     * @return string
     */
    private static function course_label(array $c): string {
        return $c['name'] ?? self::s('review:coursenumber', $c['number']);
    }

    /**
     * Every issue of one course, in one line.
     *
     * @param array $c A course from the courses part.
     * @return string
     */
    public static function issues(array $c): string {
        $out = [];
        if (!empty($c['stuck']['count'])) {
            $out[] = self::s('review:i:stuck', (object) ['count' => $c['stuck']['count'],
                'most' => (int) $c['stuck']['mostcount'], 'position' => (int) $c['stuck']['mostatactivity'],
                'type' => $c['stuck']['activity'] ?? ($c['stuck']['activitytype'] ?? '')]);
        }
        if (!empty($c['overdue']['count'])) {
            $out[] = self::s('review:i:overdue', $c['overdue']['count']);
        }
        if (!empty($c['grading']['waiting'])) {
            $out[] = self::s('review:i:grading', (object) ['waiting' => $c['grading']['waiting'],
                'week' => $c['grading']['overaweek'], 'days' => $c['grading']['oldestdays']]);
        }
        if (isset($c['health']['score'], $c['health']['monthago']) && $c['health']['monthago'] - $c['health']['score'] >= 5) {
            $out[] = self::s('review:i:health', (object) ['now' => $c['health']['score'], 'then' => $c['health']['monthago']]);
        }
        if (!empty($c['question']['wrongpercent'])) {
            $out[] = self::s('review:i:question', $c['question']['wrongpercent']);
        }
        if (($c['visible'] ?? true) === false) {
            $out[] = self::s('review:i:hidden');
        }
        if (($c['completiontracking'] ?? true) === false) {
            $out[] = self::s('review:i:notracking');
        }
        foreach ($c['problems'] ?? [] as $p) {
            if ($p['severity'] !== 'info') {
                $out[] = self::s('review:i:problem', (object) ['severity' => self::s('review:sev:' . $p['severity']),
                    'name' => $p['name'], 'count' => $p['count']]);
            }
        }
        $info = count(array_filter($c['problems'] ?? [], fn($p) => $p['severity'] === 'info'));
        if ($info) {
            $out[] = self::s('review:i:info', $info);
        }
        return $out ? implode('; ', $out) . '.' : self::s('review:i:none');
    }

    /**
     * Data for the template.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $f = $this->file;
        $site = $f['site'] ?? null;
        $score = $f['score'] ?? null;
        $data = [
            'made' => userdate(strtotime($f['made']), get_string('strftimedatetimeshort', 'langconfig')),
            'sitename' => $site['name'] ?? format_string(get_site()->fullname),
            'siteline' => $site ? self::s('review:p:siteline', (object) ['moodle' => $site['moodle']['release'],
                'php' => $site['php'], 'db' => $site['database']['family'] . ' ' . strtok($site['database']['version'], ' '),
                'courses' => $site['courses'], 'active' => $site['activeusers30days'], 'plugins' => $site['addonplugins']]) : '',
            'parts' => implode(', ', array_map(fn($p) => self::s('review:part:' . $p), $f['parts'])),
        ];
        if ($score) {
            $data['score'] = ['overall' => $score['overall'] ?? '', 'status' => $score['status']
                ? self::s('score:' . $score['status']) : '',
                'sections' => array_map(
                    fn($k, $v) => ['name' => self::s('pack:' . $k), 'score' => $v['score'] ?? ''],
                    array_keys($score['sections']),
                    $score['sections']
                )];
        }
        if (isset($f['redflags'])) {
            $data['redflags'] = array_map(fn($r) => ['severity' => self::s('review:sev:' . $r['severity']),
                'critical' => $r['severity'] === 'critical', 'name' => $r['name'],
                'where' => $r['site'] ? self::s('review:p:site')
                    : ($r['courses'] === 1 ? self::s('review:p:course1') : self::s('review:p:courses', $r['courses'])),
                'items' => $r['items']], $f['redflags']);
        }
        if (isset($f['problems'])) {
            $counts = $f['problems']['counts'];
            $data['problemcounts'] = array_map(
                fn($k) => ['name' => self::s('review:p:count:' . $k), 'value' => $counts[$k]],
                ['critical', 'warning', 'info', 'fixable', 'ignored']
            );
            $data['problems'] = array_map(fn($c) => ['severity' => self::s('review:sev:' . $c['severity']), 'name' => $c['name'],
                'items' => $c['items'], 'where' => $c['site'] ? self::s('review:p:site')
                    : (count($c['courses']) === 1 ? self::s('review:coursenumber', reset($c['courses']))
                        : self::s('review:p:coursenumbers', implode(', ', array_slice($c['courses'], 0, 40))
                            . (count($c['courses']) > 40 ? ', …' : ''))),
                'first' => $c['firstfound']], $f['problems']['checks']);
        }
        if (isset($f['upgrade'])) {
            $data['upgrades'] = [];
            foreach ($f['upgrade']['targets'] as $t) {
                $data['upgrades'][] = [
                    'title' => self::s('review:p:upgrade', (object) ['from' => $f['upgrade']['from'], 'to' => $t['target']]),
                    'server' => array_map(fn($s) => ['need' => $s['need'], 'now' => $s['now'], 'needs' => $s['needs'],
                        'state' => self::s($s['ok'] ? 'review:p:ok' : 'review:p:change')], $t['server']),
                    'counts' => array_map(
                        fn($k, $v) => ['name' => self::s('review:verdict:' . $k), 'value' => $v],
                        array_keys($t['counts']),
                        $t['counts']
                    ),
                    'plugins' => array_map(
                        fn($p) => ['component' => $p['component'], 'release' => $p['release'],
                        'released' => $p['released'], 'newer' => $p['newer']['release'] ?? '',
                        'verdict' => self::s('review:verdict:' . $p['verdict']),
                        'note' => implode('. ', array_filter([$p['advisories'] ? self::s(
                            'review:p:advisory',
                            implode(', ', $p['advisories'])
                        ) : '', $p['abandoned'] ? self::s('review:p:abandoned') : '',
                            !empty($p['replacement']) ? self::s('review:p:replace', $p['replacement']) : '']))],
                        $t['plugins']
                    ),
                    'hasplugins' => !empty($t['plugins']),
                ];
            }
        }
        if (isset($f['plugins'])) {
            $data['plugins'] = array_map(fn($p) => ['component' => $p['component'], 'release' => $p['release'],
                'released' => $p['released'], 'newer' => $p['newer']['release'] ?? '',
                'next' => $p['nextversion'] ? self::s('review:verdict:' . $p['nextversion']) : ''], $f['plugins']);
        }
        if (isset($f['frameworks'])) {
            $data['frameworks'] = array_map(fn($fw) => ['name' => $fw['name'],
                'met' => self::s('review:p:met', (object) ['met' => $fw['controls']['met'] ?? 0,
                    'notmet' => $fw['controls']['notmet'] ?? 0, 'partly' => $fw['controls']['partly'] ?? 0]),
                'reviewed' => $fw['reviewed'] ? self::s('review:p:reviewed', (object) $fw['reviewed'])
                    : self::s('review:p:notreviewed')], $f['frameworks']);
        }
        if (isset($f['courses'])) {
            $data['courses'] = array_map(fn($c) => ['label' => self::course_label($c), 'category' => $c['category'],
                'learners' => $c['learners']['learners'] ?? 0, 'reason' => self::s('review:reason:' . $c['reason']),
                'issues' => self::issues($c)], $f['courses']['courses']);
            $data['coursestotal'] = $f['courses']['total'];
        }
        if (isset($f['settings'])) {
            $off = array_keys(array_filter($f['settings']['features'], fn($on) => !$on));
            $data['settings'] = [
                ['name' => self::s('review:p:featuresoff'), 'value' => $off
                    ? implode(', ', array_map(fn($k) => \local_chronifycompliance\local\features::name($k), $off))
                    : self::s('review:p:none')],
                ['name' => self::s('review:p:notificationson'), 'value' => (string) count($f['settings']['notificationson'])],
                ['name' => self::s('review:p:ai'), 'value' => $f['settings']['ai']['connected']
                    ? $f['settings']['ai']['provider'] : self::s('review:p:notconnected')],
                ['name' => self::s('review:p:timetracking'), 'value' => self::s($f['settings']['timetracking']
                    ? 'review:p:on' : 'review:p:off')],
                ['name' => self::s('review:p:disabledchecks'), 'value' => (string) count($f['settings']['disabledchecks'])],
            ];
        }
        if (isset($f['plan'])) {
            $data['plan'] = self::s('review:p:plan', (object) $f['plan']);
        }
        return $data;
    }
}
