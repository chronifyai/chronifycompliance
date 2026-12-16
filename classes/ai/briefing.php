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

/**
 * The weekly AI briefing: early on Monday, Chronify writes each site administrator what changed last week and what to
 * do next, from the plugin's data, as a chat of its own. The notification Your week with Chronify sends it at 7:00, and
 * the person can reply in that chat.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class briefing {
    /** @var string Kind of the chat, followed by the week. */
    public const KIND = 'briefing:';
    /** @var string Component. */
    private const C = 'local_chronifycompliance';

    /**
     * The kind of this week's briefing.
     *
     * @param int $now
     * @return string
     */
    public static function kind(int $now): string {
        return self::KIND . date('o\WW', $now);
    }

    /**
     * Write this week's briefing for the current user, unless it is written already or AI is off for them.
     *
     * @param int|null $now
     * @return array|null See chat::ask(), or null when nothing was written.
     */
    public static function write(?int $now = null): ?array {
        global $DB, $USER;
        $now ??= time();
        if (!settings::can_ask((int) $USER->id) || usage::limit_reached((int) $USER->id, $now)) {
            return null;
        }
        if ($DB->record_exists(chat::CONV, ['userid' => $USER->id, 'kind' => self::kind($now)])) {
            return null;
        }
        $day = userdate($now, get_string('ai:briefing:dateformat', self::C));
        return chat::ask(null, get_string('ai:briefing:question', self::C), context::current($now), [
            'title' => get_string('ai:briefing:title', self::C, $day),
            'origin' => get_string('ai:briefing:origin', self::C),
            'focus' => 'This is the weekly briefing, written on Monday for a site administrator. Call site_overview, ' .
                'score_history, do_these_first and courses_need_look, and renewals or list_findings when they add to it. ' .
                'In text, say in three to five sentences what changed since last week: the health score and its change, ' .
                'completions, problems found or fixed, courses that need a look. In next, give the one thing to do first ' .
                'this week and why, with buttons from the tools\' sources. Leave report null unless one table says it ' .
                'best. Offer follow-up questions about the week.',
            'kind' => self::kind($now),
        ]);
    }

    /**
     * This week's briefings of some people, newest first.
     *
     * @param int[] $userids
     * @param int $now
     * @return \stdClass[] Chats with their answer message (answer).
     */
    public static function of_week(array $userids, int $now): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $convs = $DB->get_records_select(
            chat::CONV,
            "kind = :kind AND userid {$insql}",
            $params + ['kind' => self::kind($now)],
            'id DESC'
        );
        $out = [];
        foreach ($convs as $c) {
            $answer = $DB->get_record_select(
                chat::MSG,
                'convid = :convid AND role = :role AND status = :ok',
                ['convid' => $c->id, 'role' => 'assistant', 'ok' => chat::OK],
                '*',
                IGNORE_MULTIPLE
            );
            if ($answer) {
                $answer->blocks = (array) json_decode((string) $answer->blocks, true);
                $c->answer = $answer;
                $out[] = $c;
            }
        }
        return $out;
    }
}
