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

use local_chronifycompliance\fixhelp\expert;
use local_chronifycompliance\framework\loader;
use local_chronifycompliance\local\setup;
use moodle_url;

/**
 * Need another framework? A card that opens Contact Kanonik: an email to Kanonik Experts the administrator reads and
 * sends from their own mail app. The plugin sends nothing; it only remembers the day the email was prepared.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class kanonik_contact implements \core\output\named_templatable, \renderable {
    /** @var string Config name of the day the last request was prepared. */
    public const ASKED = 'kanonikasked';

    /** @var string Where the card is: setup, frameworks or overview. */
    protected string $where;
    /** @var moodle_url Page to come back to without JavaScript. */
    protected moodle_url $pageurl;
    /** @var bool Whether the form shows in the page (no JavaScript). */
    protected bool $open;

    /**
     * Constructor.
     *
     * @param string $where setup, frameworks or overview.
     * @param moodle_url $pageurl The page the card is on.
     * @param bool $open Show the form in the page.
     */
    public function __construct(string $where, moodle_url $pageurl, bool $open = false) {
        $this->where = $where;
        $this->pageurl = $pageurl;
        $this->open = $open;
    }

    /**
     * Template name.
     *
     * @param \renderer_base $renderer
     * @return string
     */
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_chronifycompliance/kanonik_contact';
    }

    /**
     * Remember that a request was prepared (the administrator sends it themselves).
     *
     * @param int|null $now
     */
    public static function record_asked(?int $now = null): void {
        set_config(self::ASKED, $now ?? time(), 'local_chronifycompliance');
    }

    /**
     * Data for the card and the drawer.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $USER, $SITE;
        $component = 'local_chronifycompliance';
        $offer = [];
        foreach (setup::SOON as $id) {
            $offer[] = ['id' => $id, 'name' => get_string('framework:' . $id, $component),
                'checked' => in_array($id, ['iso27001'], true)];
        }
        $current = [];
        foreach (setup::get_frameworks() as $id) {
            if ($framework = loader::get($id)) {
                $current[] = $framework->name;
            }
        }
        $asked = (int) get_config($component, self::ASKED);
        $team = expert::TEAMS[expert::TEAM_KANONIK];
        return [
            'where' => $this->where,
            'chips' => array_map(fn($f) => ['name' => $f['name']], $offer),
            'asked' => $asked
                ? get_string('kanonik:asked', $component, userdate($asked, get_string('strftimedate', 'langconfig'))) : '',
            'contacturl' => (new moodle_url($this->pageurl, ['contact' => 1], 'lcc-kanonik-form'))->out(false),
            'askedurl' => (new moodle_url('/local/chronifycompliance/frameworks.php', ['action' => 'kanonikasked',
                'sesskey' => sesskey()]))->out(false),
            'kanonikurl' => 'https://kanonik.ai',
            'open' => $this->open,
            'form' => [
                'tplid' => 'lcc-kanonik-tpl-' . $this->where,
                'title' => get_string('kanonik:title', $component),
                'kicker' => get_string('kanonik:kicker', $component),
                'offer' => $offer,
                'name' => fullname($USER),
                'email' => $USER->email,
                'organization' => format_string($SITE->fullname, true, ['context' => \context_system::instance()]),
                'current' => implode(', ', $current),
                'site' => expert::site_line(),
                'to' => $team['name'] . ' <' . $team['address'] . '>',
                'address' => $team['address'],
                'hours' => expert::REPLY_HOURS,
            ],
        ];
    }
}
