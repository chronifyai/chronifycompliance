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

use local_chronifycompliance\ask\learned;
use local_chronifycompliance\ask\pool;
use moodle_url;

/**
 * Ask words: the site's own phrasings, and what Ask learned from the questions people picked. Built from the AskWords
 * design board.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class askwords_view implements \core\output\named_templatable, \renderable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var int Pairings listed. */
    public const PAIRS = 50;

    /**
     * Template name.
     *
     * @param \renderer_base $renderer
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_chronifycompliance/askwords';
    }

    /**
     * Address of the page.
     *
     * @param array $params
     * @return moodle_url
     */
    public static function url(array $params = []): moodle_url {
        return new moodle_url('/local/chronifycompliance/askwords.php', $params);
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $DB;
        $words = learned::words_list();
        $users = course_view::users(array_map(fn($w) => (int) $w->usermodified, $words));
        $date = fn(int $t) => userdate($t, get_string('strftimedate', 'langconfig'));
        $rows = [];
        foreach ($words as $w) {
            $rows[] = ['word' => $w->word, 'means' => $w->means,
                'added' => get_string('ask:words:added', self::C, (object) ['name' => $users[(int) $w->usermodified]
                    ?? get_string('unknownuser'), 'date' => $date((int) $w->timemodified)]),
                'removeurl' => self::url(['remove' => $w->word, 'sesskey' => sesskey()])->out(false)];
        }
        $pairs = [];
        $questions = pool::questions();
        foreach (learned::pairs(self::PAIRS) as $p) {
            if (!isset($questions[$p->question])) {
                continue;
            }
            $pairs[] = ['typed' => $p->phrase, 'question' => preg_replace('/\{([a-z]+)\}/', '...', pool::text($p->question)),
                'count' => (int) $p->count, 'forgeturl' => self::url(['forget' => $p->id, 'sesskey' => sesskey()])->out(false)];
        }
        $total = $DB->count_records(learned::TABLE_PAIR);
        $meanings = [];
        foreach (learned::meanings() as $value => $label) {
            $meanings[] = ['value' => $value, 'label' => $label];
        }
        return [
            'actionurl' => self::url()->out(false),
            'sesskey' => sesskey(),
            'meanings' => $meanings,
            'words' => $rows,
            'haswords' => (bool) $rows,
            'wordcount' => get_string('ask:words:count', self::C, count($rows)),
            'pairs' => $pairs,
            'haspairs' => (bool) $pairs,
            'paircount' => get_string('ask:words:pairs', self::C, $total),
            'forgetallurl' => $total ? self::url(['forget' => 'all', 'sesskey' => sesskey()])->out(false) : null,
        ];
    }
}
