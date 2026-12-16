<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_chronifycompliance\local;

use context_system;
use local_chronifycompliance\help\help_content;
use moodle_url;

/**
 * Page setup for the plugin's own space.
 *
 * The plugin's pages are not shown inside Site administration: no admin tabs, admin breadcrumb or admin search,
 * only the theme's header, the top menu item Compliance and the plugin's own side menu. The pages stay listed under
 * Site administration > Reports, so admins who look there still find them.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /** @var string Key of the top menu item. */
    public const PRIMARY_KEY = 'local_chronifycompliance';

    /** @var string Capability that shows the top menu item and the site pages. */
    public const CAPABILITY = 'local/chronifycompliance:viewsitereport';
    /** @var string Pages open to every view of the plugin (leaders, program managers, teachers, advisors). */
    public const SCOPED = 'scoped';

    /** @var string Body class that scopes the plugin's styles. */
    public const BODY_CLASS = 'local-chronifycompliance-app';

    /**
     * Set up a site level page: log in, check the capability, system context, no admin navigation.
     *
     * @param moodle_url $url Address of the page.
     * @param string $title Page title.
     * @param string $capability Capability needed in the system context; SCOPED for pages every view may open (Reports,
     *     Ask, the learner and course reports, Help), each then cut to what the person covers.
     * @return context_system
     */
    public static function setup_site(moodle_url $url, string $title, string $capability = self::CAPABILITY): context_system {
        global $PAGE;
        require_login(null, false);
        $context = context_system::instance();
        if ($capability === self::SCOPED) {
            scope::require_any();
        } else {
            require_capability($capability, $context);
        }
        $PAGE->set_context($context);
        $PAGE->set_url($url);
        self::setup_common($title);
        $PAGE->navbar->add(
            get_string('nav:primary', 'local_chronifycompliance'),
            new moodle_url('/local/chronifycompliance/index.php')
        );
        return $context;
    }

    /**
     * Set up a course level page (course report, learner diagnostic, SCORM analysis) inside the plugin's space.
     *
     * The caller has already called require_login() with the course and checked its capability.
     *
     * @param moodle_url $url Address of the page.
     * @param string $title Page title.
     */
    public static function setup_course(moodle_url $url, string $title): void {
        global $PAGE;
        $PAGE->set_url($url);
        self::setup_common($title);
    }

    /**
     * What every page of the plugin shares.
     *
     * @param string $title
     */
    private static function setup_common(string $title): void {
        global $PAGE;
        $PAGE->set_pagelayout('report');
        $PAGE->set_title($title);
        $PAGE->set_heading(format_string(get_site()->fullname));
        $PAGE->set_secondary_navigation(false);
        $PAGE->set_primary_active_tab(self::PRIMARY_KEY);
        $PAGE->add_body_class(self::BODY_CLASS);
    }

    /**
     * Whether the current user gets the top menu item.
     *
     * @return bool
     */
    public static function show_primary_item(): bool {
        if (!isloggedin() || isguestuser() || during_initial_install()) {
            return false;
        }
        return scope::for_user()->any();
    }

    /**
     * Opening markup of the plugin's frame: side menu and the start of the main area. Echo after the header.
     *
     * @param string $active Key of the current page.
     * @param bool $sidemenu False for pages about one thing (SCORM analysis): no side menu, the page uses the full width.
     * @param string|null $help Section of the Help that the screen's Help link opens; by default the one for $active.
     * @param string|null $tab Current page inside a section ({@see sections::get_tabs()}), shown under the menu item.
     * @return string
     */
    public static function open(string $active, bool $sidemenu = true, ?string $help = null, ?string $tab = null): string {
        global $OUTPUT, $PAGE;
        // Opcache as web requests see it, for the opcache check (tasks run on the command line).
        \local_chronifycompliance\check\site\server::note_opcache();
        $vars = palette::for_page();
        $class = 'lcc-app' . ($sidemenu ? '' : ' lcc-app-focus');
        if (!$vars && palette::get_mode() === palette::MODE_THEME) {
            // The theme sets its colour only in its stylesheet: the browser reads it.
            $class .= ' lcc-colors-detect';
            $PAGE->requires->js_call_amd('local_chronifycompliance/colors', 'init');
        }
        return \html_writer::start_div($class, ['data-region' => 'lcc-app', 'style' => palette::style($vars)])
            . ($sidemenu ? $OUTPUT->render(new \local_chronifycompliance\output\app_shell($active, $tab)) : '')
            . \html_writer::start_div('lcc-main')
            . (self::$ask && features::on('ask')
                ? self::ask_strip($active === 'help' && $help === null ? null : ($help ?? help_content::anchor_for($active)))
                : ($active === 'help' && $help === null ? '' : self::help_link($help ?? help_content::anchor_for($active))))
            . self::time_notice();
    }

    /** @var bool Whether pages show Ask at the top (design previews of boards drawn before Ask turn it off). */
    public static bool $ask = true;

    /**
     * Ask at the top of the page, with the Help link beside it.
     *
     * @param string|null $help Help section, null on the Help page itself.
     * @param string $typed What was typed, on the Ask page.
     * @return string
     */
    public static function ask_strip(?string $help, string $typed = ''): string {
        global $OUTPUT, $PAGE;
        if (!scope::for_user()->any()) {
            return $help ? self::help_link($help) : '';
        }
        $PAGE->requires->js_call_amd('local_chronifycompliance/ask', 'init', ['[data-region="ask-strip"]']);
        return $OUTPUT->render_from_template('local_chronifycompliance/ask_strip', [
            'actionurl' => (new \moodle_url('/local/chronifycompliance/ask.php'))->out(false),
            'typed' => $typed !== '' ? $typed : optional_param('q', '', PARAM_TEXT),
            'helpurl' => $help ? (new \moodle_url(
                '/local/chronifycompliance/help.php',
                null,
                clean_param($help, PARAM_ALPHANUMEXT)
            ))->out(false) : null,
        ]);
    }

    /**
     * The first visit message about time tracking, for a site administrator who has not closed it.
     *
     * @return string
     */
    public static function time_notice(): string {
        global $OUTPUT, $PAGE;
        if (!timetrack::show_notice()) {
            return '';
        }
        $return = $PAGE->has_set_url() ? $PAGE->url->out_as_local_url(false) : '/local/chronifycompliance/index.php';
        return $OUTPUT->render_from_template('local_chronifycompliance/timetrack_notice', [
            'dismissurl' => (new \moodle_url('/local/chronifycompliance/timenotice.php'))->out(false),
            'sesskey' => sesskey(),
            'returnurl' => $return,
            'settingsurl' => (new \moodle_url('/admin/settings.php', ['section' => 'local_chronifycompliance_timetracking']))
                ->out(false),
        ]);
    }

    /**
     * Closing markup of the plugin's frame. Echo before the footer.
     *
     * @return string
     */
    public static function close(): string {
        return \local_chronifycompliance\output\app_shell::close();
    }

    /**
     * The Help link at the top right of a screen, to the Help section about that screen.
     *
     * @param string $anchor Section or sub-section of the Help.
     * @return string
     */
    public static function help_link(string $anchor): string {
        $url = new \moodle_url('/local/chronifycompliance/help.php', null, clean_param($anchor, PARAM_ALPHANUMEXT));
        return \html_writer::link(
            $url,
            \html_writer::span('?', 'lcc-helplink-icon', ['aria-hidden' => 'true'])
                . get_string('help:link', 'local_chronifycompliance'),
            ['class' => 'lcc-helplink', 'data-region' => 'help-link']
        );
    }

    /**
     * Whether the page was opened from a course (its More menu or the course banner), not from the plugin.
     *
     * Pages opened from a course show no side menu: they stay about that course.
     *
     * @return bool
     */
    public static function from_course(): bool {
        return optional_param('from', '', PARAM_ALPHA) === 'course';
    }

    /**
     * Keep "opened from a course" on a link between the course pages of the plugin.
     *
     * @param \moodle_url $url
     * @return \moodle_url The same URL, with from=course when the current page was opened from a course.
     */
    public static function keep_origin(\moodle_url $url): \moodle_url {
        if (self::from_course()) {
            $url->param('from', 'course');
        }
        return $url;
    }

    /**
     * Page header in the plugin's style: a kicker line, the headline, an optional note and actions.
     *
     * @param string $kicker Short context line, such as "Completion > Course".
     * @param string $headline The finding or title, already formatted.
     * @param string $note Optional line under the headline.
     * @param string $actions Optional HTML of buttons.
     * @return string
     */
    public static function head(string $kicker, string $headline, string $note = '', string $actions = ''): string {
        $text = \html_writer::div(s($kicker), 'lcc-kicker')
            . \html_writer::tag('h1', $headline, ['class' => 'lcc-h1'])
            . ($note !== '' ? \html_writer::tag('p', $note, ['class' => 'lcc-head-note']) : '');
        return \html_writer::tag('header', \html_writer::div($text, 'lcc-head-text')
            . ($actions !== '' ? \html_writer::div($actions, 'lcc-head-actions') : ''), ['class' => 'lcc-head']);
    }

    /**
     * Start of the padded content area under a header.
     *
     * @return string
     */
    public static function body_start(): string {
        return \html_writer::start_div('lcc-body');
    }

    /**
     * End of the padded content area.
     *
     * @return string
     */
    public static function body_end(): string {
        return \html_writer::end_div();
    }
}
