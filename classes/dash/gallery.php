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

namespace local_chronifycompliance\dash;

use local_chronifycompliance\ask\pool;

/**
 * Ready made dashboards, one or more per role. Each is a list of questions of the pool; a person sees the ones whose
 * every question is in their view.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gallery {
    /** @var string Leaders: the whole site. */
    public const LEADERS = 'leaders';
    /** @var string Program managers. */
    public const MANAGERS = 'managers';
    /** @var string Advisors. */
    public const ADVISORS = 'advisors';
    /** @var string Teachers. */
    public const TEACHERS = 'teachers';
    /** @var string Administrators. */
    public const ADMINISTRATORS = 'administrators';
    /** @var string Tab of the person's own dashboards. */
    public const YOURS = 'yours';
    /** @var string[] Tabs of the gallery, after All. */
    public const TABS = [self::LEADERS, self::MANAGERS, self::ADVISORS, self::TEACHERS, self::YOURS];
    /** @var array Key => role, early warning measures explained (main first) and questions (q, and fixed details d). */
    public const READY = [
        'firstweeks' => ['role' => self::MANAGERS, 'measures' => ['notstarted', 'behind', 'withdrew'], 'items' => [
            ['q' => 'hasntstartedterm'], ['q' => 'coursesloselearnersfirst'], ['q' => 'courseslowestcompletionrate'],
        ]],
        'advisees' => ['role' => self::ADVISORS, 'measures' => ['notstarted', 'overdue', 'behind'], 'items' => [
            ['q' => 'hasntstartedterm'], ['q' => 'peopleoverdue'], ['q' => 'neverloggedin'],
        ]],
        'compliance' => ['role' => self::LEADERS, 'measures' => ['overdue'], 'items' => [
            ['q' => 'peopleoverdue'], ['q' => 'coursesmostoverdue'], ['q' => 'alreadylapsed'],
        ]],
        'mycourses' => ['role' => self::TEACHERS, 'items' => [
            ['q' => 'waitinggraded'], ['q' => 'forumpostsnoreply'], ['q' => 'assignmentscomelate'],
        ]],
        'sitehealth' => ['role' => self::ADMINISTRATORS, 'items' => [
            ['q' => 'criticalproblems'], ['q' => 'scheduledtasksfailing'], ['q' => 'pluginsknownsecurityproblems'],
            ['q' => 'moodleupdateswaiting'],
        ]],
    ];

    /**
     * The ready made dashboards the person may open.
     *
     * @return array Key => role and items (q, d)
     */
    public static function ready(): array {
        $out = [];
        foreach (self::READY as $key => $dash) {
            $items = array_map(fn($i) => ['q' => $i['q'], 'd' => $i['d'] ?? []], $dash['items']);
            if (array_filter($items, fn($i) => !pool::allowed($i['q']))) {
                continue;
            }
            $out[$key] = ['role' => $dash['role'], 'items' => $items, 'measures' => $dash['measures'] ?? []];
        }
        return $out;
    }

    /**
     * Tab a ready made dashboard shows under (administrators share the Leaders tab).
     *
     * @param string $role
     * @return string
     */
    public static function tab(string $role): string {
        return $role === self::ADMINISTRATORS ? self::LEADERS : $role;
    }
}
