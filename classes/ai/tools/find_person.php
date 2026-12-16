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

namespace local_chronifycompliance\ai\tools;

use local_chronifycompliance\ai\context;
use local_chronifycompliance\ai\result;
use local_chronifycompliance\ai\tool;
use local_chronifycompliance\data\dataset;

/**
 * Tool: find people by name within the people the asker sees.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_person extends tool {
    /**
     * Name.
     *
     * @return string
     */
    public function name(): string {
        return 'find_person';
    }

    /**
     * Description for the model.
     *
     * @return string
     */
    public function description(): string {
        return 'Find people by words in their name, within the people the asker sees (their courses\' learners, or  ' .
            'their advisees). Gives each person\'s id (for person_summary), name, how many courses they learn in  ' .
            'and their last access. Emails and other contact details are never given.';
    }

    /**
     * Area.
     *
     * @return string
     */
    public function area(): string {
        return self::AREA_PEOPLE;
    }

    /**
     * Parameters.
     *
     * @return array
     */
    public function parameters(): array {
        return ['words' => [self::TEXT, 'Words in the person\'s name.', true]] + self::paging();
    }

    /**
     * Read.
     *
     * @param array $args
     * @param context $context
     * @return result
     */
    public function run(array $args, context $context): result {
        global $DB;
        $words = trim((string) $args['words']);
        [$scopesql, $params] = $context->scope->person_sql('u.id');
        $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');
        $params += ['w' => '%' . $DB->sql_like_escape($words) . '%', 'pass' => dataset::get_complete_pass('progress')];
        $users = $DB->get_records_sql(
            "SELECT u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                    u.lastaccess, u.suspended,
                    (SELECT COUNT(1) FROM {local_chronifycompliance_progress} p WHERE p.pass = :pass AND p.userid = u.id) AS courses
               FROM {user} u
              WHERE u.deleted = 0 AND u.id > 1 AND " . $DB->sql_like($fullname, ':w', false) . " AND {$scopesql}
           ORDER BY u.lastname, u.firstname",
            $params,
            0,
            500
        );
        $rows = [];
        foreach ($users as $u) {
            $rows[] = ['person_id' => (int) $u->id, 'person' => $context->name($u), 'courses_learning' => (int) $u->courses,
                'last_access' => self::day((int) $u->lastaccess), 'suspended' => (bool) $u->suspended];
        }
        $r = (new result())->page($rows, $args);
        $r->figures = ['people_found' => count($rows)];
        $r->data_of('progress');
        $r->source(get_string('nav:reports', 'local_chronifycompliance'), context::url('reports.php'));
        return $r;
    }
}
