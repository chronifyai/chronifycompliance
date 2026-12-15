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

namespace local_chronifycompliance\ai;

use local_chronifycompliance\local\scope;

/**
 * Who is asking: their scope, the time, and how people are named in what goes to the model.
 *
 * Tools run in the asker's own request, so the plugin's classes that read the current user's scope give the same
 * answer as this context. When names are not sent, people are called Person 1, Person 2 and so on; aliases() lets
 * the screen put the names back.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class context {
    /** @var string Setting: whether people's names are sent (default yes). */
    public const SENDNAMES = 'aisendnames';

    /** @var scope What the asker sees. */
    public readonly scope $scope;
    /** @var array User id => alias, when names are not sent. */
    private array $aliases = [];
    /** @var bool[] People whose real names were given to the model, by user id. */
    private array $named = [];
    /** @var array Course id => course, read once. */
    private array $courses = [];

    /**
     * Constructor.
     *
     * @param int $userid The asker; must be the current user, since the plugin's classes read the current scope.
     * @param int $now
     * @param bool|null $sendnames Null for the site setting.
     */
    public function __construct(
        /** @var int The asker. */
        public readonly int $userid,
        /** @var int Now. */
        public readonly int $now,
        ?bool $sendnames = null
    ) {
        global $USER;
        if ($userid !== (int) $USER->id) {
            throw new \coding_exception('Tools run as the person who asks.');
        }
        $this->scope = scope::for_user($userid);
        $setting = get_config('local_chronifycompliance', self::SENDNAMES);
        $this->sendnames = $sendnames ?? ($setting === false || (bool) $setting);
    }

    /** @var bool Whether people's names are sent. */
    public readonly bool $sendnames;

    /**
     * Context of the current user.
     *
     * @param int|null $now
     * @param bool|null $sendnames
     * @return self
     */
    public static function current(?int $now = null, ?bool $sendnames = null): self {
        global $USER;
        return new self((int) $USER->id, $now ?? time(), $sendnames);
    }

    /**
     * A course the asker sees.
     *
     * @param int $courseid
     * @return \stdClass
     * @throws unavailable When it does not exist or is outside the asker's scope.
     */
    public function course(int $courseid): \stdClass {
        global $DB;
        if (!isset($this->courses[$courseid])) {
            $course = $courseid > 0 && $courseid !== SITEID ? $DB->get_record('course', ['id' => $courseid]) : false;
            if (!$course || !$this->scope->covers_courses() && !$this->scope->site || !$this->scope->allows_course($courseid)) {
                throw new unavailable();
            }
            $this->courses[$courseid] = $course;
        }
        return $this->courses[$courseid];
    }

    /**
     * A person the asker sees.
     *
     * @param int $userid
     * @return \stdClass
     * @throws unavailable
     */
    public function person(int $userid): \stdClass {
        $user = $userid > 0 ? \core_user::get_user($userid) : false;
        if (!$user || $user->deleted || !$this->scope->allows_user($userid)) {
            throw new unavailable();
        }
        return $user;
    }

    /**
     * How a person is named to the model.
     *
     * @param \stdClass $user With id and the name fields, or id alone.
     * @return string
     */
    public function name(\stdClass $user): string {
        $id = (int) $user->id;
        if (!$this->sendnames) {
            $this->aliases[$id] ??= get_string('ai:person', 'local_chronifycompliance', count($this->aliases) + 1);
            return $this->aliases[$id];
        }
        if (!isset($user->firstname)) {
            $user = \core_user::get_user($id) ?: (object) ['id' => $id, 'firstname' => '', 'lastname' => ''];
        }
        $this->named[$id] = true;
        return fullname($user);
    }

    /**
     * How many people's real names were given to the model in this answer.
     *
     * @return int
     */
    public function named(): int {
        return count($this->named);
    }

    /**
     * Names given in place of people's names in this conversation.
     *
     * @return array User id => alias.
     */
    public function aliases(): array {
        return $this->aliases;
    }

    /**
     * Take up the aliases of an earlier part of the same chat, so Person 1 stays the same person.
     *
     * @param array $aliases User id => alias.
     */
    public function remember(array $aliases): void {
        foreach ($aliases as $id => $alias) {
            $this->aliases[(int) $id] = (string) $alias;
        }
    }

    /**
     * Name of a course.
     *
     * @param \stdClass $course
     * @return string
     */
    public static function course_name(\stdClass $course): string {
        return format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]);
    }

    /**
     * When a dataset last finished, null before its first run.
     *
     * @param string $datasetid
     * @return int|null
     */
    public static function dataset_time(string $datasetid): ?int {
        $state = \local_chronifycompliance\data\refresher::get_state($datasetid);
        return $state && $state->timefinished ? (int) $state->timefinished : null;
    }

    /**
     * Address of a page of the plugin.
     *
     * @param string $page File name in the plugin folder.
     * @param array $params
     * @return string
     */
    public static function url(string $page, array $params = []): string {
        return (new \moodle_url('/local/chronifycompliance/' . $page, $params))->out(false);
    }
}
