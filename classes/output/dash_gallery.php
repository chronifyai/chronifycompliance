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

use local_chronifycompliance\dash\gallery;
use local_chronifycompliance\dash\store;
use moodle_url;

/**
 * The dashboard gallery (DashGallery board): ready made dashboards for each role and the person's own, in tabs.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dash_gallery implements \renderable, \templatable {
    /** @var string Component. */
    private const C = 'local_chronifycompliance';
    /** @var string Address. */
    public const URL = '/local/chronifycompliance/dashboards.php';

    /**
     * Constructor.
     *
     * @param string $tab '' for all, or one of gallery::TABS.
     */
    public function __construct(
        /** @var string Tab. */
        private string $tab = ''
    ) {
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $USER;
        $tab = in_array($this->tab, gallery::TABS, true) ? $this->tab : '';
        $cards = [];
        foreach (gallery::ready() as $key => $dash) {
            if ($tab !== '' && gallery::tab($dash['role']) !== $tab) {
                continue;
            }
            $cards[] = ['url' => (new moodle_url(self::URL, ['ready' => $key]))->out(false),
                'role' => get_string('dash:role:' . $dash['role'], self::C),
                'name' => get_string('dash:ready:' . $key, self::C),
                'text' => get_string('dash:ready:' . $key . ':desc', self::C),
                'badge' => get_string('dash:readymade', self::C), 'badgekind' => 'grey'];
        }
        if ($tab === '' || $tab === gallery::YOURS) {
            foreach (store::for_user((int) $USER->id) as $dash) {
                $cards[] = ['url' => (new moodle_url(self::URL, ['id' => $dash->id]))->out(false),
                    'role' => get_string('dash:role:yours', self::C),
                    'name' => format_string($dash->name),
                    'text' => get_string('dash:saved', self::C, userdate($dash->timecreated, get_string(
                        'strftimedateshort',
                        'langconfig'
                    ))),
                    'badge' => null, 'badgekind' => ''];
            }
        }
        $tabs = [['label' => get_string('dash:tab:all', self::C), 'url' => (new moodle_url(self::URL))->out(false),
            'active' => $tab === '']];
        foreach (gallery::TABS as $key) {
            $tabs[] = ['label' => get_string('dash:tab:' . $key, self::C), 'active' => $tab === $key,
                'url' => (new moodle_url(self::URL, ['tab' => $key]))->out(false)];
        }
        return [
            'newurl' => (new moodle_url('/local/chronifycompliance/builder.php'))->out(false),
            'tabs' => $tabs,
            'cards' => $cards,
            'hascards' => (bool) $cards,
        ];
    }
}
