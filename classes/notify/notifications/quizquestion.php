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
use local_chronifycompliance\notify\item;

/**
 * A quiz question most learners get wrong: daily, to the teachers of the course, the question with the fewest right
 * answers once 10 people answered it. Once per question.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quizquestion extends teacher_base {
    /** @var int Answers before a question is judged. */
    public const MIN_ATTEMPTS = 10;
    /** @var int Share of right answers below which a question is told, in percent. */
    public const RIGHT = 30;

    /**
     * Id.
     *
     * @return string
     */
    public function get_id(): string {
        return 'quizquestion';
    }

    /**
     * Daily.
     *
     * @return string
     */
    public function get_schedule(): string {
        return self::DAILY;
    }

    /**
     * Placeholders.
     *
     * @return string[]
     */
    public function get_placeholders(): array {
        return ['firstname', 'course', 'question', 'right', 'link'];
    }

    /**
     * The question with the fewest right answers in each course.
     *
     * @param array $settings
     * @param int $now
     * @return item[]
     */
    public function find(array $settings, int $now): array {
        global $DB;
        $rows = $DB->get_recordset_select(
            'local_chronifycompliance_qques',
            'pass = :pass AND attempts >= :min AND correct * 100 < attempts * :right',
            ['pass' => dataset::get_complete_pass('quizzes'), 'min' => self::MIN_ATTEMPTS, 'right' => self::RIGHT],
            '',
            'id, courseid, quizid, questionid, name, attempts, correct'
        );
        $worst = [];
        foreach ($rows as $row) {
            $share = (int) round(100 * (int) $row->correct / max(1, (int) $row->attempts));
            $c = (int) $row->courseid;
            if (!isset($worst[$c]) || $share < $worst[$c]['a']['right']) {
                $worst[$c] = ['key' => 'qq' . $row->quizid . ':' . $row->questionid,
                    'a' => ['question' => shorten_text(format_string($row->name), 80), 'right' => $share],
                    'url' => new \moodle_url('/mod/quiz/report.php', ['q' => $row->quizid, 'mode' => 'statistics'])];
            }
        }
        $rows->close();
        return self::to_teachers($settings, $worst);
    }

    /**
     * Example.
     *
     * @param \stdClass $user
     * @return item
     */
    public function sample(\stdClass $user): item {
        return self::example($user, ['question' => get_string('notify:quizquestion:example', self::C), 'right' => 18]);
    }
}
