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
use moodle_url;

/**
 * Page setup for the plugin's own space.
 *
 * The plugin's pages are not shown inside Site administration: no admin tabs, admin breadcrumb or admin search,
 * only the theme's header, the top menu item Compliance and the plugin's own side menu. The pages stay listed under
 * Site administration > Reports, so admins who look there still find them.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 Sebale {@link https://sebale.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /** @var string Key of the top menu item. */
    public const PRIMARY_KEY = 'local_chronifycompliance';

    /** @var string Capability that shows the top menu item and the site pages. */
    public const CAPABILITY = 'local/chronifycompliance:viewsitereport';

    /** @var string Body class that scopes the plugin's styles. */
    public const BODY_CLASS = 'local-chronifycompliance-app';

    /**
     * Set up a site level page: log in, check the capability, system context, no admin navigation.
     *
     * @param moodle_url $url Address of the page.
     * @param string $title Page title.
     * @param string $capability Capability needed in the system context.
     * @return context_system
     */
    public static function setup_site(moodle_url $url, string $title, string $capability = self::CAPABILITY): context_system {
        global $PAGE;
        require_login(null, false);
        $context = context_system::instance();
        require_capability($capability, $context);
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
        return has_capability(self::CAPABILITY, context_system::instance());
    }
}
