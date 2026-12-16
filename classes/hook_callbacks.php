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

namespace local_chronifycompliance;

use core\hook\navigation\primary_extend;
use core\hook\output\before_footer_html_generation;
use core\hook\output\before_http_headers;
use local_chronifycompliance\local\page;
use local_chronifycompliance\local\finding_store;

/**
 * Hook callbacks.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /** @var string[] Page types showing the banner. */
    private const BANNER_PAGES = ['course-view-', 'course-completion'];

    /**
     * Warn teachers on the course page and the course completion settings page when the course has
     * open critical findings. Uses the cached summary only; never audits. The warning is a standard
     * notification, so every theme shows it in the main content area.
     *
     * @param before_http_headers $hook
     */
    public static function before_http_headers(before_http_headers $hook): void {
        global $PAGE;
        if (during_initial_install() || !get_config('local_chronifycompliance', 'showbanner')) {
            return;
        }
        $course = $PAGE->course ?? null;
        if (!$course || (int) $course->id === (int) SITEID || empty($course->enablecompletion)) {
            return;
        }
        $matches = array_filter(self::BANNER_PAGES, fn($prefix) => str_starts_with((string) $PAGE->pagetype, $prefix));
        if (!$matches) {
            return;
        }
        $context = \context_course::instance($course->id);
        $caps = ['local/chronifycompliance:viewcoursereport', 'local/chronifycompliance:viewcategoryreport'];
        if (!has_any_capability($caps, $context)) {
            return;
        }
        $critical = finding_store::get_summary((int) $course->id)['critical'];
        if (!$critical) {
            return;
        }
        $link = \html_writer::link(
            new \moodle_url('/local/chronifycompliance/course.php', ['id' => $course->id, 'from' => 'course']),
            get_string('banner:view', 'local_chronifycompliance')
        );
        \core\notification::add(
            get_string('banner:message', 'local_chronifycompliance', $critical) . ' ' . $link,
            \core\output\notification::NOTIFY_ERROR
        );
    }

    /**
     * Load the time tracking script on every page of a person who is measured.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE;
        try {
            \local_chronifycompliance\local\timetrack::add_script($PAGE);
        } catch (\Throwable $e) {
            // Measuring time must never break a page.
            debugging('Chronify.Compliance time tracking: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        try {
            self::teacher_panel($hook);
        } catch (\Throwable $e) {
            debugging('Chronify.Compliance teacher panel: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        // The / key opens Ask from any page, for people who can see the plugin.
        if (page::show_primary_item()) {
            $PAGE->requires->js_call_amd(
                'local_chronifycompliance/ask_launch',
                'init',
                [(new \moodle_url('/local/chronifycompliance/index.php', null, 'ask'))->out(false)]
            );
        }
    }

    /**
     * This course this week above the course content, and the teacher's courses on the Dashboard, when the setting is
     * on (for sites without the block plugin). Not shown where the block is already on the page.
     *
     * @param before_footer_html_generation $hook
     */
    private static function teacher_panel(before_footer_html_generation $hook): void {
        global $PAGE, $OUTPUT;
        if (during_initial_install() || !isloggedin() || isguestuser()) {
            return;
        }
        $course = str_starts_with((string) $PAGE->pagetype, 'course-view-')
            && get_config('local_chronifycompliance', \local_chronifycompliance\teacher\block::SETTING);
        $dashboard = $PAGE->pagetype === 'my-index'
            && get_config('local_chronifycompliance', \local_chronifycompliance\teacher\block::SETTING_MY);
        if (!$course && !$dashboard || !\local_chronifycompliance\local\features::on('teacherpanels')) {
            return;
        }
        if ($PAGE->blocks->is_block_present('chronifycompliance')) {
            return;
        }
        $data = null;
        if ($course && \local_chronifycompliance\teacher\block::can_see_course((int) $PAGE->course->id)) {
            $data = \local_chronifycompliance\teacher\block::for_course($PAGE->course);
        } else if ($dashboard) {
            $data = \local_chronifycompliance\teacher\block::for_dashboard();
        }
        if (!$data) {
            return;
        }
        $hook->add_html(\html_writer::div(
            $OUTPUT->render_from_template('local_chronifycompliance/teacher_block', $data),
            'lcc-tb-panel',
            ['data-region' => 'lcc-teacher-panel', 'hidden' => 'hidden']
        ));
        $PAGE->requires->js_call_amd('local_chronifycompliance/teacher_panel', 'init');
    }

    /**
     * Add Compliance to the top menu for people who can see the plugin's site pages.
     *
     * @param primary_extend $hook
     */
    public static function primary_extend(primary_extend $hook): void {
        if (!page::show_primary_item()) {
            return;
        }
        $hook->get_primaryview()->add(
            get_string('nav:primary', 'local_chronifycompliance'),
            new \moodle_url('/local/chronifycompliance/index.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            page::PRIMARY_KEY
        );
    }
}
